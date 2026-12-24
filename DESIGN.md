---
version: alpha
name: Claesen Outdoor Lighting Platform
description: Sistema visual del backoffice CAFCA Intelligence Hub (Filament V5) para Claesen Verlichting BV, contratista belga de iluminación exterior.
omitted:
  - section: rounded
    reason: "No se ha customizado un radio de borde propio de marca — el panel usa el default de Filament V5/Tailwind sin overrides en tailwind.config.js."
  - section: spacing
    reason: "No se ha customizado una escala de espaciado propia de marca — el panel usa el default de Tailwind sin overrides en tailwind.config.js."
colors:
  primary: "#00aeef"
  success: "#a5d610"
  danger: "#e6007e"
  warning: "#fcd34d"
  accent: "#f97316"
  neutral-50: "#f8fafc"
  neutral-500: "#64748b"
  neutral-900: "#0f172a"
  industrial: "#0b0b0f"
typography:
  headline-lg:
    fontFamily: Outfit
    fontSize: 1.875rem
    fontWeight: 600
    lineHeight: 2.25rem
  headline-md:
    fontFamily: Outfit
    fontSize: 1.5rem
    fontWeight: 600
    lineHeight: 2rem
  body-md:
    fontFamily: Outfit
    fontSize: 1rem
    fontWeight: 400
    lineHeight: 1.5rem
  label-sm:
    fontFamily: Outfit
    fontSize: 0.875rem
    fontWeight: 500
    lineHeight: 1.25rem
  document-body:
    fontFamily: "Helvetica, Arial, sans-serif"
    fontSize: 8px
    lineHeight: 1.7
components:
  button-primary:
    backgroundColor: "{colors.primary}"
    textColor: "{colors.neutral-50}"
  button-success:
    backgroundColor: "{colors.success}"
    textColor: "{colors.neutral-900}"
  button-danger:
    backgroundColor: "{colors.danger}"
    textColor: "{colors.neutral-50}"
  button-warning:
    backgroundColor: "{colors.warning}"
    textColor: "{colors.neutral-900}"
  stat-card-signature:
    backgroundColor: "{colors.accent}"
    textColor: "{colors.neutral-50}"
    typography: "{typography.label-sm}"
  text-secondary:
    textColor: "{colors.neutral-500}"
    typography: "{typography.label-sm}"
  surface-dark:
    backgroundColor: "{colors.industrial}"
    textColor: "{colors.neutral-50}"
---

## Overview

CAFCA Intelligence Hub es el backoffice interno (Filament V5) que usa el equipo de Claesen Verlichting BV — contratistas de iluminación exterior en Bélgica — para gestión financiera, seguridad en obra, mantenimiento de instalaciones deportivas y campañas comerciales. La audiencia es 100% profesional interna (financial managers, project managers, técnicos, RR.HH.), nunca consumidor final: la interfaz debe sentirse precisa, densa en datos y confiable antes que llamativa, siguiendo la política de "Cero Complacencia" del proyecto ante riesgos financieros.

El tono es industrial-profesional: paneles de datos, tablas, KPIs financieros y checklists de seguridad son el contenido dominante. Un único acento cálido (**Claesen Orange**) se reserva para elevar momentos puntuales — tarjetas de estadísticas "premium" del dashboard y fondos con degradado sutil (`bg-mesh-signature`) — nunca para acciones o texto de uso general, que siguen el **Claesen Cyan** como color primario de interacción.

Los documentos oficiales (PDFs, emails transaccionales) son un contexto aparte y deliberadamente conservador: usan el membrete corporativo real de la empresa (`Modules/Core/resources/views/pdf/letterhead.blade.php`), tipografía sans-serif genérica (no Outfit, por compatibilidad de renderizado en lectores de PDF/email) y el logo oficial (`public/img/brand-logo-{light,dark}.png`).

## Colors

