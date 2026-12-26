<?php

namespace Modules\Website\Services;

use App\Filament\Clusters\Website\Resources\ConsultationRequestResource;
use Exception;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Modules\Core\Http\Middleware\EnsurePanelAccess;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\Core\Services\OrganizationContext;
use Modules\Prospects\Services\LeadService;
use Modules\Website\Jobs\SendConsultationEmailJob;
use Modules\Website\Models\ConsultationActivity;
use Modules\Website\Models\ConsultationEmailDelivery;
use Modules\Website\Models\ConsultationRequest;

class ConsultationService
{
    private const IDEMPOTENCY_TTL_MINUTES = 10;

    /**
     * F4/CLA-478 of the multi-organization program — docs/ai/adr-multi-organization.md.
     *
     * The single canonical entry point both public intake controllers
     * (ConsultationController, ContactController) call — see their own
     * docblocks for the duplication/inconsistency this replaces (only one
     * of the two used to create a Prospects lead; the other exposed raw
     * exception messages; both trusted a client-submitted `source` value).
     *
     * Idempotency: an optional Idempotency-Key request header is honoured
     * — a retried request with the same key returns the exact same
     * response (array form, never a live model — caching a raw Eloquent
     * object here would hit the same Cache::remember()/database-store
     * unserialize() corruption already fixed in CLA-471) instead of
     * creating a second lead. No header present => no idempotency check,
     * which is the safe default for the current frontend (doesn't send
     * one) and never regresses existing behaviour.
     *
     * @return array{message: string, data: array}
     */
    public function handlePublicIntake(Request $request, array $validated): array
    {
        $siteId = app(OrganizationContext::class)->siteId() ?? Site::claesenId();

        // CLA-706: the key is scoped to the site. The cached response carries the
        // stored lead, so a key replayed from another site must never return it.
        $idempotencyKey = $request->header('Idempotency-Key');
        // Any non-empty header is a key ("0" included).
        $cacheKey = is_string($idempotencyKey) && $idempotencyKey !== ''
            ? 'website.consultation-intake.'.$siteId.'.'.sha1($idempotencyKey)
            : null;

        if ($cacheKey && ($cached = Cache::get($cacheKey)) !== null) {
            return $cached;
        }

        $normalizer = app(LeadSourceNormalizer::class);
        $source = $normalizer->resolveSource($request);
        $utm = $normalizer->resolveUtm($request);

        $consultation = $this->createRequest(
            array_merge($validated, ['site_id' => $siteId, 'source' => $source]),
            $utm
        );

        // ADR D11: Prospects/audiences stay 100% Claesen — a Bertels
        // consultation is a real lead for Bertels, but never feeds the
        // Claesen-only Prospects/Mailing domain.
        if ($siteId === Site::claesenId()) {
            try {
                app(LeadService::class)->persistContactLead([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'message' => $validated['message'],
                    'source' => $source,
                    'ip' => $request->ip(),
                ]);
            } catch (\Throwable $e) {
                // A Prospects-side failure must never take down the
                // consultation itself — it's already persisted above.
                Log::error('ConsultationService: failed to persist the Prospects lead.', [
                    'consultation_request_id' => $consultation->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $response = [
            'message' => 'Consultation request created successfully.',
            'data' => $consultation->toArray(),
        ];

        if ($cacheKey) {
            Cache::put($cacheKey, $response, now()->addMinutes(self::IDEMPOTENCY_TTL_MINUTES));
        }

        return $response;
    }

    /**
     * Create a new consultation request from public form.
     *
     * @param  array  $utm  Optional, normalized (LeadSourceNormalizer) —
     *                      stored under custom_fields['utm'], this table's
     *                      own established extensibility point (no
     *                      dedicated utm_* columns exist).
     */
    public function createRequest(array $data, array $utm = []): ConsultationRequest
    {
        return DB::transaction(function () use ($data, $utm) {
            $request = ConsultationRequest::create([
                // F4/CLA-478: derived from the resolved site (ResolveRequestSite
                // middleware / OrganizationContext), falling back to Claesen for
                // any caller that doesn't pass one — e.g. the existing direct
                // createRequest() callers in Modules/Website/tests, and any
                // future non-HTTP caller with no request context at all.
                'site_id' => $data['site_id'] ?? Site::claesenId(),
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'company' => $data['company'] ?? null,
                'message' => $data['message'],
                'type' => ($data['type'] ?? 'consultation') === 'free' ? 'consultation' : ($data['type'] ?? 'consultation'),
                'project_type' => $data['project_type'] ?? null,
                // CLA-484: Bertels form fields — all nullable, the Claesen
                // shape never sends them.
                'segment' => $data['segment'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'subject' => $data['subject'] ?? null,
                'locale' => $data['locale'] ?? null,
                'preferred_contact' => $data['preferred_contact'] ?? 'email',
                'source' => $data['source'] ?? 'website',
                'status' => ConsultationRequest::STATUS_NEW,
                'last_activity_at' => now(),
                'custom_fields' => $utm !== [] ? ['utm' => $utm] : null,
                // F4/CLA-475: only populated when the caller actually sent a
                // truthy `consent` — see ConsultationRequest's own docblock
                // for why this is never made mandatory here.
                'consent_given_at' => ! empty($data['consent']) ? now() : null,
                // CLA-484: 'consent_version' (Bertels form) and 'policy_version'
                // (CLA-475) are the same fact — the accepted consent-text
                // version; consent_version wins when both arrive.
                'consent_policy_version' => $data['consent_version'] ?? (! empty($data['consent']) ? ($data['policy_version'] ?? null) : null),
            ]);

            $this->logActivity(
                $request,
                'created',
                __('website.activities.logs.created', ['source' => $request->source])
            );

            try {
                $this->notifyPanelUsers($request);
            } catch (Exception $e) {
                // Log notification failure but don't fail the request
                // No $e->getMessage(): a QueryException carries the visitor's data.
                Log::error('Failed to send consultation notification.', [
                    'consultation_request_id' => $request->id,
                    'exception' => $e::class,
                ]);
            }

            // F4/CLA-473: both e-mails this request can trigger (internal
            // notice, client confirmation) are recorded as their own
            // ConsultationEmailDelivery row inside this same transaction —
            // so they roll back together with $request if anything above
            // fails — and only *dispatched* after commit
            // (Modules\Website\Jobs\SendConsultationEmailJob does the
            // actual send; see its own docblock for why $tries=1 and no
            // built-in backoff). Recipient still comes from the site
            // (falling back to the single global config CLA-532
            // introduced) — empty means "skip the internal notice, log a
            // warning", the same persist-but-skip behaviour CLA-532
            // established, never a hard failure. The confirmation to the
            // client has no such gate: $consultation->email is always
            // present (a required field).
            $site = Site::query()->find($request->site_id);
            $deliveryIds = [];

            $internalRecipient = $site?->notificationEmail();

            if (empty($internalRecipient)) {
                Log::warning('ConsultationService: no notification recipient configured for this site — internal notice skipped.', [
                    'consultation_request_id' => $request->id,
                    'site_id' => $request->site_id,
                ]);
            } else {
                $deliveryIds[] = ConsultationEmailDelivery::create([
                    'site_id' => $request->site_id,
                    'consultation_request_id' => $request->id,
                    'type' => ConsultationEmailDelivery::TYPE_INTERNAL,
                    'recipient' => $internalRecipient,
                ])->id;
            }

            $deliveryIds[] = ConsultationEmailDelivery::create([
                'site_id' => $request->site_id,
                'consultation_request_id' => $request->id,
                'type' => ConsultationEmailDelivery::TYPE_CONFIRMATION,
                'recipient' => $request->email,
            ])->id;

            DB::afterCommit(function () use ($deliveryIds): void {
                foreach ($deliveryIds as $deliveryId) {
                    SendConsultationEmailJob::dispatch($deliveryId);
                }
            });

            return $request;
        });
    }

    /**
     * Update status of a consultation request.
     */
    public function updateStatus(ConsultationRequest $request, string $newStatus, ?string $userId = null): void
    {
        if ($request->status === $newStatus) {
            return;
        }

        $oldStatus = $request->status;
        $request->maybeStampFirstResponse($oldStatus, $newStatus);
        $request->updateQuietly([
            'status' => $newStatus,
            'first_response_at' => $request->first_response_at,
        ]);

        $this->logActivity(
            $request,
            'status_change',
            __('website.activities.logs.status_change', [
                'old' => __("website.consultation_requests.status_options.{$oldStatus}"),
                'new' => __("website.consultation_requests.status_options.{$newStatus}"),
            ]),
            ['old_value' => $oldStatus, 'new_value' => $newStatus],
            $userId
        );
    }

    /**
     * Log an activity for a consultation request.
     */
    public function logActivity(ConsultationRequest $request, string $type, string $title, array $data = [], ?string $userId = null): ConsultationActivity
    {
        $activity = ConsultationActivity::create([
            'consultation_request_id' => $request->id,
            'user_id' => $userId,
            'type' => $type,
            'title' => $title,
            'data' => $data,
            'activity_at' => now(),
        ]);

        $request->updateQuietly([
            'last_activity_at' => now(),
            'activity_count' => $request->activity_count + 1,
        ]);

        return $activity;
    }

    /**
     * CLA-761: the id of the panel that manages a site (flips config('organizations.panel_sites')),
     * or null when the site has no registered panel.
     */
    public static function panelIdForSite(?int $siteId): ?string
    {
        $siteKey = $siteId === null ? null : Site::query()->whereKey($siteId)->value('key');
        $panelId = $siteKey === null
            ? null
            : array_search($siteKey, (array) config('organizations.panel_sites', []), true);

        return is_string($panelId) && array_key_exists($panelId, Filament::getPanels()) ? $panelId : null;
    }

    /**
     * CLA-761: whether $user can really OPEN the leads of $panelId — evaluated for that user
     * explicitly, never through auth(). Mirrors the gates a request goes through: the panel
     * (canAccessPanel), EnsurePanelAccess's role allowlist when the panel runs that middleware,
     * the resource's own access rule (ScopedToPanelSite: the panel's site must exist; Filament's
     * policy-or-allow default for viewAny) and CLAUDE.md rule 5 (technician sees only MyWorkOrders).
     */
    public static function userCanOpenLeadsIn(User $user, string $panelId): bool
    {
        $panel = Filament::getPanel($panelId);

        if (! $user->is_active || ! $user->canAccessPanel($panel)) {
            return false;
        }

        if (in_array(EnsurePanelAccess::class, $panel->getMiddleware(), true)
            && (! $user->hasPanelAccess() || $user->hasRole('technician'))) {
            return false;
        }

        $site = Site::forPanel($panelId);

        if ($site === null) {
            return false;
        }

        // Same rule as EnsureUserBelongsToPanelSite: with enforcement on, a non-super-admin
        // outside the panel site's organization (null included) gets a 403 on the link.
        if (config('organizations.enforce')
            && ! $user->hasRole('super_admin')
            && $user->organization_id !== $site->organization_id) {
            return false;
        }

        $policy = Gate::getPolicyFor(ConsultationRequest::class);

        return blank($policy) || ! method_exists($policy, 'viewAny')
            || Gate::forUser($user)->allows('viewAny', ConsultationRequest::class);
    }

    /**
     * CLA-761: the bell notification for a new lead goes only to the active users who can open
     * the lead in its own panel, links into that panel, is marked with it (so only that panel's
     * bell lists it) and is rendered in each recipient's language. A site without a registered
     * panel notifies nobody (fail closed).
     */
    private function notifyPanelUsers(ConsultationRequest $request): void
    {
        $panelId = self::panelIdForSite($request->site_id);

        if ($panelId === null) {
            Log::warning('ConsultationService: no panel for this site — bell notification skipped.', [
                'consultation_request_id' => $request->id,
                'site_id' => $request->site_id,
            ]);

            return;
        }

        $url = ConsultationRequestResource::getUrl('view', ['record' => $request], panel: $panelId);

        User::query()
            ->where('is_active', true)
            ->with('roles')
            ->chunkById(100, function ($users) use ($panelId, $request, $url): void {
                foreach ($users as $user) {
                    if (! self::userCanOpenLeadsIn($user, $panelId)) {
                        continue;
                    }

                    $locale = $user->preferredLocale() ?? config('app.locale');

                    Notification::make()
                        ->title(__('website.activities.notifications.new_request_title', [], $locale))
                        ->body(__('website.activities.notifications.new_request_body', ['name' => $request->name], $locale))
                        ->success()
                        ->viewData(['panel' => $panelId])
                        ->actions([
                            Action::make('view')
                                ->button()
                                ->url($url),
                        ])
                        ->sendToDatabase($user);
                }
            });
    }
}
