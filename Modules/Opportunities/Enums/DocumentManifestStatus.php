<?php

declare(strict_types=1);

namespace Modules\Opportunities\Enums;

/**
 * Outcome of reading a tender portal's document manifest. Shared by every
 * portal connector, which is why it carries no portal's name.
 *
 * NoLongerPublic is a real, observed state and not an error: a tender whose
 * publication period has ended stops being readable. Each portal signals it
 * differently -- RIB serves HTTP 200 while rendering no document blocks at
 * all, cosinex serves HTTP 404, aumass serves HTTP 200 with a specific
 * "Die Veröffentlichung wurde nicht gefunden." page title -- and all three
 * mean the same thing here.
 *
 * DocumentsUnavailable is a different, weaker state (CLA-572): a real,
 * still-valid tender whose own page simply rendered no document table, with
 * no evidence either way about whether it is open or withdrawn. Verified
 * live against aumass: the exact same page shape occurs for a confirmed-open
 * tender (deadline in the future) and for two confirmed-closed ones (deadline
 * long past) -- absence of the table does not correlate with open/closed
 * status on that portal at all, so it must never be reported as
 * NoLongerPublic. Currently only aumass produces this state; RIB and
 * cosinex's NoLongerPublic inference remains reliable and unchanged.
 *
 * Both non-Available states are deliberately distinct from an Available
 * manifest that happens to list zero files -- that is a confirmed fact,
 * these are not.
 */
enum DocumentManifestStatus: string
{
    case Available = 'available';
    case NoLongerPublic = 'no_longer_public';
    case DocumentsUnavailable = 'documents_unavailable';
}
