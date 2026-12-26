<x-filament-panels::page>
    @php
        // Section data (loaded once — all sections use the same project context)
        $billingAlerts = $this->getBillingAlerts();
        $overdueAlerts = $this->getOverdueAlerts();
        $closedAlerts  = $this->getClosedBalanceAlerts();
        $creditAlerts  = $this->getCreditNoteAlerts();
        $maand         = $this->getMaandafsluitingData();
        $periodLabel   = $this->getPeriodLabel();

        $ctx        = $this->getProjectContext();
        $projects   = $ctx['projects'];
        $relations  = $ctx['relations'];
        $insightSet = $ctx['insightSet'];

        $severityColors = [
            'critical' => 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-400',
            'high'     => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-400',
            'medium'   => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-400',
            'low'      => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400',
        ];
        $statusColors = [
            'open'      => 'bg-red-100 text-red-700 dark:bg-red-900/20 dark:text-red-400',
            'in_review' => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/20 dark:text-yellow-400',
            'confirmed' => 'bg-purple-100 text-purple-700 dark:bg-purple-900/20 dark:text-purple-400',
            'dismissed' => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400',
            'resolved'  => 'bg-green-100 text-green-700 dark:bg-green-900/20 dark:text-green-400',
        ];
        $statusLabels   = __('intelligence::billing.statuses');
        $statusTooltips = __('intelligence::billing.status_tooltips');
        $amountLabels   = __('intelligence::billing.amount_labels');
        $typeLabels     = __('intelligence::billing.types');

        // Overdue summary stats (computed from collection — no extra query)
        $overdueCount    = $overdueAlerts->count();
        $overdueCritical = $overdueAlerts->where('severity', 'critical')->count();
        $overdueHigh     = $overdueAlerts->where('severity', 'high')->count();
        $overdueTotal    = $overdueAlerts->sum('amount_open');
        $overdueMaxDays  = $overdueAlerts->max(fn($a) => ($a->evidence_json['days_overdue'] ?? 0));

        $canClose = $maand['period_ended']
                    && !$maand['blocker']
                    && $maand['critical_open'] === 0
                    && $maand['high_open'] === 0
                    && $maand['confirmed_open'] === 0;
    @endphp

    {{-- ─── Period selector ─────────────────────────────────────────────── --}}
    <div class="flex items-center gap-3 mb-5">
        <label class="text-sm font-medium text-gray-700 dark:text-gray-300">
            {{ __('intelligence::billing.period') }}
        </label>
        <input
            type="month"
            value="{{ $this->period }}"
            wire:change="setPeriod($event.target.value)"
            class="rounded-lg border-gray-300 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 text-sm px-3 py-1.5 shadow-sm focus:ring-primary-500 focus:border-primary-500"
        />
        <span class="text-sm text-gray-500 dark:text-gray-400">— {{ $periodLabel }}</span>
    </div>

    {{-- ═══════════════════════════════════════════════════════════════════
         1. MAANDSTATUS — executive answer: can I close the month?
         Replaces the separate blocker banner. Sits at the very top.
    ═══════════════════════════════════════════════════════════════════ --}}
    <div id="section-maand"
         class="mb-6 rounded-xl border p-5 {{ !$maand['period_ended']
             ? 'border-blue-200 dark:border-blue-800 bg-blue-50 dark:bg-blue-900/10'
             : ($canClose
                 ? 'border-green-200 dark:border-green-700 bg-green-50 dark:bg-green-900/10'
                 : 'border-orange-200 dark:border-orange-700 bg-orange-50 dark:bg-orange-900/10') }}">

        <div class="flex items-start gap-3 mb-4">
            @if(!$maand['period_ended'])
                <x-heroicon-o-clock class="w-6 h-6 text-blue-500 flex-shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-semibold text-blue-700 dark:text-blue-400">
                        {{ __('intelligence::billing.month_status.in_progress_title', ['period' => $periodLabel]) }}
                    </p>
                    <p class="text-xs text-blue-600 dark:text-blue-500 mt-0.5">
                        {{ __('intelligence::billing.month_status.in_progress_hint') }}
                    </p>
                </div>
            @elseif($canClose)
                <x-heroicon-o-check-badge class="w-6 h-6 text-green-500 flex-shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-semibold text-green-700 dark:text-green-400">
                        {{ __('intelligence::billing.month_status.can_close_title', ['period' => $periodLabel]) }}
                    </p>
                    <p class="text-xs text-green-600 dark:text-green-500 mt-0.5">
                        {{ __('intelligence::billing.month_status.can_close_hint') }}
                    </p>
                </div>
            @else
                <x-heroicon-o-exclamation-triangle class="w-6 h-6 text-orange-500 flex-shrink-0 mt-0.5" />
                <div>
                    <p class="text-sm font-semibold text-orange-700 dark:text-orange-400">
                        {{ __('intelligence::billing.month_status.cannot_close_title', ['period' => $periodLabel]) }}
                    </p>
                    <p class="text-xs text-orange-600 dark:text-orange-500 mt-0.5">
                        {{ __('intelligence::billing.month_status.cannot_close_hint') }}
                    </p>
                </div>
            @endif
        </div>

        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="text-center bg-white/60 dark:bg-gray-900/40 rounded-lg py-3">
                <p class="text-xl font-bold {{ $maand['critical_open'] > 0 ? 'text-red-600 dark:text-red-400' : 'text-gray-800 dark:text-gray-200' }}">
                    {{ $maand['critical_open'] }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.summary.critical_open') }}</p>
            </div>
            <div class="text-center bg-white/60 dark:bg-gray-900/40 rounded-lg py-3">
                <p class="text-xl font-bold {{ $maand['high_open'] > 0 ? 'text-orange-600 dark:text-orange-400' : 'text-gray-800 dark:text-gray-200' }}">
                    {{ $maand['high_open'] }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.summary.high_open') }}</p>
            </div>
            <div class="text-center bg-white/60 dark:bg-gray-900/40 rounded-lg py-3">
                <p class="text-xl font-bold {{ $maand['confirmed_open'] > 0 ? 'text-purple-600 dark:text-purple-400' : 'text-gray-800 dark:text-gray-200' }}">
                    {{ $maand['confirmed_open'] }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.summary.confirmed_action') }}</p>
            </div>
            <div class="text-center bg-white/60 dark:bg-gray-900/40 rounded-lg py-3">
                <p class="text-xl font-bold text-green-600 dark:text-green-400">
                    {{ $maand['resolved_period'] }}
                </p>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.summary.resolved') }}</p>
            </div>
        </dl>
    </div>

    {{-- ─── Quick navigation ──────────────────────────────────────────────── --}}
    <nav class="flex flex-wrap gap-x-4 gap-y-1 mb-6 text-xs font-medium text-gray-500 dark:text-gray-400">
        <a href="#section-billing" class="hover:text-primary-600 dark:hover:text-primary-400 hover:underline">
            &#9654; {{ __('intelligence::billing.nav.to_invoice') }}
            @if($billingAlerts->isNotEmpty())
                <span class="ml-1 inline-flex items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 text-xs text-gray-700 dark:text-gray-300">{{ $billingAlerts->count() }}</span>
            @endif
        </a>
        <a href="#section-overdue" class="hover:text-primary-600 dark:hover:text-primary-400 hover:underline">
            &#9654; {{ __('intelligence::billing.nav.overdue') }}
            @if($overdueCount > 0)
                <span class="ml-1 inline-flex items-center justify-center rounded-full bg-red-100 dark:bg-red-900/30 px-1.5 py-0.5 text-xs text-red-700 dark:text-red-400">{{ $overdueCount }}</span>
            @endif
        </a>
        <a href="#section-closed" class="hover:text-primary-600 dark:hover:text-primary-400 hover:underline">
            &#9654; {{ __('intelligence::billing.nav.closed') }}
            @if($closedAlerts->isNotEmpty())
                <span class="ml-1 inline-flex items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 text-xs text-gray-700 dark:text-gray-300">{{ $closedAlerts->count() }}</span>
            @endif
        </a>
        <a href="#section-credits" class="hover:text-primary-600 dark:hover:text-primary-400 hover:underline">
            &#9654; {{ __('intelligence::billing.nav.credit_notes') }}
            @if($creditAlerts->isNotEmpty())
                <span class="ml-1 inline-flex items-center justify-center rounded-full bg-gray-100 dark:bg-gray-800 px-1.5 py-0.5 text-xs text-gray-700 dark:text-gray-300">{{ $creditAlerts->count() }}</span>
            @endif
        </a>
    </nav>

    {{-- ═══════════════════════════════════════════════════════════════════
         2. NOG TE FACTUREREN — first operational section
    ═══════════════════════════════════════════════════════════════════ --}}
    <div id="section-billing" class="mb-8 scroll-mt-4">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                    {{ __('intelligence::billing.sections.billing.title', ['period' => $periodLabel]) }}
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    {{ __('intelligence::billing.sections.billing.description') }}
                </p>
            </div>
            @if($billingAlerts->isNotEmpty())
                <span class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    {{ __('intelligence::billing.alerts_count', ['count' => $billingAlerts->count()]) }}
                </span>
            @endif
        </div>

        @if($billingAlerts->isEmpty())
            <div class="flex items-center gap-2 px-4 py-3 rounded-lg bg-green-50 dark:bg-green-900/10 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm">
                <x-heroicon-o-check-circle class="w-4 h-4 flex-shrink-0" />
                {{ __('intelligence::billing.sections.billing.empty', ['period' => $periodLabel]) }}
            </div>
        @else
            @include('intelligence::filament.pages.billing-control-table', [
                'alerts'         => $billingAlerts,
                'projects'       => $projects,
                'relations'      => $relations,
                'insightSet'     => $insightSet,
                'severityColors' => $severityColors,
                'statusColors'   => $statusColors,
                'statusLabels'   => $statusLabels,
                'statusTooltips' => $statusTooltips,
                'amountLabels'   => $amountLabels,
                'typeLabels'     => $typeLabels,
                'showType'       => true,
            ])
        @endif
    </div>

    {{-- ═══════════════════════════════════════════════════════════════════
         3. VERVALLEN FACTUREN — all active, not period-filtered.
         Summary card + top 10 + "Toon alle" toggle.
    ═══════════════════════════════════════════════════════════════════ --}}
    <div id="section-overdue" class="mb-8 scroll-mt-4">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                    {{ __('intelligence::billing.sections.overdue.title') }}
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    {{ __('intelligence::billing.sections.overdue.description') }}
                </p>
            </div>
            @if($overdueCount > 0)
                <span class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    {{ __('intelligence::billing.alerts_count', ['count' => $overdueCount]) }}
                </span>
            @endif
        </div>

        @if($overdueCount === 0)
            <div class="flex items-center gap-2 px-4 py-3 rounded-lg bg-green-50 dark:bg-green-900/10 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm">
                <x-heroicon-o-check-circle class="w-4 h-4 flex-shrink-0" />
                {{ __('intelligence::billing.sections.overdue.empty') }}
            </div>
        @else
            {{-- Summary stats bar --}}
            <div class="mb-3 grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div class="rounded-lg bg-red-50 dark:bg-red-900/10 border border-red-200 dark:border-red-800 px-4 py-3 text-center">
                    <p class="text-lg font-bold text-red-700 dark:text-red-400">{{ $overdueCritical }}</p>
                    <p class="text-xs text-red-600 dark:text-red-500 mt-0.5">{{ __('intelligence::billing.sections.overdue.critical') }}</p>
                </div>
                <div class="rounded-lg bg-orange-50 dark:bg-orange-900/10 border border-orange-200 dark:border-orange-800 px-4 py-3 text-center">
                    <p class="text-lg font-bold text-orange-700 dark:text-orange-400">{{ $overdueHigh }}</p>
                    <p class="text-xs text-orange-600 dark:text-orange-500 mt-0.5">{{ __('intelligence::billing.sections.overdue.high') }}</p>
                </div>
                <div class="rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 px-4 py-3 text-center">
                    <p class="text-lg font-bold text-gray-800 dark:text-gray-200 tabular-nums">{{ $overdueMaxDays }}</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.sections.overdue.max_days') }}</p>
                </div>
                <div class="rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 px-4 py-3 text-center">
                    <p class="text-lg font-bold text-gray-800 dark:text-gray-200 tabular-nums">
                        €{{ number_format((float) $overdueTotal, 0, ',', '.') }}
                    </p>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">{{ __('intelligence::billing.sections.overdue.total_open') }}</p>
                </div>
            </div>

            <div class="mb-3 flex items-start gap-2 rounded-lg bg-blue-50 dark:bg-blue-900/10 border border-blue-200 dark:border-blue-800 px-4 py-2.5">
                <x-heroicon-o-information-circle class="w-4 h-4 text-blue-500 flex-shrink-0 mt-0.5" />
                <p class="text-xs text-blue-700 dark:text-blue-400">
                    {{ __('intelligence::billing.sections.overdue.notice') }}
                </p>
            </div>

            @include('intelligence::filament.pages.billing-control-table', [
                'alerts'         => $overdueAlerts,
                'projects'       => $projects,
                'relations'      => $relations,
                'insightSet'     => $insightSet,
                'severityColors' => $severityColors,
                'statusColors'   => $statusColors,
                'statusLabels'   => $statusLabels,
                'statusTooltips' => $statusTooltips,
                'amountLabels'   => $amountLabels,
                'typeLabels'     => $typeLabels,
                'showType'       => false,
                'showLimit'      => 10,
            ])
        @endif
    </div>

    {{-- ═══════════════════════════════════════════════════════════════════
         4. AFGESLOTEN PROJECTEN MET OPEN SALDO — compact empty state
    ═══════════════════════════════════════════════════════════════════ --}}
    <div id="section-closed" class="mb-8 scroll-mt-4">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                    {{ __('intelligence::billing.sections.closed.title') }}
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    {{ __('intelligence::billing.sections.closed.description') }}
                </p>
            </div>
            @if($closedAlerts->isNotEmpty())
                <span class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    {{ __('intelligence::billing.alerts_count', ['count' => $closedAlerts->count()]) }}
                </span>
            @endif
        </div>

        @if($closedAlerts->isEmpty())
            <div class="flex items-center gap-2 px-4 py-3 rounded-lg bg-green-50 dark:bg-green-900/10 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm">
                <x-heroicon-o-check-circle class="w-4 h-4 flex-shrink-0" />
                {{ __('intelligence::billing.sections.closed.empty') }}
            </div>
        @else
            @include('intelligence::filament.pages.billing-control-table', [
                'alerts'         => $closedAlerts,
                'projects'       => $projects,
                'relations'      => $relations,
                'insightSet'     => $insightSet,
                'severityColors' => $severityColors,
                'statusColors'   => $statusColors,
                'statusLabels'   => $statusLabels,
                'statusTooltips' => $statusTooltips,
                'amountLabels'   => $amountLabels,
                'typeLabels'     => $typeLabels,
                'showType'       => false,
            ])
        @endif
    </div>

    {{-- ═══════════════════════════════════════════════════════════════════
         5. CREDITNOTA'S — compact empty state
    ═══════════════════════════════════════════════════════════════════ --}}
    <div id="section-credits" class="mb-8 scroll-mt-4">
        <div class="flex items-center justify-between mb-3">
            <div>
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                    {{ __('intelligence::billing.sections.credit.title', ['period' => $periodLabel]) }}
                </h2>
                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                    {{ __('intelligence::billing.sections.credit.description') }}
                </p>
            </div>
            @if($creditAlerts->isNotEmpty())
                <span class="text-sm font-medium text-gray-500 dark:text-gray-400">
                    {{ __('intelligence::billing.alerts_count', ['count' => $creditAlerts->count()]) }}
                </span>
            @endif
        </div>

        @if($creditAlerts->isEmpty())
            <div class="flex items-center gap-2 px-4 py-3 rounded-lg bg-gray-50 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 text-gray-500 dark:text-gray-400 text-sm">
                <x-heroicon-o-minus-circle class="w-4 h-4 flex-shrink-0" />
                {{ __('intelligence::billing.sections.credit.empty', ['period' => $periodLabel]) }}
            </div>
        @else
            @include('intelligence::filament.pages.billing-control-table', [
                'alerts'         => $creditAlerts,
                'projects'       => $projects,
                'relations'      => $relations,
                'insightSet'     => $insightSet,
                'severityColors' => $severityColors,
                'statusColors'   => $statusColors,
                'statusLabels'   => $statusLabels,
                'statusTooltips' => $statusTooltips,
                'amountLabels'   => $amountLabels,
                'typeLabels'     => $typeLabels,
                'showType'       => false,
            ])
        @endif
    </div>

    {{-- Detail modal — unchanged --}}
    @if($this->selectedAlertId !== null)
        @php
            $md  = $this->getModalData();
            $ma  = $md['alert']      ?? null;
            $mp  = $md['project']    ?? null;
            $mr  = $md['relation']   ?? null;
            $mi  = $md['invoice']    ?? null;
            $mhl = $md['hasInsight'] ?? false;
        @endphp
        @if($ma)
        <div class="fixed inset-0 z-50 flex items-start sm:items-center justify-center p-4 pt-10 sm:pt-4"
             x-data
             @keydown.escape.window="$wire.closeModal()">
            <div class="fixed inset-0 bg-gray-900/60 dark:bg-gray-950/70"
                 wire:click="closeModal"></div>
            <div class="relative z-10 w-full max-w-2xl bg-white dark:bg-gray-900 rounded-xl shadow-2xl ring-1 ring-gray-200 dark:ring-gray-700 overflow-hidden">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-start justify-between gap-4">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="font-semibold text-gray-900 dark:text-white text-sm">
                            {{ $typeLabels[$ma->alert_type] ?? $ma->alert_type }}
                        </span>
                        <span @class(['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', $severityColors[$ma->severity] ?? ''])>
                            {{ ucfirst($ma->severity) }}
                        </span>
                        <span @class(['inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium cursor-help', $statusColors[$ma->status] ?? ''])
                              title="{{ $statusTooltips[$ma->status] ?? '' }}">
                            {{ $statusLabels[$ma->status] ?? $ma->status }}
                            @if($ma->status === 'confirmed')<span>&#9888;</span>@elseif($ma->status === 'resolved')<span>&#10003;</span>@endif
                        </span>
                    </div>
                    <button wire:click="closeModal"
                            class="flex-shrink-0 text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300 text-xl leading-none"
                            aria-label="{{ __('intelligence::billing.modal.close') }}">&#10005;</button>
                </div>
                <div class="overflow-y-auto max-h-[72vh] px-6 py-5 space-y-5 text-sm">
                    <p class="text-xs text-gray-400 dark:text-gray-500">
                        {{ __('intelligence::billing.period') }}
                        {{ \Carbon\Carbon::create($ma->period_year, $ma->period_month, 1)->translatedFormat('F Y') }}
                    </p>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">
                            {{ __('intelligence::billing.modal.project_client') }}
                        </h3>
                        <dl class="space-y-2">
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.reference') }}</dt>
                                <dd class="text-xs font-mono text-gray-900 dark:text-white">
                                    {{ $ma->project_id ?? $ma->invoice_id ?? __('intelligence::billing.modal.not_available') }}
                                </dd>
                            </div>
                            {{-- CLA-688: project name is descr (project.name is the client in CAFCA) --}}
                            @if($mp && $mp->display_name !== trim((string) $mp->id))
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.project_name') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">{{ $mp->display_name }}</dd>
                            </div>
                            @endif
                            @if($mr?->name)
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.client') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">{{ $mr->name }}</dd>
                            </div>
                            @endif
                        </dl>
                    </section>
                    @if($mi)
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">
                            {{ __('intelligence::billing.modal.invoice') }}
                        </h3>
                        <dl class="space-y-2">
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.invoice_no') }}</dt>
                                <dd class="text-xs font-mono text-gray-900 dark:text-white">{{ $mi->id }}</dd>
                            </div>
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.total_incl_vat') }}</dt>
                                <dd class="text-xs tabular-nums text-gray-700 dark:text-gray-300">€{{ number_format((float)$mi->total_price, 2, ',', '.') }}</dd>
                            </div>
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.paid') }}</dt>
                                <dd class="text-xs tabular-nums text-gray-700 dark:text-gray-300">€{{ number_format((float)$mi->total_paid, 2, ',', '.') }}</dd>
                            </div>
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.open_balance') }}</dt>
                                <dd class="text-xs tabular-nums font-semibold text-gray-900 dark:text-white">
                                    €{{ number_format(max(0.0, (float)$mi->total_price - (float)$mi->total_paid), 2, ',', '.') }}
                                </dd>
                            </div>
                            @if($mi->date_expiration)
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.due_date') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">
                                    {{ $mi->date_expiration->format('d M Y') }}
                                    @if(!$mi->fl_paid && $mi->date_expiration->isPast())
                                        <span class="ml-1 text-xs text-red-600 dark:text-red-400 font-medium">
                                            ({{ (int)$mi->date_expiration->diffInDays(now()) }} {{ __('intelligence::billing.modal.days_overdue') }})
                                        </span>
                                    @endif
                                </dd>
                            </div>
                            @endif
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.payment_status') }}</dt>
                                <dd class="text-xs">
                                    @if($mi->fl_paid)
                                        <span class="text-green-600 dark:text-green-400 font-medium">&#10003; {{ __('intelligence::billing.modal.paid_cafca') }}</span>
                                    @else
                                        <span class="text-red-600 dark:text-red-400 font-medium">&#9888; {{ __('intelligence::billing.modal.unpaid_cafca') }}</span>
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </section>
                    @endif
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">
                            {{ __('intelligence::billing.modal.amount') }}
                        </h3>
                        @php
                            $modalAmountLabel = $amountLabels[$ma->alert_type] ?? __('intelligence::billing.modal.amount');
                            $modalAmountValue = $ma->amount_open ?? $ma->amount_activity_cost;
                            $isInvoicingType  = in_array($ma->alert_type, ['missing_customer_invoice', 'project_billing_gap', 'unbilled_followup_cost']);
                        @endphp
                        <div class="rounded-lg bg-gray-50 dark:bg-gray-800 px-4 py-3">
                            <p class="text-xs text-gray-500 dark:text-gray-400 mb-0.5">{{ $modalAmountLabel }}</p>
                            <p class="text-2xl font-bold text-gray-900 dark:text-white tabular-nums">
                                {{ $modalAmountValue !== null ? '€' . number_format((float)$modalAmountValue, 2, ',', '.') : '—' }}
                            </p>
                            @if($ma->amount_estimated !== null)
                                <p class="text-xs text-gray-400 dark:text-gray-500 mt-1">
                                    {{ __('intelligence::billing.modal.contract_price') }}
                                    €{{ number_format((float)$ma->amount_estimated, 2, ',', '.') }}
                                </p>
                            @endif
                        </div>
                        @if($isInvoicingType)
                            <p class="mt-2 text-xs text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded px-3 py-2">
                                &#9888; {{ __('intelligence::billing.modal.detected_cost_notice') }}
                            </p>
                        @endif
                    </section>
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">
                            {{ __('intelligence::billing.modal.recommendation') }}
                        </h3>
                        <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                            {{ $ma->recommendation ?? __('intelligence::billing.modal.not_available') }}
                        </p>
                    </section>
                    @if(!empty($ma->evidence_json))
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">
                            {{ __('intelligence::billing.modal.evidence') }}
                        </h3>
                        @php
                            $evidenceLabels = __('intelligence::billing.evidence');
                            $evidenceMonetary = ['costs_in_month', 'total_amount'];
                            $evidenceHours    = ['hours_in_month'];
                            $ev               = $ma->evidence_json ?? [];
                        @endphp
                        <dl class="space-y-2">
                            @foreach($ev as $evKey => $evVal)
                                @if($evVal !== null && $evVal !== '' && $evVal !== [])
                                <div class="flex gap-3">
                                    <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $evidenceLabels[$evKey] ?? $evKey }}
                                    </dt>
                                    <dd class="text-xs text-gray-700 dark:text-gray-300">
                                        @if(is_array($evVal))
                                            {{ implode(', ', array_map('strval', $evVal)) }}
                                        @elseif(in_array($evKey, $evidenceMonetary))
                                            <span class="tabular-nums">€{{ number_format((float)$evVal, 2, ',', '.') }}</span>
                                        @elseif(in_array($evKey, $evidenceHours))
                                            <span class="tabular-nums">{{ number_format((float)$evVal, 2, ',', '.') }} h</span>
                                        @else
                                            {{ $evVal }}
                                        @endif
                                    </dd>
                                </div>
                                @endif
                            @endforeach
                        </dl>
                    </section>
                    @endif
                    @if($ma->project_id)
                    <section>
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">{{ __('intelligence::billing.modal.links') }}</h3>
                        <div class="flex flex-col gap-2">
                            <a href="{{ \Modules\Intelligence\Filament\Pages\ProjectIntelligenceDetail::getProjectUrl(trim($ma->project_id)) }}"
                               target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 text-sm text-primary-600 dark:text-primary-400 hover:underline font-medium">
                                &#8599; {{ __('intelligence::billing.modal.open_project_details') }}
                            </a>
                            @if($mhl)
                            <a href="{{ \Modules\Performance\Filament\Resources\ProjectInsightResource::getUrl('view', ['record' => trim($ma->project_id)]) }}"
                               target="_blank" rel="noopener"
                               class="inline-flex items-center gap-1 text-sm text-primary-600 dark:text-primary-400 hover:underline font-medium">
                                &#8599; {{ __('intelligence::billing.modal.view_project_insights') }}
                            </a>
                            @endif
                        </div>
                    </section>
                    @endif
                    <section class="border-t border-gray-100 dark:border-gray-800 pt-4">
                        <h3 class="text-xs font-semibold uppercase tracking-wide text-gray-400 dark:text-gray-500 mb-2">{{ __('intelligence::billing.modal.audit') }}</h3>
                        <dl class="space-y-2">
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.created') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">{{ $ma->created_at?->format('d M Y H:i') ?? '—' }}</dd>
                            </div>
                            @if($ma->reviewed_at)
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.reviewed_at') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">{{ $ma->reviewed_at->format('d M Y H:i') }}</dd>
                            </div>
                            @endif
                            @if($ma->resolved_at)
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.resolved_at') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300">{{ $ma->resolved_at->format('d M Y H:i') }}</dd>
                            </div>
                            @endif
                            @if($ma->resolution_notes)
                            <div class="flex gap-3">
                                <dt class="w-40 flex-shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::billing.modal.notes') }}</dt>
                                <dd class="text-xs text-gray-700 dark:text-gray-300 leading-relaxed">{{ $ma->resolution_notes }}</dd>
                            </div>
                            @endif
                        </dl>
                    </section>
                </div>
            </div>
        </div>
        @endif
    @endif

</x-filament-panels::page>
