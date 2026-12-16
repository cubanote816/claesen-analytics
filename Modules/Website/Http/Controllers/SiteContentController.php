<?php

declare(strict_types=1);

namespace Modules\Website\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Modules\Intelligence\Models\TranslationState;
use Modules\Website\App\Http\Resources\AnnouncementResource;
use Modules\Website\Models\Announcement;
use Modules\Website\Models\SiteSetting;

/**
 * F3/CLA-469 of the multi-organization program — docs/ai/adr-multi-organization.md.
 *
 * Public read-only surface for SiteSetting/Announcement. Both models use
 * BelongsToSite, so a plain query is already scoped to whatever
 * Modules\Core\Http\Middleware\ResolveRequestSite resolved for this
 * request (already registered on the whole `v1/website` route group) —
 * this controller never touches OrganizationContext directly.
 *
 * Only `key` + the resolved (locale-aware) `value` are ever serialized —
 * never `type`, `id`, `site_id`, timestamps, or anything from the Site
 * model itself (no static_site_webhook_secret/organization internals can
 * leak through here).
 */
class SiteContentController extends Controller
{
    public function settings(): JsonResponse
    {
        $settings = SiteSetting::cachedForCurrentSite();

        // Los ajustes **vacíos se omiten**. El contrato del consumidor (el validador del
        // sync del sitio) dice «non-empty string WHEN PRESENT»: un campo presente y nulo
        // lo rechaza, y con razón — no se distingue de un error. Y hay ajustes que están
        // vacíos **a propósito** porque el cliente todavía no dio el dato
        // (`vat_number`, `contact_consent_version`): el sembrado los deja ausentes por eso
        // mismo. Servirlos en null contradecía esa decisión y rompía el sync entero.
        //
        // Se conservan las listas vacías y los valores falsy que sí significan algo
        // (`[]` es «ninguna», `0`/`false` son valores). Sólo se cae lo que no puede
        // distinguirse de «no hay dato».
        //
        // CLA-823: un ajuste traducible sólo sirve un idioma que sea el texto de origen o una
        // traducción aprobada en Translation review (SiteSetting::publicValue). Esas filas se
        // releen y sus estados se piden en UNA consulta: el caché guarda sólo el valor, y una
        // traducción editada o aprobada no pasa por los eventos que lo invalidan.
        $translatable = $settings->where('type', SiteSetting::TYPE_TRANSLATABLE);
        $fresh = $translatable->isEmpty() ? collect() : SiteSetting::query()
            ->whereIn('id', $translatable->modelKeys())
            ->get()
            ->keyBy('id');
        $states = $translatable->isEmpty() ? collect() : TranslationState::query()
            ->where('translatable_type', $translatable->first()->getMorphClass())
            ->whereIn('translatable_id', $translatable->modelKeys())
            ->where('attribute', 'value')
            ->get()
            ->groupBy('translatable_id');

        $payload = $settings
            ->mapWithKeys(function (SiteSetting $setting) use ($fresh, $states): array {
                if ($setting->type !== SiteSetting::TYPE_TRANSLATABLE) {
                    return [$setting->key => $setting->resolvedValue()];
                }

                $current = $fresh->get($setting->getKey(), $setting);

                return [$setting->key => $current->publicValue(($states->get($setting->getKey()) ?? collect())->keyBy('locale'))];
            })
            ->reject(fn (mixed $value): bool => $value === null
                || (is_string($value) && trim($value) === ''));

        return response()->json([
            // Cast a objeto: con todos los ajustes vacíos un mapa sin entradas
            // serializa como `[]`, y eso es una lista, no un mapa.
            'data' => (object) $payload->all(),
        ]);
    }

    public function announcements(): JsonResponse
    {
        $announcements = Announcement::cachedActiveForCurrentSite();

        return response()->json([
            'data' => AnnouncementResource::collection($announcements)->resolve(),
        ]);
    }
}