- **Primary — Claesen Cyan (`#00aeef`):** color de marca principal, usado para toda acción interactiva primaria (botones, links, foco, estado "info" de Filament). Es el único color con el que un usuario espera poder *actuar*.
- **Success — Claesen Lime (`#a5d610`):** confirmaciones, estados "aprobado"/"completado", indicadores positivos en dashboards financieros.
- **Danger — Claesen Magenta (`#e6007e`):** errores, alertas de riesgo financiero (WIP Trap, Watchdog), acciones destructivas.
- **Warning — Claesen Amber (`#fcd34d`):** estados intermedios/pendientes de validación, avisos no bloqueantes.
- **Accent — Claesen Orange (`#f97316`):** acento de marca "signature", exclusivo de elementos premium del dashboard (tarjetas de estadísticas, fondos con degradado). No se usa en botones ni texto de acción — mezclar este acento con el primary diluye la jerarquía de "qué es accionable".
- **Neutral (Slate, Tailwind):** escala completa `slate-50` a `slate-950` para texto, bordes y superficies. `neutral-50 (#f8fafc)` y `neutral-900 (#0f172a)` son los extremos usados como texto sobre fondo de color; `neutral-500 (#64748b)` para texto secundario/metadata.
- **Industrial (`#0b0b0f`):** casi-negro reservado para superficies de modo oscuro de alto contraste.

Estos 8 tokens son la fuente de verdad real del código: `app/Providers/Filament/AdminPanelProvider.php:128-134` (registro en Filament, con los mismos nombres "Claesen Cyan/Lime/Magenta/Amber" ya en los comentarios) y `tailwind.config.js` (paleta completa 50-950 por token + `industrial`). El acento `accent` vive en `resources/css/app.css` como `--color-claesen-orange`.

**Hallazgo real de contraste (`npx @google/design.md lint DESIGN.md`):** el tono base de `primary` y `accent` sobre texto claro no alcanza AA (2.42:1 y 2.68:1 respectivamente; `danger` queda apenas debajo, 4.30:1). Filament genera internamente una escala 50-950 a partir de cada hex base (`Color::hex()`) y en la práctica los botones sólidos suelen renderizar con un tono más oscuro que la base — pero eso no está verificado componente por componente contra estos números. Ajustar qué shade real usa cada botón es una decisión de producto aparte (tocaría `tailwind.config.js`/Filament), fuera del alcance de esta documentación.

## Typography

Toda la interfaz digital (paneles Filament, PWAs) usa **Outfit** como única familia tipográfica (`->font('Outfit')` en `AdminPanelProvider.php`, `--font-sans` en `app.css`). No hay una escala de tamaños propia de marca — se usa la escala default de Tailwind v4 sin overrides, aquí documentada en los niveles semánticos más usados (headlines de página/sección, cuerpo, labels de formulario/tabla).

Los **documentos oficiales** (PDFs vía `dompdf`, membrete corporativo) son la única excepción intencional: usan una sans-serif genérica del sistema a 8px para las columnas de datos de contacto, priorizando compatibilidad de renderizado sobre consistencia de marca — ver `letterhead.blade.php`.

## Layout

No hay una escala de espaciado propia de marca — el panel Filament usa el grid y los breakpoints default de Tailwind v4 sin overrides. Los formularios siguen el patrón estándar de secciones colapsables de Filament (`Filament\Schemas\Schema`), y las páginas de listado usan el ancho completo del panel salvo modales, que se acotan al tamaño default de Filament según su contenido.

## Elevation & Depth

La profundidad se transmite con dos mecanismos reales del código, no con una escala arbitraria de sombras:

1. **`--shadow-signature`/`--shadow-signature-dark`** (`app.css`): sombra suave de doble capa (contorno de 1px + sombra difusa de 40px) usada por `.glass-signature` — tarjetas con fondo translúcido (`bg-white/60`/`dark:bg-black/60`) y `backdrop-blur-2xl`, reservadas a componentes "premium" del dashboard (ej. `premium-stat-card.blade.php`).
2. **`.bg-mesh-signature`**: fondo con tres radiales sutiles (índigo, Claesen Orange, rosa) al 3-5% de opacidad en modo claro (10-15% en oscuro) — usado como telón de fondo decorativo en secciones hero del dashboard, nunca en contenido operativo denso (tablas, formularios).

