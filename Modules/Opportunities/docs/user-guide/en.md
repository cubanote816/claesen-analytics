---
module: Opportunities
title: Opportunities user guide
navigation_label: Opportunities
locale: en
summary: How tenders found on public procurement portals become opportunities, how they are scored, how you give feedback, record Bid / No-Bid decisions, outcomes and cost assessments, and how to read the works awards, the business rules and the Belgian market page.
---
## Overview {#overview}

The Opportunities module finds public tenders that may suit Claesen, evaluates them and keeps the team's decisions on them. An opportunity is one public procurement procedure, for example one tender from a Belgian, Dutch or German buyer. The system reads the tender notices from public portals, scores how well each one fits, and ranks them so that a person can decide what to do. The list ranks; a person decides.

The screens are in [[nav:navigation.groups.growth_acquisition > opportunities::resource.opportunities.navigation]], [[nav:navigation.groups.growth_acquisition > opportunities::resource.commercial_preferences.navigation]], [[nav:navigation.groups.growth_acquisition > opportunities::resource.works_award.navigation]] and [[nav:navigation.groups.growth_acquisition > opportunities::belgian_market.navigation_label]].

The short version:

1. Notices arrive from the [procurement portals](#data-sources) on their own.
2. Each notice is [evaluated](#evaluation) and gets a tier and a fit score.
3. You open an opportunity in [[label:opportunities::resource.opportunities.navigation]], read the notice and the evaluation, and [give feedback](#action-opportunity-recordRelevance), [record a Bid / No-Bid decision](#action-opportunity-recordPursuitDecision) and, later, [record the outcome](#action-opportunity-recordCommercialOutcome).
4. The [weekly digest](#weekly-digest) can mail the best open opportunities; it is not sent yet.

All screens of this module carry a BETA badge. Hover over it to read its explanation: [[label:opportunities::resource.beta_tooltip]]

## Who can do what {#access}

Only super admins and admins can open the Opportunities screens, and this guide follows the same rule. Technicians and other roles do not see the module.

Nothing in the module can be deleted. Decisions, feedback, outcomes and cost assessments are kept as a history: a correction is a new entry, and the older ones stay visible.

## Where the tenders come from {#data-sources}

The system reads the public notices of these portals:

- **TED**, the European Union's tender portal. Open tenders are read automatically every day at 06:00. TED award notices for works and design are read automatically every day at 06:30, over the last 30 days; they feed [[label:opportunities::resource.works_award.navigation]].
  From those award notices, works leads are prepared automatically every day at 07:15.
- **BOSA** (publicprocurement.be), the Belgian publication portal. It feeds [[label:opportunities::belgian_market.navigation_label]]. It was loaded once, by hand, with the notices since 1 January 2026; it is not read on a schedule yet.
- **TenderNed**, the Dutch portal. Not loaded so far.
- **Vergabemarktplatz NRW** (evergabe.nrw.de), the portal of North Rhine-Westphalia. Not loaded so far.
- **Germany: federal tenders (BeschA, via Open Contracting)**: the procurement data of the German federal procurement office (Beschaffungsamt des BMI), downloaded as one file per year from the Open Contracting Data Registry. Not loaded so far.

All times are Brussels time. Only TED is read on a schedule. The other sources are loaded by hand by a technical administrator, so their data can be older or missing. If you miss a tender, ask a technical administrator when that source was last loaded.

A tender that is published again or changed becomes a new notice on the same opportunity. The screens always show the latest notice.

## How an opportunity is evaluated {#evaluation}

An evaluation is made per notice, and nobody has to fill anything in for it. New TED tenders are evaluated automatically every day at 07:30, after they are read. Tenders from the other sources are evaluated when a technical administrator starts it, so a new opportunity from those sources can show [[label:opportunities::resource.opportunities.no_evaluation]] for a while. A tender whose submission deadline has already passed is not evaluated: it stays in the list and on [[label:opportunities::belgian_market.navigation_label]], but it gets no tier or fit score.

The reading of the tender text is done by AI, and every screen and email that shows an evaluation says so: [[label:opportunities::resource.opportunities.ai_disclosure]] Treat it as a first reading to check, not as a decision.

An evaluation looks at three things, each only when the information is known:

- **Technical fit:** whether Claesen can deliver what the tender asks.
- **Economic attractiveness:** whether the expected margin is above the minimum margin. This needs a [cost assessment](#cost-assessments); without it, profitability stays unknown and is never guessed.
- **Temporal viability:** whether enough time remains before the submission deadline to prepare an offer. A short preparation time is flagged.

The result is shown in the fields [[label:opportunities::resource.opportunities.fields.tier]], [[label:opportunities::resource.opportunities.fields.fit_score]], [[label:opportunities::resource.opportunities.fields.evidence_coverage]] and [[label:opportunities::resource.opportunities.fields.profitability_status]]. The evidence coverage says how much of the evaluation rests on known information.

The tier says what to do with the opportunity:

| Tier | Meaning |
| --- | --- |
| `scored` | Evaluated with enough evidence and no open risk. It has a fit score. |
| `needs_review` | A person must look at it: evidence coverage is too low or at least one risk or missing item was flagged. |
| `deprioritized` | Someone marked it as `irrelevant` through [relevance feedback](#action-opportunity-recordRelevance). |
| `incomplete` | The AI could not read the tender text. It has no fit score. |
| `eliminated` | Ruled out: its country is declared excluded in a [business rule](#commercial-preferences), or it requires a capability that Claesen does not have. It has no fit score. |

The values of the tier, the profitability and the AI extraction status are shown as written above, not translated.

A No-Bid decision and a Lost outcome are shown as context on later evaluations; they do not change the score.

## Opportunities {#opportunities}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.opportunities.navigation]] lists every opportunity, best first: the highest [[label:opportunities::resource.opportunities.fields.fit_score]] on top, then the earliest [[label:opportunities::resource.opportunities.fields.deadline]]. Opportunities that are not evaluated yet, or that have no known deadline, come last. Search on the title to find one.

The columns are [[label:opportunities::resource.opportunities.fields.title]], [[label:opportunities::resource.opportunities.fields.country]], [[label:opportunities::resource.opportunities.fields.deadline]], [[label:opportunities::resource.opportunities.fields.required_accreditation]], [[label:opportunities::resource.opportunities.fields.tier]], [[label:opportunities::resource.opportunities.fields.fit_score]] and [[label:opportunities::resource.opportunities.fields.profitability_status]].

Opportunities cannot be created, edited or deleted here: they come from the portals.

## An opportunity {#opportunity-record}

Open an opportunity to see two sections.

**[[label:opportunities::resource.opportunities.notice_section]]**: the latest notice with its [[label:opportunities::resource.opportunities.fields.title]], [[label:opportunities::resource.opportunities.fields.description]], [[label:opportunities::resource.opportunities.fields.buyer]], [[label:opportunities::resource.opportunities.fields.country]], [[label:opportunities::resource.opportunities.fields.cpv_codes]], [[label:opportunities::resource.opportunities.fields.deadline]], [[label:opportunities::resource.opportunities.fields.required_accreditation]] and [[label:opportunities::resource.opportunities.fields.value]]. The required accreditation is shown per category and class. When the notice names none, or the system could not read it, you see: [[label:opportunities::resource.opportunities.no_accreditation]]

**[[label:opportunities::resource.opportunities.evaluation_section]]**: the AI notice, the [[label:opportunities::resource.opportunities.fields.tier]], the [[label:opportunities::resource.opportunities.fields.fit_score]], the [[label:opportunities::resource.opportunities.fields.evidence_coverage]], the [[label:opportunities::resource.opportunities.fields.profitability_status]] and the [[label:opportunities::resource.opportunities.fields.ai_status]]. This section only appears once the opportunity has been evaluated.

At the top of the page are the three buttons below. Under the sections are four tables: [[label:opportunities::resource.opportunities.relations.feedback]], [[label:opportunities::resource.opportunities.relations.pursuit_decisions]], [[label:opportunities::resource.opportunities.relations.commercial_outcomes]] and [[label:opportunities::resource.opportunities.relations.cost_assessments]]. See [the history tables](#history).

### [[action:opportunities::resource.opportunities.actions.record_relevance]] {#action-opportunity-recordRelevance}

Tell the system whether this opportunity is relevant for Claesen. Choose the [[label:opportunities::resource.opportunities.actions.assessment]]: `relevant`, `irrelevant` or `not_sure`. Optionally choose a [[label:opportunities::resource.opportunities.actions.reason_category]] (`service_fit`, `cost_margin`, `travel`, `temporal_capacity`, `deadline` or `other`) and add a [[label:opportunities::resource.opportunities.actions.reason]].

Saving shows the message [[label:opportunities::resource.opportunities.actions.feedback_recorded]] and reloads the page. The entry appears in the [[label:opportunities::resource.opportunities.relations.feedback]] table with your name and the time.

`irrelevant` moves the opportunity to the `deprioritized` tier the next time it is evaluated. Feedback is never overwritten: if two people disagree, both entries are shown.

### [[action:opportunities::resource.opportunities.actions.record_pursuit_decision]] {#action-opportunity-recordPursuitDecision}

Record whether Claesen goes for this tender. Choose the [[label:opportunities::resource.opportunities.actions.state]]: `bid`, `no_bid`, `pending` (not decided yet) or `unknown`. Optionally add a [[label:opportunities::resource.opportunities.actions.rationale]].

Saving shows [[label:opportunities::resource.opportunities.actions.pursuit_decision_recorded]]. The entry appears in the [[label:opportunities::resource.opportunities.relations.pursuit_decisions]] table. A `no_bid` decision takes the opportunity out of the [weekly digest](#weekly-digest). A new decision never changes the older ones, the feedback or the outcome.

### [[action:opportunities::resource.opportunities.actions.record_commercial_outcome]] {#action-opportunity-recordCommercialOutcome}

Record how the tender ended. Choose the [[label:opportunities::resource.opportunities.actions.state]]: `won`, `lost`, `not_yet_known` or `unknown`.

A `won` or `lost` outcome needs proof:

- an [[label:opportunities::resource.opportunities.actions.outcome_at]], and
- at least one of [[label:opportunities::resource.opportunities.actions.evidence_notice_id]] (pick one of the notices of this opportunity), [[label:opportunities::resource.opportunities.actions.evidence_locator]] or [[label:opportunities::resource.opportunities.actions.evidence_sha256]].

Without them the form shows "A Won or Lost outcome requires an outcome date." or "A Won or Lost outcome requires at least one evidence field." and nothing is saved. Optionally add a [[label:opportunities::resource.opportunities.actions.rationale]].

Saving shows [[label:opportunities::resource.opportunities.actions.commercial_outcome_recorded]]. The entry appears in the [[label:opportunities::resource.opportunities.relations.commercial_outcomes]] table. A `won` or `lost` outcome takes the opportunity out of the [weekly digest](#weekly-digest).

## The history tables {#history}

Three tables under an opportunity show what people recorded, newest first:

- [[label:opportunities::resource.opportunities.relations.feedback]]: [[label:opportunities::resource.opportunities.relations.assessment]], [[label:opportunities::resource.opportunities.relations.reason_category]], [[label:opportunities::resource.opportunities.relations.reason]], [[label:opportunities::resource.opportunities.relations.actor]] and [[label:opportunities::resource.opportunities.relations.when]].
- [[label:opportunities::resource.opportunities.relations.pursuit_decisions]]: [[label:opportunities::resource.opportunities.relations.state]], [[label:opportunities::resource.opportunities.relations.rationale]], [[label:opportunities::resource.opportunities.relations.actor]] and [[label:opportunities::resource.opportunities.relations.when]].
- [[label:opportunities::resource.opportunities.relations.commercial_outcomes]]: [[label:opportunities::resource.opportunities.relations.state]], [[label:opportunities::resource.opportunities.relations.outcome_at]], [[label:opportunities::resource.opportunities.relations.evidence]], [[label:opportunities::resource.opportunities.relations.rationale]], [[label:opportunities::resource.opportunities.relations.actor]] and [[label:opportunities::resource.opportunities.relations.when]].

These tables are read-only. The three histories are independent of each other: a No-Bid decision is not a Lost outcome, and an outcome never rewrites earlier feedback or decisions.

## Cost assessments {#cost-assessments}

The [[label:opportunities::resource.opportunities.relations.cost_assessments]] table lists the cost estimates that were recorded for an opportunity, newest first: [[label:opportunities::resource.opportunities.relations.when]], [[label:opportunities::resource.opportunities.relations.cost_total]] (the sum of the lines that apply, in EUR), [[label:opportunities::resource.opportunities.relations.rationale]] and [[label:opportunities::resource.opportunities.relations.actor]].

The evaluation uses the latest assessment to work out the expected margin. A cost assessment can be added but never edited or deleted. To correct figures, record a new assessment; the older one stays visible as history.

### [[action:opportunities::resource.opportunities.relations.cost_create]] {#action-opportunity-cost-assessments-create}

The form opens with the four required cost lines already in place: [[label:opportunities::resource.opportunities.relations.cost_category_execution]], [[label:opportunities::resource.opportunities.relations.cost_category_transport]], [[label:opportunities::resource.opportunities.relations.cost_category_lodging]] and [[label:opportunities::resource.opportunities.relations.cost_category_per_diem]]. All four are required: [[label:opportunities::resource.opportunities.relations.cost_lines_help]]

For each line in [[label:opportunities::resource.opportunities.relations.cost_lines]]:

1. Choose the [[label:opportunities::resource.opportunities.relations.cost_category]]. You can add lines for [[label:opportunities::resource.opportunities.relations.cost_category_machinery]], [[label:opportunities::resource.opportunities.relations.cost_category_financing]] and [[label:opportunities::resource.opportunities.relations.cost_category_other]]. A category can be used once.
2. Choose the [[label:opportunities::resource.opportunities.relations.cost_applicability]]: [[label:opportunities::resource.opportunities.relations.cost_applies]] or [[label:opportunities::resource.opportunities.relations.cost_not_applicable]].
3. When it applies, enter the [[label:opportunities::resource.opportunities.relations.cost_amount]] (zero or more). The [[label:opportunities::resource.opportunities.relations.cost_currency]] is fixed to EUR.
4. When it does not apply, explain why in [[label:opportunities::resource.opportunities.relations.cost_note]] (required). [[label:opportunities::resource.opportunities.relations.cost_note_help]]

Optionally add a [[label:opportunities::resource.opportunities.relations.rationale]] (up to 2000 characters) and say where the figures come from in [[label:opportunities::resource.opportunities.relations.evidence]] (up to 1024 characters): [[label:opportunities::resource.opportunities.relations.evidence_help]]

The new assessment is used the next time the opportunity is evaluated.

## Business rules {#commercial-preferences}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.commercial_preferences.navigation]] holds the countries Claesen prefers or does not want to work in. The evaluation reads the active rules: a notice from a country that an active rule excludes gets the `eliminated` tier.

The list shows [[label:opportunities::resource.commercial_preferences.fields.scope]], [[label:opportunities::resource.commercial_preferences.fields.source]] (or [[label:opportunities::resource.commercial_preferences.global]] when the rule applies to every portal), [[label:opportunities::resource.commercial_preferences.fields.country]], [[label:opportunities::resource.commercial_preferences.fields.disposition]], [[label:opportunities::resource.commercial_preferences.fields.is_active]] ([[label:opportunities::resource.commercial_preferences.active]] or [[label:opportunities::resource.commercial_preferences.archived]]), [[label:opportunities::resource.commercial_preferences.fields.updated_by]] and [[label:opportunities::resource.commercial_preferences.fields.updated_at]].

A rule is never deleted. Switch [[label:opportunities::resource.commercial_preferences.fields.is_active]] off to archive it: [[label:opportunities::resource.commercial_preferences.fields.is_active_help]]

A rule can only be applied to a notice that has a country as a two-letter code. When the country is missing or written in another form, the notice is not eliminated on country grounds and the evaluation records that this check could not be made.

### [[action:filament-actions::create.single.label?label=opportunities::resource.commercial_preferences.model_label]] {#action-commercial-preference-create}

1. Choose the [[label:opportunities::resource.commercial_preferences.fields.scope]]: `global` (every portal) or `source` (one portal). With `source`, also choose the [[label:opportunities::resource.commercial_preferences.fields.source]].
2. Enter the [[label:opportunities::resource.commercial_preferences.fields.country]]. [[label:opportunities::resource.commercial_preferences.fields.country_help]]
3. Choose the [[label:opportunities::resource.commercial_preferences.fields.disposition]]: `preferred` or `excluded`.
4. Switch [[label:opportunities::resource.commercial_preferences.fields.is_active]] on if the rule should apply straight away. A new rule is archived by default.

The same declaration cannot be entered twice, not even when the existing one is archived: the form points you to the existing rule, which you can edit instead.

### [[action:filament-actions::edit.single.label]] {#action-commercial-preference-edit}

Change the scope, source, country, disposition or active switch of a rule, then save. This is also how you archive a rule or switch it on again. The change applies the next time an opportunity is evaluated.

## Works awards {#works-awards}

[[nav:navigation.groups.growth_acquisition > opportunities::resource.works_award.navigation]] lists contracts for works and design that were awarded, as published on TED. They are not tenders to bid on and are never scored. They show who just won a project that will need lighting, so that the winner can be approached.

The list is read-only and shows the newest first: [[label:opportunities::resource.works_award.fields.publication_number]] (copyable, and a link to the notice on TED), [[label:opportunities::resource.works_award.fields.title]], [[label:opportunities::resource.works_award.fields.buyer]], [[label:opportunities::resource.works_award.fields.country]], [[label:opportunities::resource.works_award.fields.winner]] ([[label:opportunities::resource.works_award.no_winner]] when TED does not name one), [[label:opportunities::resource.works_award.fields.value]] and [[label:opportunities::resource.works_award.fields.published_at]]. The [[label:opportunities::resource.works_award.fields.cpv_codes]] column can be switched on.

Filters:

- [[label:opportunities::resource.works_award.fields.country]]: only the countries that occur in the list.
- [[label:opportunities::resource.works_award.filters.month]].
- [[label:opportunities::resource.works_award.fields.winner]]: [[label:opportunities::resource.works_award.filters.winner_published]] or [[label:opportunities::resource.works_award.filters.winner_missing]].
- [[label:opportunities::resource.works_award.filters.imported]]: [[label:opportunities::resource.works_award.filters.imported_yes]] or [[label:opportunities::resource.works_award.filters.imported_no]]. This tells you whether the award is already a lead in the Prospects module.

Open an award to see the [[label:opportunities::resource.works_award.sections.award]] section with, besides the above, the [[label:opportunities::resource.works_award.fields.winner_identifier]], the [[label:opportunities::resource.works_award.fields.description]] and [[label:opportunities::resource.works_award.fields.observed_at]], the moment the system read the notice.

## Belgian market {#belgian-market}

[[nav:navigation.groups.growth_acquisition > opportunities::belgian_market.navigation_label]] is a read-only overview for management: [[label:opportunities::belgian_market.subtitle]]. It is built from what the system already holds, not from a live call to BOSA or TED. A line at the top shows when BOSA and TED were last loaded.

The page says it plainly: [[label:opportunities::belgian_market.honesty]]

It has four key figures and four blocks, all for the current year:

- **[[label:opportunities::belgian_market.kpi.wins?year=this year]]**, with how many of those are only on BOSA, and the block **[[label:opportunities::belgian_market.wins.heading?year=this year]]**: the awards in which Claesen is a winner, with buyer, contract and whether the award is also on TED. Click a contract to open its opportunity.
- **[[label:opportunities::belgian_market.kpi.not_on_ted]]**: how many Belgian publications BOSA does not link to TED, and the block **[[label:opportunities::belgian_market.visibility.heading]]**, split into tenders and awards. [[label:opportunities::belgian_market.visibility.caveat]]
- **[[label:opportunities::belgian_market.kpi.open]]** and **[[label:opportunities::belgian_market.kpi.core]]**, and the block **[[label:opportunities::belgian_market.open.heading]]**: the first ten open Belgian tenders, ordered by fit and then by closing date, with the required accreditation and a warning for a short preparation time.
- The block **[[label:opportunities::belgian_market.competitors.heading]]**: the companies that won the most BOSA awards with a lighting CPV code this year.

## The weekly digest {#weekly-digest}

The weekly digest is an email titled "Weekly qualified pipeline". It lists the opportunities worth a look, best first. An opportunity is in it when:

- its latest evaluation has the tier `scored`,
- its latest notice is still open (not cancelled or complete, and the deadline has not passed), and
- nobody recorded a `won` or `lost` outcome or a `no_bid` decision for it.

Each item shows the title, description, buyer, country, deadline, value when known, fit score, evidence coverage, AI extraction status and the risks or pending data. The mail states that the evaluations are AI-generated. When nothing qualifies, it says so.

Only recipients who are active and confirmed receive it. There is no screen in the panel to manage the recipients or to send the digest; a technical administrator does that. The digest is not scheduled and has not been sent so far: no recipients are set up yet, so it would reach nobody. Ask a technical administrator if you want to receive it.
