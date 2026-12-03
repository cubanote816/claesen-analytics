<x-filament-panels::page>
    @php
        $d = $this->getPageData();
        extract($d);

        $isNl = app()->getLocale() === 'nl';

        $typeLabels = [
            'M' => $isNl ? 'Materiaal'       : 'Material',
            'A' => $isNl ? 'Arbeid'           : 'Labour',
            'K' => $isNl ? 'Materieel'        : 'Equipment',
            'O' => $isNl ? 'Onderaanneming'   : 'Subcontract',
            'T' => $isNl ? 'Transport'        : 'Transport',
            'E' => $isNl ? 'Extra'            : 'Extra',
        ];
        // price_type mapping confirmed from CAFCASYSTEM.CAFCA.code=3 (CLA-158).
        // Type 0 is provisional (Overige vrij) — pending Bert Bertels confirmation.
        $costTypeLabel = fn($t) => \Modules\Performance\Models\Mirror\MirrorCost::priceTypeLabel($t);

        $alertTypeLabels = __('intelligence::project_detail.alert_types');

        $statusLabels = __('intelligence::project_detail.statuses');

        $statusColors = [
            'open'      => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
            'in_review' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
            'confirmed' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
            'dismissed' => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400',
            'resolved'  => 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
        ];

        // amount: prefer amount_open (receivables), fall back to amount_activity_cost (costs)
        $alertAmount = fn($alert) => $alert->amount_open ?? $alert->amount_activity_cost;

        // Contextual label so the user knows what the number represents (matching billing-control.blade.php)
        $amountLabel = __('intelligence::project_detail.amount_labels');

        $severityColors = [
            'critical' => 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
            'high'     => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
            'medium'   => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
            'low'      => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
        ];

        $fmt = fn($n) => '€ ' . number_format((float) $n, 2, ',', '.');
    @endphp

    {{-- Back link --}}
    <div class="mb-2">
        <a href="javascript:history.back()"
           class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-900 dark:hover:text-gray-200">
            <x-heroicon-o-arrow-left class="w-4 h-4" />
            {{ __('intelligence::project_detail.back') }}
        </a>
    </div>

    {{-- Project header --}}
    <x-filament::section>
        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-4">
            <div>
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="text-xs font-mono text-gray-400">{{ $project->id }}</span>
                    @if($project->fl_active)
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300">
                            {{ __('intelligence::project_detail.active') }}
                        </span>
                    @else
                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400">
                            {{ __('intelligence::project_detail.closed') }}
                        </span>
                    @endif
                </div>
                <h2 class="mt-1 text-xl font-semibold text-gray-900 dark:text-white">
                    {{ $project->display_name }}
                </h2>
                @if($relation)
                    <p class="mt-0.5 text-sm text-gray-500 dark:text-gray-400">
                        {{ $relation->name }}
                        @if($relation->city) · {{ $relation->city }} @endif
                    </p>
                @endif
            </div>

            <dl class="grid grid-cols-2 gap-x-8 gap-y-1 text-sm shrink-0">
                @if($project->contract_price)
                    <dt class="text-gray-500">{{ __('intelligence::project_detail.contract_price') }}</dt>
                    <dd class="font-mono text-right">{{ $fmt($project->contract_price) }}</dd>
                @endif
                @if($project->type !== null)
                    @php
                        $typeBg = match($project->type_color) {
                            'blue'   => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
                            'green'  => 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
                            'purple' => 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300',
                            default  => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
                        };
                    @endphp
                    <dt class="text-gray-500">{{ __('intelligence::project_detail.type') }}</dt>
                    <dd class="text-right">
                        <span class="inline-block px-2 py-0.5 rounded text-xs font-medium {{ $typeBg }}"
                              title="CAFCA type: {{ $project->type }}">
                            {{ $project->type_label }}
                        </span>
                    </dd>
                @endif
                @if($project->state !== null)
                    @php
                        $stateBg = match($project->state_color) {
                            'green'  => 'bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
                            'orange' => 'bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
                            'red'    => 'bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300',
                            'gray'   => 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-400',
                            default  => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
                        };
                    @endphp
                    <dt class="text-gray-500">{{ __('intelligence::project_detail.status') }}</dt>
                    <dd class="text-right">
                        <span class="inline-block px-2 py-0.5 rounded text-xs font-medium {{ $stateBg }}"
                              title="CAFCA state: {{ $project->state }}">
                            {{ $project->state_label }}
                        </span>
                    </dd>
                @endif
            </dl>
        </div>
    </x-filament::section>

    {{-- KPI cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-5 gap-4">
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.kpi.invoiced') }}</p>
            <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-white font-mono">{{ $fmt($totalInvoiced) }}</p>
        </div>
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.kpi.received') }}</p>
            <p class="mt-1 text-lg font-semibold text-green-700 dark:text-green-400 font-mono">{{ $fmt($totalPaid) }}</p>
        </div>
        <div class="rounded-xl border {{ $openBalance > 0 ? 'border-orange-300 dark:border-orange-700' : 'border-gray-200 dark:border-gray-700' }} bg-white dark:bg-gray-900 p-4">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.kpi.open_balance') }}</p>
            <p class="mt-1 text-lg font-semibold {{ $openBalance > 0 ? 'text-orange-700 dark:text-orange-400' : 'text-gray-900 dark:text-white' }} font-mono">{{ $fmt($openBalance) }}</p>
            @if($overdueCount > 0)
                <p class="text-xs text-red-600 dark:text-red-400 mt-0.5">{{ $overdueCount }} {{ __('intelligence::project_detail.kpi.overdue') }}</p>
            @endif
        </div>
        <div class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-900 p-4">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.kpi.total_costs') }}</p>
            <p class="mt-1 text-lg font-semibold text-gray-900 dark:text-white font-mono">{{ $fmt($totalCost) }}</p>
        </div>
        <div class="rounded-xl border {{ $unbilledCost > 0 ? 'border-red-300 dark:border-red-700' : 'border-gray-200 dark:border-gray-700' }} bg-white dark:bg-gray-900 p-4">
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.kpi.unbilled_cost') }}</p>
            <p class="mt-1 text-lg font-semibold {{ $unbilledCost > 0 ? 'text-red-700 dark:text-red-400' : 'text-gray-900 dark:text-white' }} font-mono">{{ $fmt($unbilledCost) }}</p>
        </div>
    </div>

    {{-- Facturen --}}
    <x-filament::section>
        <x-slot name="heading">
            {{ __('intelligence::project_detail.invoices.heading') }}
            <span class="ml-2 text-xs font-normal text-gray-400">({{ $invoices->count() }})</span>
        </x-slot>

        @if($invoices->isEmpty())
            <p class="text-sm text-gray-400 italic">{{ __('intelligence::project_detail.invoices.empty') }}</p>
        @else
            <div class="overflow-x-auto -mx-4 sm:mx-0">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 text-left">
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400">ID</th>
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.invoices.columns.date') }}</th>
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400 text-right">{{ __('intelligence::project_detail.invoices.columns.amount_excl_vat') }}</th>
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.invoices.columns.due_date') }}</th>
                            <th class="pb-2 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.invoices.columns.status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach($invoices as $inv)
                            @php
                                $isOverdue = !$inv->fl_paid && $inv->date_expiration?->isPast();
                                $isCN = str_starts_with((string)$inv->id, 'CN');
                            @endphp
                            <tr class="{{ $isCN ? 'bg-orange-50/40 dark:bg-orange-900/10' : 'hover:bg-gray-50 dark:hover:bg-gray-800/50' }}">
                                <td class="py-2 pr-4 font-mono text-xs text-gray-500">
                                    {{ $inv->id }}
                                    @if($isCN)
                                        <span class="ml-1 px-1 py-0.5 rounded text-xs bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-300">
                                            {{ __('intelligence::project_detail.invoices.credit_note') }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">
                                    {{ $inv->date ? $inv->date->format('d/m/Y') : '—' }}
                                </td>
                                <td class="py-2 pr-4 font-mono text-right {{ $isCN ? 'text-orange-700 dark:text-orange-400' : '' }}">
                                    @if($isCN)<span class="mr-0.5">−</span>@endif{{ $fmt($inv->total_price_vat_excl) }}
                                </td>
                                <td class="py-2 pr-4 text-gray-500 dark:text-gray-400 text-sm">
                                    @if($inv->date_expiration)
                                        <span class="{{ $isOverdue ? 'text-red-600 dark:text-red-400 font-medium' : '' }}">
                                            {{ $inv->date_expiration->format('d/m/Y') }}
                                        </span>
                                        @if($isOverdue)
                                            <span class="ml-1 text-xs text-red-500">
                                                (+{{ $inv->date_expiration->diffInDays() }}d)
                                            </span>
                                        @endif
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="py-2">
                                    @if($inv->fl_paid)
                                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300">
                                            {{ __('intelligence::project_detail.invoices.paid') }}
                                        </span>
                                    @elseif($isOverdue)
                                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300">
                                            {{ __('intelligence::project_detail.invoices.overdue') }}
                                        </span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-xs font-medium bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300">
                                            {{ __('intelligence::project_detail.invoices.open') }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 dark:border-gray-600">
                        <tr>
                            <td colspan="2" class="pt-2 text-xs text-gray-500">{{ __('intelligence::project_detail.invoices.total') }}</td>
                            <td class="pt-2 pr-4 font-mono text-right font-semibold">{{ $fmt($totalInvoiced) }}</td>
                            <td></td>
                            <td class="pt-2 text-xs text-gray-500">
                                <span class="text-green-700 dark:text-green-400 font-medium">{{ $fmt($totalPaid) }}</span>
                                {{ __('intelligence::project_detail.invoices.paid_suffix') }} ·
                                <span class="{{ $openBalance > 0 ? 'text-orange-700 dark:text-orange-400 font-medium' : '' }}">{{ $fmt($openBalance) }}</span>
                                {{ __('intelligence::project_detail.invoices.open_suffix') }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- Kosten overzicht --}}
    <x-filament::section>
        <x-slot name="heading">
            {{ __('intelligence::project_detail.costs.heading') }}
            <span class="ml-2 text-xs font-normal text-gray-400">({{ $costs->count() }} {{ __('intelligence::project_detail.costs.lines_count') }})</span>
        </x-slot>

        @if($costs->isEmpty())
            <p class="text-sm text-gray-400 italic">{{ __('intelligence::project_detail.costs.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 text-left">
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.costs.columns.type') }}</th>
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400 text-right">{{ __('intelligence::project_detail.costs.columns.lines') }}</th>
                            <th class="pb-2 pr-4 font-medium text-gray-500 dark:text-gray-400 text-right">{{ __('intelligence::project_detail.costs.columns.total') }}</th>
                            <th class="pb-2 font-medium text-gray-500 dark:text-gray-400 text-right">{{ __('intelligence::project_detail.costs.columns.unbilled') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach($costsByType as $row)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="py-2 pr-4">
                                    <span class="font-medium text-gray-700 dark:text-gray-200">
                                        {{ $costTypeLabel($row['type']) }}
                                    </span>
                                    @if(\Modules\Performance\Models\Mirror\MirrorCost::priceTypeIsProvisional($row['type']))
                                        <span class="ml-1 text-xs text-amber-500 dark:text-amber-400 italic"
                                              title="CAFCA price_type 0 — niet aanwezig in ERP lookup; vermoedelijk vrije invoer / legacy. Te bevestigen met Bert Bertels.">
                                            (vrij?)
                                        </span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 text-right text-gray-500">{{ $row['count'] }}</td>
                                <td class="py-2 pr-4 text-right font-mono">{{ $fmt($row['amount']) }}</td>
                                <td class="py-2 text-right font-mono {{ $row['unbilled'] > 0 ? 'text-red-700 dark:text-red-400 font-medium' : 'text-gray-400' }}">
                                    {{ $fmt($row['unbilled']) }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-gray-300 dark:border-gray-600">
                        <tr>
                            <td class="pt-2 text-xs text-gray-500">{{ __('intelligence::project_detail.costs.total') }}</td>
                            <td class="pt-2 pr-4 text-right font-semibold text-gray-500">{{ $costs->count() }}</td>
                            <td class="pt-2 pr-4 text-right font-mono font-semibold">{{ $fmt($totalCost) }}</td>
                            <td class="pt-2 text-right font-mono font-semibold {{ $unbilledCost > 0 ? 'text-red-700 dark:text-red-400' : '' }}">{{ $fmt($unbilledCost) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- Guardian alerts history --}}
    <x-filament::section>
        <x-slot name="heading">
            {{ __('intelligence::project_detail.alerts.heading') }}
            <span class="ml-2 text-xs font-normal text-gray-400">({{ $alerts->count() }})</span>
        </x-slot>

        @if($alerts->isEmpty())
            <p class="text-sm text-gray-400 italic">{{ __('intelligence::project_detail.alerts.empty') }}</p>
        @else
            <div class="overflow-x-auto -mx-4 sm:mx-0">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 dark:border-gray-700 text-left">
                            <th class="pb-2 pr-3 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.alerts.columns.period') }}</th>
                            <th class="pb-2 pr-3 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.alerts.columns.type') }}</th>
                            <th class="pb-2 pr-3 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.alerts.columns.severity') }}</th>
                            <th class="pb-2 pr-3 font-medium text-gray-500 dark:text-gray-400 text-right">{{ __('intelligence::project_detail.alerts.columns.amount') }}</th>
                            <th class="pb-2 pr-3 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.alerts.columns.status') }}</th>
                            <th class="pb-2 font-medium text-gray-500 dark:text-gray-400">{{ __('intelligence::project_detail.alerts.columns.note') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-800">
                        @foreach($alerts as $alert)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/50">
                                <td class="py-2 pr-3 font-mono text-xs text-gray-500 whitespace-nowrap">
                                    {{ str_pad($alert->period_month, 2, '0', STR_PAD_LEFT) }}/{{ $alert->period_year }}
                                </td>
                                <td class="py-2 pr-3 text-gray-700 dark:text-gray-300">
                                    {{ $alertTypeLabels[$alert->alert_type] ?? $alert->alert_type }}
                                </td>
                                <td class="py-2 pr-3">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $severityColors[$alert->severity] ?? 'bg-gray-100 text-gray-600' }}">
                                        {{ ucfirst($alert->severity) }}
                                    </span>
                                </td>
                                <td class="py-2 pr-3 text-right tabular-nums">
                                    @if(isset($amountLabel[$alert->alert_type]))
                                        <span class="block text-xs text-gray-400 dark:text-gray-500 mb-0.5">
                                            {{ $amountLabel[$alert->alert_type] }}
                                        </span>
                                    @endif
                                    <span class="font-mono text-gray-700 dark:text-gray-300">
                                        {{ $alertAmount($alert) !== null ? $fmt($alertAmount($alert)) : '—' }}
                                    </span>
                                </td>
                                <td class="py-2 pr-3">
                                    <span class="px-2 py-0.5 rounded-full text-xs font-medium {{ $statusColors[$alert->status] ?? 'bg-gray-100 text-gray-600' }}">
                                        {{ $statusLabels[$alert->status] ?? $alert->status }}
                                    </span>
                                </td>
                                <td class="py-2 text-xs text-gray-500 dark:text-gray-400 max-w-xs truncate" title="{{ $alert->resolution_notes }}">
                                    {{ $alert->resolution_notes ?? '—' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- Conditional link to AI Insights --}}
    @if($insightUrl)
        <x-filament::section>
            <div class="flex items-center justify-between">
                <div>
                    <p class="font-medium text-gray-900 dark:text-white">
                        {{ __('intelligence::project_detail.insights.available') }}
                    </p>
                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-0.5">
                        {{ __('intelligence::project_detail.insights.description') }}
                    </p>
                </div>
                <x-filament::button
                    color="primary"
                    tag="a"
                    :href="$insightUrl"
                    icon="heroicon-o-sparkles"
                >
                    {{ __('intelligence::project_detail.insights.view') }}
                </x-filament::button>
            </div>
        </x-filament::section>
    @endif

</x-filament-panels::page>