El resto del panel (tablas, formularios, la inmensa mayoría de la superficie de la app) es intencionalmente plano — la jerarquía se transmite con color y bordes, no con sombra, siguiendo el estilo por defecto de Filament V5.

## Shapes

Sin overrides propios — el panel hereda el radio de borde default de los componentes de Filament V5 (`rounded-lg`/`rounded-xl` de Tailwind según el componente). No se ha definido una esquina de marca distintiva.

## Components

- **Botones/acciones primarias:** `background: primary`, texto claro (`neutral-50`) — único uso legítimo del Claesen Cyan como fondo sólido.
- **Botones de éxito/peligro/advertencia:** mapean 1:1 a `success`/`danger`/`warning`; el texto usa `neutral-900` sobre `warning` (fondo claro) y `neutral-50` sobre `success`/`danger` (fondos más saturados).
- **Tarjeta de estadística "signature"** (`premium-stat-card.blade.php`): fondo `accent` (Claesen Orange), texto `neutral-50`, tipografía `label-sm`. Es el único componente que usa el acento naranja como color sólido de fondo — todo lo demás lo usa solo como tinte decorativo de bajo porcentaje (ver Elevation & Depth).

## Auth screens (deliberate exception)

Las pantallas de autenticación del backoffice (Sign in hoy; Forgot / Reset password sobre el mismo layout) siguen su propio diseño aprobado, `odd/tasks/backoffice-auth-redesign.reference.html`, igual para el panel de Claesen y el de Electro Bertels. Es la única superficie del backoffice que se aparta de los tokens de arriba, y solo ahí:

- **Layout compartido de dos paneles:** marca a la izquierda (`#07111E`, logos de Claesen y Electro Bertels, rejilla + resplandor + círculos decorativos) y formulario a la derecha (`#F6F8FB`, `max-width: 420px`); apilados por debajo de ~1000px. Vive en `Modules/Core/resources/views/filament/auth/{brand-panel,login-theme}.blade.php`, enganchado a todas las rutas `filament.*.auth.*` en `AdminPanelProvider` (CSS plano, no Tailwind: el panel Bertels no tiene Vite theme).
- **Tipografía:** Sora 500/600/700 (títulos) + Inter 400/500/600 (resto), cargadas solo en estas pantallas vía `BunnyFontProvider` de Filament. Outfit sigue siendo la fuente del resto de la interfaz.
- **Color:** azul primario `#1B66C0` (hover `#155AAD`), texto `#0B1727` / `#4A586B`, borde de inputs `#C5CEDB`, error `#8F1236` sobre `#FDEDF1`, foco `3px solid #7DB3F2` con offset 2px. No usan el Claesen Cyan ni el naranja de Bertels: el azul es el mismo en ambos paneles. Siempre en modo claro (sin variante dark).
- **Controles:** inputs 52px y botones 54px, radius 12px, fuente 16px; todo control interactivo mide al menos 44px. Todos los pares texto/fondo cumplen 4.5:1.

## Error pages: 404 and maintenance 503 (CLA-748)

`resources/views/errors/404.blade.php` y `503.blade.php` siguen el diseño aprobado `design/backoffice-error-pages/03-industrial-light-404.html` / `04-industrial-light-maintenance.html` (dirección "Industrial light"). Son páginas standalone fuera de Filament, así que usan un único `<style>` inline (sin Vite, sin Tailwind por CDN, sin fuentes remotas: tienen que renderizar aunque fallen los assets o un tercero).

