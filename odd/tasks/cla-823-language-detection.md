# CLA-823 — One input per text, the AI detects the language and fills the other three

Linear: CLA-823. Branch `feat/cla-823-language-detection` (worktree `.worktrees/cla-823` = `.worktrees/cla-798`), based on `feat/cla-798-website-cms` (PRs #171–#175, unmerged).
Read `## Specs` and `## Tasks` until `## Log`. One commit per task; a task whose Risk names item 3 gets its own commit.

## Specs

- **S1 — Problem.** "nada de esto https://stage-claesen-v2.neluvora.com/ esta registrado en el backoffice ademas campos como estos no hacen mucho sentido [screenshot: four inputs NL / EN / FR / DE] cuando la traduccion es automatica"
- **S2 — Settings decision.** User choice: "Solo NL + traducción IA (Recomendado)" — "Como el resto del CMS: se edita NL, la IA traduce FR/EN/DE y pasan por Translation review. Ticket nuevo, toca Site settings y la API /settings."
- **S3 — Translation rule (supersedes "edit NL").** "bertesl comparte el funcionamiento pero no la misma data de la web ya que es totalmente diferente, en cuanto la traduccion la ai detecta en que idioma se esta entrando la data y si es una de lso 4 idiomas de nuestro siste ma hace la traduccion de los 3 restante y coloca cada traduccion donde va."
- **S4 — Plan approval.** User choice: "Sí, arrancá (Recomendado)" on: Site settings `hours` and `address_country` become ONE input (no NL/EN/FR/DE boxes); on save the AI detects the language, places the text in its locale and translates the other three; translations go through Translation review like the CMS; `/settings` serves a locale only when approved (otherwise the site keeps its own fallback — tolerant on Claesen, omitted on Bertels); tests first, independent verification; same behaviour on Claesen and Electro Bertels, data per site.
- **S5 — CMS editors.** User choice: "Sí, en el mismo ticket (Recomendado)" — "Mismo comportamiento en todo el backoffice; toca los editores de CLA-798 y su guardado." (the CLA-798 content editors stop labelling fields "NL": neutral input, detection and relocation.)

## Tasks

| ID | Specs | Route | Task | Commit |
|---|---|---|---|---|
| T1 | S2 S3 S4 | worker | Site settings: translatable keys as one input; SiteSetting AI translation with detection/relocation and review; `/settings` serves approved locales only; Claesen + Bertels. Risk item 3 | |
| T2 | S3 S5 | worker | CMS editors (CLA-798): neutral input, the typed text is relocated to its detected locale; review flow unchanged. Risk item 3 | |

## Log

- **L1** (2026-12-13, user): S1, then S2, S3, S4, S5 as quoted above. Investigation: stage serves website main (95bfcd8) without the CLA-798 loader; PRs #171–#175 and #15 unmerged; the four-locale inputs come from BuildsSiteSettingsSection::localeInput for `hours` and `address_country`, plain per-locale values without AI. The CLA-798 CMS was imported into the local dev DB (496 rows) and is served from the worktree at http://localhost:5173.
- **L2** (2026-12-14): T1 implemented (RED 18 → GREEN 299). Independent verify found 3 blockers: (1) strict Bertels fell back to nl when the requested locale was absent/empty/failed; (2) a stated unapproved slot was served when it was the computed source; (3) the engine's RELOCATION_MIN_WORDS = 4 never relocated 1–3 word texts ("Belgique", "By appointment").
- **L3** (2026-12-14, user decision on blocker 3): "1. Hook opcional en el motor (Recomendado)" — `aiRelocationMinWords()` on the model; only SiteSetting lowers it to 1. Touches Modules/Intelligence (risk item 3), engine test + independent verification. Blockers 1–2 fixed test-first with the verifier's regression tests.
