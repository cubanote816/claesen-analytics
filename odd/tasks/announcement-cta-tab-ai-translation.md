# Announcements: CTA opens in a new tab, and AI translation with an optional review step

Follow-up to CLA-790 (announcements as bar or modal, deployed 2026-12-06). Two chained PRs from `main` (bb28241): PR 1 `feat/announcement-cta-new-tab`, PR 2 `feat/announcement-ai-translation` on top of it. Each merge deploys.

## Specs

- **S1** — Bar and modal announcements both offer a button (CTA). User: "agrega la opcion al crear los botones tanto para el modal como para bar que se abra en otra pagina". On `main` the CTA section (`cta_label`, `cta_url`) is already shown for both types and served by the API for both; what is missing is the new-tab option.
- **S2** — A per-announcement flag `cta_new_tab` (default off), editable in the CTA section for bar and modal. The API serves `cta_new_tab` only when the announcement has a CTA; OpenAPI documents it. A bar keeps its CTA and flag (only its title is dropped).
- **S3** — Announcements are AI-translated to the other site locales (nl, en, fr, de) when saved. User: "al crear un anuncio no se traduce por la ai al resto de los idioma automaticamente?" Translated attributes: `message`, `cta_label`, and `title` only for modals. The source locale is the locale the author wrote in.
- **S4** — Per-announcement setting `translation_mode`: `auto` (default) or `review`, chosen in the same form. User: "por defecto publicacion automatica pero que desde la misma pagina sea configurable para que el que crea el anuncia diga se se publica o se revisa".
- **S5** — In `review` mode, until a locale's AI translation is approved (TranslationState `reviewed` or `published`), the API serves that locale with the **original-language** text. User's choice: "Lo ve en el idioma original". In `auto` mode the machine translation is served as soon as it is written.
- **S6** — An AI write must behave like a human save for the site: the message HTML is re-sanitized (`AnnouncementHtml`), the feed cache is forgotten and the site is marked pending (`markContentChanged`). The engine change is an optional, additive post-write hook; other models (Project, LegalDocument, FieldOps) are unchanged.
- **S7** — The translation prompt context tells the model that `message` is HTML whose tags must be kept.
- **S8** — The v2 site (`cubanote816/website-claesen-v2`, other repo) renders the bar CTA and honours `cta_new_tab` with `target="_blank" rel="noopener noreferrer"`: handed off as a prompt, not done here.

## Tasks

| ID | Specs | Route | Commit |
|---|---|---|---|
| T1 | S1, S2 | PR 1: migration, model, form toggle, API, OpenAPI, guide, tests | this commit |
| T2 | S3, S4, S6, S7 | PR 2: `HasAiTranslations` on Announcement, `translation_mode`, post-write hook, prompt context | this commit |
| T3 | S5 | PR 2: API locale gate for review mode | this commit |
| T4 | S1–S7 | independent verify (Risk: item 3, shared translation engine) | — |
| T5 | S8 | prompt for the v2 site session | — |

## Log

- **L1** (user, 2026-12-06): "una pregunta al crear un anuncio no se traduce por la ai al resto de los idioma automaticamente?"
- **L2** (user, 2026-12-06): "por defecto publicacion automatica pero que desde la misma pagina sea configurable para que el que crea el anuncia diga se se publica o se revisa ademas agraga la ocion al creal los botones tanto para el modal como para bar que se abra en ptra pagina"
- **L3** (user decisions, 2026-12-06): review mode → "Lo ve en el idioma original"; plan → "GO, los dos PRs".
- **L4** Exploration: the AI engine (`HasAiTranslations` → `TranslateModelAttributesJob` → `LockedTranslationWriter`) writes straight into the JSON column with a raw UPDATE and records state `machine`; there is no pending slot and no per-record review gate. The write bypasses model events (no sanitizer, no feed-cache forget, no site pending, no activity log). The engine is HTML-unaware. On Website only `Project` and `LegalDocument` use it. No stored "open in new tab" flag exists anywhere; Filament calls it `shouldOpenInNewTab`.
- **L5** T1: RED 8/8 new tests fail without the implementation (41 existing pass); GREEN 122/122 across announcement, API, Filament, CTA rule, guide coverage and access-contract suites. Modules/Website and the docs suites: one failure (`MediaSlotsApiTest` usage rights) passes alone (116 s, timing), unrelated to announcements. Pint: the lang files carry the same fixers on `main`. A quarantined worker left a `sail test` running for 46 min that raced the shared test database; killed before these runs.
- **L6** Design for T2/T3 (parent, from the engine read: `HasAiTranslations` dispatches on `created` and on `updated` when an AI attribute is dirty, with source locale = `app()->getLocale()`; derived locales go `stale` (machine) or `needs_review` (approved) when the source text changes; the job writes through `LockedTranslationWriter` without model events):
  - `Announcement` uses `HasAiTranslations`; `getAiTranslatableAttributes()` = `message`, `cta_label`, plus `title` only when `type = modal`. `getAiTranslationContext()` says `message` is HTML: translate the text, keep every tag and attribute unchanged.
  - `translation_mode` column (string, default `auto`; values `auto` | `review`), editable in the form for both types (en/nl/fr/de labels, guide sentence).
  - Post-write hook: after a successful write, `TranslateModelAttributesJob` calls `afterAiTranslationsWritten(array $locales)` on the fresh model **only if the model defines it** (additive; Project/LegalDocument/FieldOps untouched, pinned by a test). `Announcement` implements it: re-sanitize the written `message` locales with `AnnouncementHtml` and persist with `saveQuietly()` (no events, so no re-dispatch loop), forget the feed cache, and `markContentChanged($site_id)`.
  - Review gate (S5), in the API resource: in `review` mode, for each translated attribute and the requested locale, serve the locale's own value only if it is the source locale, or it has no `TranslationState` row (typed by a person), or its state is `reviewed`/`published`; otherwise serve the value of the source locale (`TranslationState.source_locale`, falling back to the app fallback locale). `auto` mode is unchanged.
- **L7** T2/T3 (worker + parent): RED 12 failed / 15 passed before the implementation (model, hook, API gate and form tests); the hook-less model preserve test passes before and after. GREEN, parent rerun: 203 passed (723 assertions). Deviations from L6, accepted: the hook receives `attribute => written locales` from the writer result; `getAiTranslationContext()` returns a string (GeminiService expects `?string`); the hook forgets the feed cache itself (`saveQuietly` fires no events); the review gate reads `TranslationState` at serialization time, so an approval takes effect without flushing the feed cache. `Modules/Intelligence` suite: 11 failures in `AiAlertErrorCodesTest`/`AiAlertsTest`/`AiUsageCostsPageTest` (Dutch lang strings); they also fail on the T1 tree without this change (11 failed, 29 passed), so they are pre-existing and local.