- **Superficie:** siempre oscura. Fondo `industrial` `#0b0b0f` con una rejilla de 48px en `surface` `#14141b`; paneles en `#14141b` con borde `#252533`, radio 12–16px y `--shadow-signature-dark`. `surface`, `surface-lighter` `#1c1c28` y el borde oscuro vienen de `resources/css/filament/admin/theme.css`, no de los 8 tokens de arriba.
- **Texto:** títulos `#f8f9fa`, cuerpo `#adb5bd`, código `#dee2e6` (rampa gris de `theme.css`; 9:1 o más sobre `#0b0b0f`).
- **Color:** `primary` `#00aeef` para el único botón de acción y el eyebrow del 404; `warning` `#fcd34d` para la píldora y el eyebrow de mantenimiento. El botón cyan lleva **texto `#0b0b0f`, no `neutral-50`** (blanco sobre `#00aeef` da 2.42:1, ver el hallazgo de contraste arriba; el texto oscuro cumple AA). Anillo de foco `3px solid #7DB3F2`, el mismo de las pantallas de auth.
- **Tipografía:** `'Outfit', ui-sans-serif, system-ui, sans-serif`; Outfit solo se ve si el dispositivo la tiene, porque estas páginas no cargan webfonts.
- **Ilustración:** una luminaria exterior en line-art (SVG inline, `aria-hidden`) cuyo cono de luz usa `primary` a baja opacidad. En mantenimiento el haz baja y sube despacio; con `prefers-reduced-motion` queda quieto.
- **Textos:** `lang/{en,nl,fr,de}/errors.php`, idioma elegido por el `Accept-Language` del navegador.

## Sidebar density (shared by both panels)

El sidebar de los dos paneles (Claesen `admin` y Electro Bertels) usa una densidad compacta inspirada en la navegación de Google AI Studio (CLA-643): secciones con encabezado chico en mayúsculas y filas bajas, en lugar del espaciado por defecto de Filament, que dejaba demasiado aire entre elementos.

- **Valores:** navegación con 16px arriba/abajo (Filament: 32px), 16px entre grupos (Filament: 28px), 2px entre ítems (Filament: 4px), ítem con padding `6px 8px` (~32px de alto; Filament: 8px por lado), íconos de ítem y marcador de ítem agrupado de 20px (Filament: 24px). Encabezado de grupo: 11px, 600, mayúsculas, `letter-spacing: 0.08em`, sin ícono mientras el sidebar está expandido (colapsado, el ícono del grupo sigue siendo el disparador del desplegable `fi-sidebar-group-dropdown-trigger-btn`, que no se toca).
- **Estilo:** un `<style id="sidebar-density">` plano (`resources/views/filament/shared/sidebar-density.blade.php`) enganchado a `HEAD_END` en **ambos** providers, así los dos paneles miden exactamente lo mismo. CSS sin capa, por eso gana a las reglas en capa de Filament sin subir especificidad. Solo declara tamaños, nunca colores: el color sigue siendo de cada panel (tema Vite de Claesen, skin de Bertels). `SidebarDensityTest` lo controla.

## Company selector in the topbar (CLA-644)

La cabecera muestra la empresa activa en ambos paneles (`Modules/Core/resources/views/filament/organization-indicator.blade.php`). Para `super_admin`, ese indicador es un botón accesible que abre el desplegable nativo de Filament con la **otra empresa**; para los demás usuarios sigue siendo una insignia informativa, sin enlace de cambio. El menú lateral se reserva para navegación de páginas: ya no tiene «Switch to…» bajo Dashboard. El enlace del desplegable conserva `core.switch-panel` con `from` y navegación de página completa (sin SPA); la ruta sigue auditando y autorizando el cambio, sin cambiar el contexto de empresa en sesión. Si el sitio Bertels aún no existe en la base local, la cabecera usa **el nombre configurado del panel** («Electro Bertels») para que `super_admin` pueda regresar a Claesen; no emite `data-organization-indicator` ni inventa un registro de organización.

## Bertels sidebar (deliberate exception: colors only, nested and collapsible)

El sidebar del panel Electro Bertels sigue el diseño aprobado `odd/tasks/bertels-sidebar.reference.html` y su rediseño (KNX-87, 2026-12-24) solo en **color y estructura**; las **dimensiones y la tipografía son las del layout compartido** con el panel Claesen, de modo que cambiar de panel no produce un salto visual.

