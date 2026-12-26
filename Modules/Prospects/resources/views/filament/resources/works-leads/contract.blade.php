{{--
    CLA-617 (OPP-026) — the contract in full.

    Read-only, and the whole point of the screen: the award titles TED publishes
    are real paragraphs (~450 characters), so the table truncates them and the
    contract cannot actually be read from the row. This is where the reason to
    pick up the phone is spelled out, plus the CPV codes the table never showed.

    A plain Blade partial rather than a schema of entries: the content is then a
    value a test can assert, instead of component configuration a test cannot
    reach (Filament mounts modals on the client, so nothing of this is in the
    HTML the harness renders).

    @var \Modules\Prospects\Models\WorksLeadProject $project
--}}
@php
    $amount = $project->value_amount === null
        ? null
        : number_format((float) $project->value_amount, 2, ',', '.');

    $fields = [
        [
            'label' => __('prospects::resource.works_lead.fields.publication_number'),
            'value' => $project->publication_number ?: '—',
        ],
        [
            'label' => __('prospects::resource.works_lead.fields.published_at'),
            'value' => $project->published_at?->translatedFormat('j F Y') ?? '—',
        ],
        [
            'label' => __('prospects::resource.works_lead.fields.buyer'),
            'value' => $project->buyer_name ?: '—',
        ],
        [
            'label' => __('prospects::resource.works_lead.fields.value'),
            'value' => $amount === null
                ? '—'
                : trim($amount.' '.($project->value_currency ?? '')),
        ],
        [
            'label' => __('prospects::resource.works_lead.fields.observed_at'),
            'value' => $project->observed_at?->translatedFormat('j F Y H:i') ?? '—',
        ],
        [
            'label' => __('prospects::resource.works_lead.fields.cpv_codes'),
            'value' => empty($project->cpv_codes) ? '—' : implode(', ', $project->cpv_codes),
        ],
    ];
@endphp

<dl class="grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
    @foreach ($fields as $field)
        <div>
            <dt class="text-xs font-semibold uppercase tracking-widest text-gray-400 dark:text-gray-500">
                {{ $field['label'] }}
            </dt>
            <dd class="mt-1 text-sm text-gray-950 dark:text-white">
                {{ $field['value'] }}
            </dd>
        </div>
    @endforeach

    {{-- The title gets the full width: it is the longest field by far, and it is
         the one that says whether this contract is worth a call. --}}
    <div class="sm:col-span-2">
        <dt class="text-xs font-semibold uppercase tracking-widest text-gray-400 dark:text-gray-500">
            {{ __('prospects::resource.works_lead.fields.title') }}
        </dt>
        <dd class="mt-1 text-sm text-gray-950 dark:text-white whitespace-pre-line">
            {{ $project->title ?: '—' }}
        </dd>
    </div>
</dl>

{{-- CLA-618 (OPP-027) — the origin. A publication number nobody can look up is a
     claim; this is the evidence, and it is the whole reason this link exists. --}}
@if ($noticeUrl = $project->noticeUrl())
    <div class="mt-6 border-t border-gray-100 pt-4 dark:border-white/10">
        <a
            href="{{ $noticeUrl }}"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex items-center gap-2 text-sm font-medium text-primary-600 hover:underline dark:text-primary-400"
        >
            <x-filament::icon icon="heroicon-m-arrow-top-right-on-square" class="h-4 w-4" />
            {{ __('prospects::resource.works_lead.actions.view_on_ted') }}
        </a>
        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
            {{ __('prospects::resource.works_lead.actions.view_on_ted_help') }}
        </p>
    </div>
@endif
