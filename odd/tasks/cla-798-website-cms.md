# CLA-798 — Website CMS: every web-v5 copy editable from the backoffice

Linear: CLA-798. Backend branch `feat/cla-798-website-cms` (from `origin/main`); website repo `/home/totti/claesen-website-v2`, branch off `feat/web-v5`.
Read `## Specs` and `## Tasks` until `## Log`. One commit per task (≈400 authored lines max); a task whose Risk names item 3 or 5 gets its own commit.

## Specs

- **S1 — Request.** "toda los copys que estan en la web feat/web-v5 deben de poder ser creados y editados desde el backoffice"
- **S2 — Edit model.** User choice: "Secciones tipadas por página (Recomendado)" — "Página › sección › campos (texto, párrafo, listas/repeaters para FAQ, razones…). Mejor UX para editores."
- **S3 — Translation.** User choice: "Sí, como Announcements (Recomendado)" — "Se edita en NL, IA traduce FR/EN/DE y queda en revisión antes de publicar."
- **S4 — Scope.** User choice: "Tickets Linear + ambos repos" — "Creo tickets A y B (B en slices) y autorizás tocar /home/totti/claesen-website-v2 para consumir la API."
- **S5 — Privacy.** User choice: "Como secciones del CMS (Recomendado)" — "Repeater de secciones {título, párrafos, ítems} en el mismo editor; LegalDocument queda solo para versión/fecha vigente."
- **S6 — Import state.** User choice: "Pendientes de revisión (Recomendado)" — "NL queda como fuente; FR/EN/DE aparecen en Translation review. Mientras no se aprueben, la web usa su copia local (mismo texto)."
- **S7 — Website rebuild.** User choice: "Sí, pero al final" — "Lo armo con lo que hay; host y secrets reales los completás vos (hoy el host público no resuelve)."
- **S8 — Approved design.** User approved: "Aprobado, arrancá slice 1" on the plan "tabla por campo + ContentSchema, 8–9 slices, dos repos". The approved plan text, verbatim:
  - "Guardar **una fila por campo** (`website_content_entries`: `page`, `section`, `key`, `item_index`), y el editor igual muestra **secciones tipadas** por página con repeaters (FAQ, razones, pasos, timeline). Así Translation review, badges y «Publish now» funcionan sin tocarlos."
  - "**Un solo registro PHP** (`ContentSchema`: página › sección › campo, tipo, largo máximo) alimenta el formulario Filament, la validación, la API y el importador; un test falla si el registro y los datos se desalinean."
  - "**Texto plano** (regla de `module-contracts.md`; la web no usa `set:html`)."
  - "Fuera: Normenwijzer (datos técnicos con su propio gate), proyectos (ya vienen de la API), imágenes (las cubre `MediaSlot`; acá solo los `alt`)."

### Design notes (from exploration, 2026-12-07; not user requirements)

- The AI translation engine (`Modules/Intelligence/Traits/HasAiTranslations.php`, `TranslateModelAttributesJob`, `TranslationState`, `TranslationReviewPage`) only translates flat Spatie JSON columns `{locale: string}`. Do not change that shared engine: one translatable leaf = one row.
- Closest model to copy: `Modules/Website/Models/Announcement.php` (`HasTranslations` + `HasAiTranslations` + `LogsActivity`, `translation_mode` auto|review, `afterAiTranslationsWritten`, `approveHumanEditedLocale`). Simplest AI pattern: `LegalDocument::getAiTranslatableAttributes()` / `getAiTranslationContext()`.
- Multi-site: `BelongsToSite` + `site_id`; controllers and panel pages filter explicitly by site (`Site::claesenId()`, `Site::forPanel()`).
- Publication hooks (task T4): `LogsActivity`, `WebsiteNavigationBadges::CHANGE_SUBJECT_TYPES`, `PublicationState::markContentChanged`, `ShowsSitePublicationState`, `PublishSiteNowAction`.
- Public API pattern: `Modules/Website/Routes/api.php`, `LegalDocumentController`, `PublicLocalePolicy` (tolerant for Claesen), `AnnouncementResource` review gate; every new route documented in `docs/api/website-v1-openapi.yaml` (`OpenApiContractTest`).
- Website copy shape: `Localized<T> = { nl: T } & Partial<{fr,en,de}>` in `src/lib/i18n/localized.ts`; copy in `src/data/**`, `src/lib/i18n/ui.ts`, `src/pages/404.astro`. Website rebuild: backend sends `repository_dispatch` `backend_update`; the website only has `deploy-v4.yml` listening `update_portfolio` (broken path).