- **Estructura (anidada, como Claesen, CLA-808):** ítems de primer nivel (Dashboard, KNX), **Content & Website** (con Publishing, Content, Site settings e Inbox como ítems padre anidados, sin ítem «Website»; el filtro `shouldRegisterNavigation() && canAccess()` evita que Bertels liste páginas de contenido que le responden 403), User Management, Warehouse, Guides & Procedures y Documentation. User Management, Guides & Procedures y Documentation empiezan cerrados (`->collapsed()`); Content & Website y Warehouse, abiertos. Declarados con `->navigationGroups()` en `BertelsPanelProvider` (etiquetas como closure, CLAUDE.md regla 10). El cambio a Claesen está en el selector de empresa de la cabecera.
- **Plegable:** `->sidebarCollapsibleOnDesktop()` como `admin` (20rem abierto, 4.5rem recogido; la flecha va en el topbar a la izquierda del logo). **Ningún `NavigationGroup` lleva icono**: con icono de grupo Filament quita los iconos de los ítems; sin él, recogido cada página muestra su icono con tooltip. Todo ítem de primer nivel tiene icono (las guías sin él usan `heroicon-o-document-text`, en el override del ítem). Recogido, los grupos se separan con una línea de 1px `#3a3a3d` y un ítem con badge lleva un punto de 8px `#f07a2a` arriba a la derecha del icono (`aria-hidden`, el número va en el `aria-label` del enlace), solo en Bertels, en `resources/views/vendor/filament-panels/components/sidebar/item.blade.php`.
- **Hojas anidadas:** punto + icono + texto; línea vertical `#55555a`, punto `#85858b`, punto activo `#f58a42`.
- **Dimensiones y tipografía (compartidas con `admin`, no se redefinen):** ancho 20rem (por defecto de Filament), fuente `->font('Outfit')`, logo `->brandLogoHeight('3rem')`, y el resto (alto/padding/gap de ítem, etiquetas, icono, badge, topbar) son los de Filament más la densidad compartida (`sidebar-density`). `BertelsSidebarTest` compara ambos paneles vía `Filament::getPanel()`.
- **Estilos:** tres `<style>` planos en `HEAD_END`, solo en este panel (sin Vite theme no hay utilidades Tailwind): `bertels-sidebar-theme` (solo colores del sidebar; un test prohíbe tamaños), `bertels-content-theme` (paleta, tarjetas, tablas, campos, botones, badges, foco, medidas de las páginas y del sidebar recogido) y `bertels-layout-theme` (espaciado de la cabecera portado del theme de Claesen). **Todo selector va con ámbito `body.fi-panel-bertels`** (los dos paneles usan SPA y `<head>` se fusiona al navegar; verificado: tras Bertels → Claesen sin recargar, los estilos calculados de Claesen son idénticos a una carga limpia). Los colores del modo oscuro cuelgan de `body.fi-panel-bertels:where(.dark *)`; el modo claro conserva los de Filament sobre la nueva escala `gray`.

### Bertels palette (KNX-87)

Escala `gray` explícita en `BertelsPanelProvider` (antes `Color::hex('#121212')` daba tarjetas de un gris medio): `50 #f7f6f5`, `100 #eeedeb`, `200 #e8e6e3`, `300 #cfccc7`, `400 #a6a49f`, `500 #6f6f74`, `600 #55555a`, `700 #3a3a3d`, `800 #262628`, `900 #202022`, `950 #18181a`. `primary` sigue en `#EE7203` y la fuente en Outfit. El modo oscuro es el diseño aprobado:

