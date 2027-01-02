@php
    /**
     * CLA-936 (022 D1): «From the ERP» — name, client and address as read-only text, on the view and edit pages.
     *
     * @var array{heading: string, note: string, rows: array<int, array{label: string, value: ?string}>} $data
     */
    $data = $erp ?? $getState();
@endphp

@once
    <style>
        .fieldops-erp-block__heading {
            margin: 0 0 0.75rem;
            color: #0f172a;
            font-size: 0.95rem;
            font-weight: 800;
        }

        .fieldops-erp-block__list {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(14rem, 1fr));
            gap: 0.75rem 1.5rem;
            margin: 0;
        }

        .fieldops-erp-block__label {
            color: #64748b;
            font-size: 0.68rem;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }

        .fieldops-erp-block__value {
            margin: 0.25rem 0 0;
            color: #0f172a;
            font-size: 0.95rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .fieldops-erp-block__note {
            margin: 0.85rem 0 0;
            color: #64748b;
            font-size: 0.8rem;
        }

        .dark .fieldops-erp-block__heading,
        .dark .fieldops-erp-block__value {
            color: #e2e8f0;
        }

        .dark .fieldops-erp-block__label,
        .dark .fieldops-erp-block__note {
            color: #94a3b8;
        }
    </style>
@endonce

<section class="fieldops-erp-block w-full" data-fieldops-erp-block>
    <h3 class="fieldops-erp-block__heading">{{ $data['heading'] }}</h3>

    <dl class="fieldops-erp-block__list">
        @foreach ($data['rows'] as $row)
            <div>
                <dt class="fieldops-erp-block__label">{{ $row['label'] }}</dt>
                <dd class="fieldops-erp-block__value">{{ filled($row['value'] ?? null) ? $row['value'] : '—' }}</dd>
            </div>
        @endforeach
    </dl>

    <p class="fieldops-erp-block__note">{{ $data['note'] }}</p>
</section>