## Tasks

| ID | Specs | Route | Repo | Task | Commit |
|---|---|---|---|---|---|
| T1 | S1 S2 S3 S8 | worker | backend | Migration `website_content_entries`, model `ContentEntry` (site-scoped, translatable `value`, AI translation, `translation_mode`, `LogsActivity`), factory, `ContentSchema` registry (kinds text/paragraph/url/number/enum, max length, translatable flag, repeaters) with the **home** page sections | `19cbd005` |
| T2 | S1 S3 S8 | — | backend | `GET /v1/website/content` (nested map per page for the request locale, review gate per entry), OpenAPI, contract + API tests. Risk item 3 | `370f0064` |
| T3 | S1 S2 | — | backend | Filament editor in the Website cluster: one page per web page, sections with repeaters, driven by `ContentSchema` | `d9a1e134` |
| T4 | S1 S3 | — | backend | Publication: badge, `PublishSiteNowAction`, `CHANGE_SUBJECT_TYPES`, Claesen pages in `PagePublication` | `e6c9989a` |
| T5 | S1 S6 | — | backend | Importer of the current web-v5 copy: NL source, FR/EN/DE pending review, idempotent (never overwrites human edits) | `27d72284` (backend), website `0ba15b5` (exporter, branch feat/cla-798-content-export) |
| T6 | S1 S4 | — | website | `src/lib/content` loader: snapshot at build, per-key fallback to `data/*.ts`, validation script; home sections. Risk item 5 | |
| T7 | S1 S4 S5 | — | both | Remaining pages: over-ons, kennis, 4 sectors, contact, privacy (schema + import + loader) | |
| T8 | S1 S4 | — | both | Chrome: `ui.ts` (nav, footer, forms, a11y, SEO meta) and 404 | |
| T9 | S7 | — | website | Workflow receiving `backend_update` that builds and deploys web-v5; host/secrets left as placeholders for the owner. Risk item 5 | |

## Log