- **Superficies:** página `#18181a`; topbar `#121212` con borde inferior `#2f2f32` (gana, con el ámbito del body, a la regla global con `!important` de `claesen-filament-topbar-override`, sin tocarla); menú lateral `#262628`; tarjeta o tabla `#202022`, borde 1px `#333336`, radio 12px, sin sombra; cabecera de tabla `#262628` con borde inferior `#3a3a3d`; líneas de fila `#2f2f32`, hover `#2a2a2d`; campos fondo `#18181a`, borde `#45454a`, radio 8px, alto 40px.
- **Texto:** principal `#e8e6e3`, títulos `#ffffff` (30px/36px, 700, `letter-spacing: -0.02em`), secundario `#a6a49f`, cabeceras sin ordenar `#b9b6b1`, placeholder `#9a9893`.
- **Acento:** `#f07a2a` (foco de teclado: 2px, offset 1px); texto o icono sobre `#333336` y flecha de orden activa `#f58a42`.
- **Botones:** principal fondo `#ee7203`, texto **`#121212`** 600 (blanco sobre `#ee7203` da 3.0:1; el oscuro, 6.4:1), hover `#ff8a24`; secundario `#262628`, borde `#45454a`, texto `#e8e6e3`, hover `#333336`. Botones de cabecera 44px, radio 8px.
- **Badges** (fondo / borde / texto, radio 6px, 13px/500): éxito `#16301f` / `#2c5c3c` / `#8ee6a9`; aviso `#372c12` / `#6d5718` / `#ffd766`; error `#3b1d1d` / `#7a3737` / `#ffaaaa`; neutro transparente / `#45454a` / `#b9b6b1`; filtro activo o empresa `#2b1e15` / `#6b3d1c` / `#ffb27a`.
- **Menú lateral (sin cambio de fondo):** texto `#e8e6e3` (12.1:1), etiqueta de grupo e iconos `#9a9893` (5.2:1), hover `#2f2f32`, activo `#f58a42` sobre `#333336`, badge `#e8e6e3` sobre `#3a3a3d`. El naranja es el de Electro Bertels, no el `accent` de Claesen.

### Bertels table pattern (MAG-17, New products · Stock · Archive)

Las tres tablas del almacén son `ListRecords` con la tabla nativa de Filament y comparten un patrón (`BertelsTable::apply()` + `BertelsTablePage` en `app/Filament/Bertels/Magazijn/Support/`; el CSS en `content-theme.blade.php`, ámbito `body.fi-panel-bertels`, enganchado en `.bertels-table`). El diseño es el modo oscuro; el claro solo conserva legibilidad.

- **Tarjeta:** pestañas (si las hay, vía `getTabs()`: New products = estados + All, Waiting por defecto; Stock = All / Counted / Not counted yet; Archive sin pestañas) → fila de búsqueda y filtros → tabla → pie. Las pestañas forman la parte superior de la tarjeta: sin hueco, radio superior 12px en ellas y 0 en la tabla, alto 44px, la activa en blanco con línea inferior de 2px `#f07a2a`. Miga `Warehouse > <página>` (`getBreadcrumbs()`).
- **Filtros a la vista:** `FiltersLayout::AboveContent` + `->deferFilters(false)`; `.fi-ta-filters-above-content-ctn` y `.fi-ta-header-toolbar` son hermanos y se ordenan con flex + `order` (búsqueda primero, máx. 340px, placeholder «Search in this table»). Etiqueta y selector en línea, 40px; un filtro activo usa los colores de «filtro activo» (`#2b1e15` / `#6b3d1c` / `#ffb27a`, detectado con `:has(option:checked:not([value=""]))`). «Clear filters» solo con filtro o búsqueda activos. Sin «Group by».
- **Cabeceras:** 13px/600, 44px; todas con icono de orden, la activa en blanco con flecha `#f58a42`; se conserva el `aria-sort` y el ciclo nativo (asc, desc, orden por defecto). La **ordenación por defecto se muestra como activa** (`BertelsTablePage` devuelve la columna por defecto en `getTableSortColumn()`) y el primer clic en cualquier columna ordena ascendente.
- **Orden (`TableSort`):** toda columna de datos ordena en los dos sentidos y los vacíos van **siempre al final** (MySQL los pone primero en ascendente). Todo en SQL (Stock tiene más de 5000 productos): `nullsLast()` para columnas y sub-selects, `natural()` para ubicaciones y posiciones (vacíos al final, números comparados como números: 2, 3, 5, 10) y `ranked()` para «quién» (usuarios por nombre, invitados después por login, nadie al final). La dirección se valida siempre contra `asc`/`desc`. Un 0 contado es un valor; «not counted» es vacío.
- **Filas:** mínimo 58px, texto 14px, relleno lateral de celda 8px, números a la derecha con `tabular-nums`; tabla `table-layout: fixed` con anchos por columna (la descripción reparte el resto; mínimos 1110/1040/1110px) y las tres caben a 1500px con el menú abierto. Fechas `d/m/Y` y debajo `H:i` 13px `#a6a49f`. Badges de estado con icono (reloj / enlace / check / equis); sin foto: recuadro 40×40 discontinuo `#45454a` con icono de imagen `#77757a`.
- **Acciones de fila:** solo icono (`BertelsTable::iconAction()`: `iconButton()`, tooltip y `aria-label` con la etiqueta), área 40×44px, icono 20px, colores `#e8e6e3` / `#7ddc9a` / `#ffb27a` / `#ff9b9b`; la columna de acciones va fija a la derecha (`position: sticky; right: 0`, fondo `#202022`, borde izquierdo `#333336`) con título `->recordActionsColumnLabel()` (Resolve / Actions).
- **Selección múltiple:** barra con contador `#2b1e15` / borde `#6b3d1c`; la acción masiva (botón principal, fondo `#ee7203` y texto `#121212`) sale en la fila de búsqueda y filtros mientras hay selección, porque Filament la pinta en la barra de herramientas y no en la de selección.
- **Pie:** paginación y total de Filament intactos (se dimensionan con una container query) y debajo, a la derecha, «Sorted by X, ascending/descending» (`resources/views/filament/bertels/table-sorted-by.blade.php`, enganchado a `TablesRenderHook::CONTENT_AFTER` con el ámbito de la página). Vacío: «Nothing matches these filters.»
- **Pantallas pequeñas:** la tabla se desplaza en horizontal dentro de su tarjeta; la página no.

