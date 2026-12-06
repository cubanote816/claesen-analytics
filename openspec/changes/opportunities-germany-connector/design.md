# CLA-426 — Design: Germany Connector

## Context

See proposal.md's Research section for the full verified field-mapping
findings — this document covers only what that section doesn't: the exact
code shape, status-resolution rule detail, and testing plan.

## `GermanyClient` (copy of `TenderNedClient`'s shape, different publication id)

```php
GET https://data.open-contracting.org/en/publication/136/download?name={year}.jsonl.gz
```

Identical retry policy, `gzdecode()`, and line-by-line JSON decoding as
`TenderNedClient::fetchYear()`. No new backoff logic — the exact same
constants/predicate, copied rather than shared (matching this codebase's
existing `TedClient`/`TenderNedClient` precedent of independent classes).

## Status resolution (closed, honest about what this source cannot say)

```
At least one award with a non-empty `suppliers` array
  AND that award has `value.amount` set          -> Complete
Anything else (no awards, awards without suppliers,
  awards without a value)                         -> Unknown
```

Never `Active`. TED's `form-type=competition` and NRW's "no
`AWARDED_CONTRACT` yet" both give a genuine *open, not-yet-decided*
signal this source simply does not have (no `noticeType`, no `status`, no
`milestones` anywhere in 220,220 real records) — asserting `Active` here
would be inventing a signal, not reading one. `Unknown` is the correct,
honest default per every other mapper's own established discipline
(`TedNoticeMapper::FORM_TYPE_STATUS`, `TenderNedRecordMapper::NOTICE_TYPE_STATUS`
both already default absent/unrecognized values to `Unknown` rather than
an assumed affirmative).

## CPV collection (per-item, deduplicated)

```php
private function cpvCodes(array $tender): ?array
{
    $codes = [];
    foreach ($tender['items'] ?? [] as $item) {
        $id = $item['classification']['id'] ?? null;
        if ($id !== null) {
            $codes[] = TedCpvScope::normalize($id);
        }
    }
    $codes = array_values(array_unique($codes));
    return $codes === [] ? null : $codes;
}
```

## Buyer resolution (keyed on `identifier.id`, the reliable path)

```php
$buyerId = $record['buyer']['identifier']['id'] ?? null;
```

Everything else (the `firstOrCreate` shape, `display_name`, the
`evidence_locator`/`observed_at` pair) is identical to
`TenderNedRecordMapper::resolveBuyer()`.

## Testing

- `GermanyClientTest` — same four cases as `TenderNedClientTest`/
  `NrwClientTest` (success, 429-then-success retry, bounded failure,
  no-retry-on-other-4xx), against the real fixture.
- `GermanyRecordMapperTest` — against the 6-record real fixture: the two
  in-scope-CPV notices map correctly (one `Complete` via its real award,
  one `Unknown`); the out-of-scope notice, tested at the job level via
  `TedCpvScope::matches()`, not mapped; the CPV-suffix notice's codes are
  correctly normalized; the multi-lot-award notice resolves
  `value_amount`/`value_currency` from its first supplier-bearing award;
  the no-documents notice gets `evidence_locator = ''`; `submission_deadline_at`
  is null for every record (source-wide limitation, not per-record
  variance); re-processing the same fixture is idempotent; no raw payload
  column.
- `FetchGermanyNoticesJobTest` — same three assertions as
  `FetchTenderNedNoticesJobTest` (dispatch ingests expected rows, not
  scheduled, not auto-dispatched from provider code) plus the malformed-record
  resilience test.

## Rollout and rollback

Additive only. Rollback is a straight file deletion (see proposal.md).

## Acceptance traceability

| Proposal acceptance outcome | Verified by |
|---|---|
| Client returns real records with bounded backoff | `GermanyClientTest` |
| Correct CPV/buyer/status/deadline resolution per verified field paths | `GermanyRecordMapperTest` |
| Job dispatchable, not automatic, malformed-record resilient | `FetchGermanyNoticesJobTest` |
| `ModuleInertnessTest` unaffected | existing `Jobs/` exception covers it |
