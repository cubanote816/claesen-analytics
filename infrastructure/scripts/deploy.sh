#!/bin/bash
set -euo pipefail

APP_DIR="/srv/www/claesen"
SHARED_DIR="$APP_DIR/shared"
RELEASES_DIR="$APP_DIR/releases"
KEEP_RELEASES=4
TIMESTAMP=$(date +%Y%m%d%H%M%S)
RELEASE_DIR="$RELEASES_DIR/$TIMESTAMP"
REPO="https://github.com/cubanote816/claesen-analytics.git"
BRANCH="${1:-main}"
CURRENT="$APP_DIR/current"
ARTISAN="php $CURRENT/artisan"

echo "=== DEPLOY $TIMESTAMP — branch: $BRANCH ==="

# ── 0. BACKUP PRE-DEPLOY ─────────────────────
echo "[ 0/10] Backup preventivo antes de migrar..."
bash /opt/claesen/scripts/backup-mysql.sh   && echo "  Backup OK"   || echo "  ADVERTENCIA: backup falló — continuando de todas formas"

# ── 1. MODO MANTENIMIENTO ────────────────────
echo "[ 1/10] Entrando en modo mantenimiento..."
if [ -L "$CURRENT" ] && [ -f "$CURRENT/artisan" ]; then
    $ARTISAN down --refresh=15 --secret="claesen-update-$(date +%Y%m%d)" || true
fi

# ── 2. CLONAR RELEASE ────────────────────────
echo "[ 2/10] Clonando repo (branch: $BRANCH)..."
git clone --depth=1 --branch "$BRANCH" "$REPO" "$RELEASE_DIR"

# ── 3. ENLAZAR SHARED FILES ──────────────────
echo "[ 3/10] Enlazando shared files..."
rm -rf "$RELEASE_DIR/storage"
ln -nfs "$SHARED_DIR/storage" "$RELEASE_DIR/storage"
ln -nfs "$SHARED_DIR/.env"    "$RELEASE_DIR/.env"
# Garantizar que www-data puede leer .env como fallback si no hay config cache
sudo chown bert:www-data "$SHARED_DIR/.env"
sudo chmod 640 "$SHARED_DIR/.env"

# ── 4. DEPENDENCIAS PHP ──────────────────────
echo "[ 4/10] Composer install..."
cd "$RELEASE_DIR"
composer install --optimize-autoloader --no-dev --no-interaction

# ── 5. BUILD FRONTEND (VITE) ─────────────────
echo "[ 5/10] npm build..."
npm ci --prefer-offline
npm run build
rm -rf node_modules

# ── 6. MIGRACIONES ───────────────────────────
echo "[ 6/10] Migraciones..."
php artisan migrate --force

# ── 7. ASSETS Y CACHE ────────────────────────
echo "[ 7/10] Filament + cache..."
php artisan optimize:clear
# Los assets publicados de Filament NO se trackean en el repo (CLA-630), así que
# este paso es lo único que los pone en su sitio: un fallo aquí serviría el panel
# sin JS ni CSS. Sin `|| true`, y con `set -euo pipefail` arriba, el deploy aborta
# antes del paso 9 y producción se queda en el release anterior en vez de servir
# un backoffice roto. NO volver a silenciarlo con `|| true` ni con `2>/dev/null`.
php artisan filament:upgrade --no-interaction
# La comprobación es imprescindible y no es redundante: `UpgradeCommand::handle()`
# llama a `filament:assets` pero **ignora su código de salida**, así que
# `filament:upgrade` puede terminar en 0 sin haber publicado nada. Sin assets
# trackeados, este `test` es lo único que distingue «publicado» de «silencio».
for asset in public/js/filament/filament/app.js public/css/filament/filament/app.css; do
    test -f "$RELEASE_DIR/$asset" \
        || { echo "ERROR: falta $asset después de filament:upgrade — abortando el deploy"; exit 1; }
done
php artisan optimize
php artisan storage:link 2>/dev/null || true

# ── 8. PERMISOS ──────────────────────────────
echo "[ 8/10] Permisos..."
# CLA-880: rwX gives directories 775 and plain files 664; only files that are
# already executable in git (artisan, scripts) keep their x bit. `chmod -R 775`
# made every file executable, catalog images included.
sudo chown -R www-data:www-data "$RELEASE_DIR"
sudo chmod -R u=rwX,g=rwX,o=rX "$RELEASE_DIR"
sudo chown -R www-data:www-data "$SHARED_DIR/storage"
sudo chmod -R u=rwX,g=rwX,o=rX "$SHARED_DIR/storage"
# Regenerar config cache post-chown para que www-data sea propietario
sudo -u www-data php "$RELEASE_DIR/artisan" config:cache
# config.php cachea secretos en claro: quitar lectura a "others" (bert lee via grupo www-data)
sudo chmod 640 "$RELEASE_DIR"/bootstrap/cache/*.php

# ── 9. ACTIVAR RELEASE ───────────────────────
echo "[ 9/10] Activando release..."
sudo rm -rf "$APP_DIR/current" && sudo ln -s "$RELEASE_DIR" "$APP_DIR/current"
# opcache.validate_timestamps=0 en prod — sin este reload, PHP-FPM sigue
# sirviendo el bytecode del release anterior aunque el symlink ya cambió.
# No quitar (CLA-232). Para cambios de shared/.env sin deploy completo,
# usar reload-config.sh en vez de repetir esto a mano.
sudo systemctl reload php8.4-fpm

# Antes de `up`: cada worker (pausado por el modo mantenimiento) ve la señal,
# sale, y supervisor (autorestart) lo relanza sobre el release nuevo, así que
# ningún job corre con código viejo contra el esquema ya migrado.
php "$APP_DIR/current/artisan" queue:restart || true

# ── 10. SALIR DE MANTENIMIENTO ───────────────
echo "[10/10] Saliendo de mantenimiento..."
php "$APP_DIR/current/artisan" up

# Supervisor va después de `up` y con límite de tiempo (CLA-662): si se traba,
# el sitio ya está arriba. Nunca `supervisorctl restart` de los workers: le
# manda SIGTERM a workers que queue:restart acaba de relanzar y, si uno no
# sale, supervisor espera stopwaitsecs (3600 s). Pasó en el deploy del PR #41
# (2026-11-07) con la app en mantenimiento. `start` solo levanta los parados.
worker_rc=0
timeout 60 sudo supervisorctl start 'claesen-worker:*' >/dev/null 2>&1 || worker_rc=$?
if [ "$worker_rc" -eq 124 ]; then
    echo "  ADVERTENCIA: supervisorctl start de los workers no respondió en 60 s — revisar supervisorctl status"
fi
# El scheduler no escucha queue:restart: necesita restart para cargar el release.
timeout 120 sudo supervisorctl restart claesen-scheduler \
    || echo "  ADVERTENCIA: claesen-scheduler no se reinició en 120 s — revisar supervisorctl status"
timeout 30 sudo supervisorctl status 'claesen-worker:*' claesen-scheduler \
    || echo "  ADVERTENCIA: algún worker o el scheduler no está RUNNING (o supervisorctl no respondió en 30 s)"

# Limpiar releases antiguas
ls -dt "$RELEASES_DIR"/*/  2>/dev/null | tail -n +$((KEEP_RELEASES + 1)) | xargs sudo rm -rf 2>/dev/null || true

echo "=== DEPLOY $TIMESTAMP COMPLETADO ==="

bash /opt/claesen/scripts/notify.sh "Deploy OK" "Deploy ${TIMESTAMP} completado en $(hostname)\nBranch: ${BRANCH}" "default" "rocket,white_check_mark"