**CAFCA sync (MAG-18):** misma tabla (`BertelsTable::apply($table, 'sync')`, `BertelsTablePage` sobre `BertelsStandaloneTablePage`, una `Page` con `HasTable`) con filas de 44px, sin paginación y sobre las 20 últimas ejecuciones (los ids se obtienen antes: MySQL no admite `LIMIT` dentro de `IN`). Encima, una tarjeta de resumen de tres celdas separadas por líneas de 1px `#333336` (etiqueta `#a6a49f`, valor 22px/600 blanco, nota `#b9b6b1`; apiladas en pantallas pequeñas; clases `.bertels-summary*`). La diferencia «+3» (`#8ee6a9`) / «−3» (`#a6a49f`) bajo Products read es la de la ejecución `ok` anterior por fecha. «Sync now» es el botón principal y, mientras hay una ejecución en curso, dice «Syncing…» y su icono gira (`.bertels-syncing`, sin animación con `prefers-reduced-motion`).

## Do's and Don'ts

- Do usar Claesen Cyan (`primary`) para toda acción interactiva primaria — es el único color que un usuario debe poder interpretar como "esto es clickeable".
- Do reservar Claesen Orange (`accent`) exclusivamente a los componentes "signature" del dashboard (tarjetas premium, fondos mesh) — nunca como color de botón o texto de acción.
- Do mantener contraste WCAG AA (4.5:1 para texto normal) en cualquier combinación fondo/texto nueva — correr `npx @google/design.md lint DESIGN.md` antes de introducir un componente con color sólido.
- Do usar el membrete oficial (`@include('core::pdf.letterhead')`) en todo PDF nuevo — nunca reinventar el encabezado a mano.
- Don't introducir un color de marca nuevo fuera de los 8 tokens de esta paleta sin aprobación explícita del usuario — mismo criterio que las restricciones no negociables de `CLAUDE.md`.
- Don't usar Outfit en documentos PDF/email — la excepción de `document-body` es deliberada, no un descuido a corregir.
- Don't mezclar el acento naranja con el cyan primario en el mismo componente — diluye cuál es la acción principal de la pantalla.