- **L1** (2026-12-07, user): "[Image#1] [Image#2] [Image#3] Content & Website tiene subniveles que visualmente no se ven claros que sean coherentes con el resto del menu. ademas toda los copys que estan en la web feat/web-v5 deben de poder ser creados y editados desde el backoffice" — the sidebar half is CLA-797 (Done, branch `feat/cla-797-sidebar-website-tree`).
- **L2** (2026-12-07): decisions S2, S3, S4 recorded from the first questionnaire; tickets CLA-797 and CLA-798 created.
- **L3** (2026-12-07): decisions S5, S6, S7 and plan approval S8 from the second questionnaire. CLA-798 moved to In Progress.
- **L4** (2026-12-07): T1 committed as `19cbd005` after the user's GO. One commit, not two: `ContentSchema` and `ContentEntry` depend on each other, so neither half builds alone. Slice boundary: ~1150 authored lines (≈312 are label data in 4 locales), over the ~400 target; the PR for T1 stands alone. Worker wrote code before tests; RED was substituted by a mutation run (5 failed). GREEN: WebsiteContent 16 passed / 331 assertions; shared suites 44 passed / 647. Max lengths (160/600/1200) are estimates to confirm in T5.
- **L5** (2026-12-08): T2 committed as `370f0064` after the user's GO. Real RED (12 failed, 404). First verifier (static) found the review gate only covered the requested locale, so the fallback could serve an unapproved draft; fixed with RED first (all non-source unapproved locales stripped before PublicLocalePolicy). Re-verify: S1/S3/S8 met, 19 passed + 303-check probe; suite 92 passed. Controller moved to Modules/Website/Http/Controllers (module convention). Snapshot regen needs `-e UPDATE_BASELINE_SNAPSHOTS=1` inside `docker exec` (bin/wt-test does not forward env).
- **L6** (2026-12-08): T3 committed as `d9a1e134` after the user's GO. Real RED (10 failed, component not found). Parent fix: editor closed in the Bertels panel (D-F: Bertels copy lives in Git), RED 200≠403 first. GREEN 190 passed / 1569 assertions. Known limits: reordering repeater items retranslates the moved rows (they go back to review); a first save on an empty page needs every required field (T5 importer fills them). Not checked in a browser.
- **L7** (2026-12-08): T4 committed as `e6c9989a` after the user's GO. Worker RED 7 failed; parent added afterAiTranslationsWritten (RED first) so quietly written AI translations mark the site pending. Worker found a T1 bug: an NL edit under another panel locale left no activity row (fixed with raw-value logging). GREEN 160 passed / 1024 assertions. web-v5 does not consume publication-manifest, so no Claesen PagePublication rows. Widget lists content changes without page/field detail (shared widget left untouched).
- **L8** (2026-12-08): T5 committed: backend `27d72284`, website exporter `0ba15b5` (user granted subagent write access to the website repo for this session). Export: nl 171 values, fr/en/de 132 each; all lengths far under the registry caps. Importer RED 9 failed, GREEN 93 passed / 715. FR/EN/DE stored as TranslationState machine (pending review), AI jobs suppressed during import only. Gap for T6: `noSubcontractors` (method) and `contactFacts` labels are visible copy without registry fields. `npm run build` fails on /privacy (backend host does not resolve, S7).
- **L9** (2026-12-08): T6 split. T6a committed as `404842df`: registry fields method.no_sub_figure/no_sub_label/no_sub_text/no_sub_cta and contact.phone_label/email_label/address_label/hours_label (optional until the export is regenerated). RED 1 failed; GREEN WebsiteContent 62 passed / 637. T6b (website exporter + loader + home) next, risk item 5.
- **L10** (2026-12-09): T6c+T6d committed as `c462d6d4`. Website re-verify found two S6 defects in the T2 contract: (1) pending/missing translations fell back to NL (tolerant policy), so FR pages would show Dutch over their local FR; (2) repeaters were compacted, shifting approved items onto the wrong local items. Fix: serve only the requested locale; keep repeater positions with `{}` holes, cut trailing empties. RED seen for both. Independent verify: no defect (2,227 contract + 38 consumer checks); suite 127 passed, final 32 passed. Incidents: WSL/Docker Desktop restarts and MySQL OOM (exit 137, WSL memory=6GB) killed runs; another session left this checkout on `fix/cla-805-missing-modules`, a branch with rebased copies of CLA-798 T1–T6a (not in main; must not be pushed). T6b (website loader) still pending: add the `{}`-hole loader test, rerun build parity in the original checkout, re-verify.
- **L11** (2026-12-09): T6b committed in the website repo as `d9ef7ca` (branch feat/cla-798-content-export, not pushed): build-time `/content` loader for the home, per-key/per-position merge over src/data/home, never fails the build. Loader test 51/51, build parity 28/28 (original checkout, base 2516197). Independent verify (static + 324 own contract cases): S1/S4/S6 met. T6 closed. T7 split: T7a over-ons + kennis, T7b the four sector pages, T7c privacy (S5), each backend registry/editor/import + website export/loader.
- **L12** (2026-12-09): T7a backend committed as `f67d05c1`: pages over-ons and kennis in ContentSchema + editors; positional repeaters (home sectors.cards, home method.steps, kennis groups.groups) not reorderable/deletable in the editor (UI-level guard). RED 8 failed (pages) and 2 failed (positional); GREEN 180 passed / 1728. Next: website exporter/import/loader for over-ons and kennis.
