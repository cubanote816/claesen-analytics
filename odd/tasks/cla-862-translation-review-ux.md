# CLA-862 — Translation review usable for the website CMS

Linear: CLA-862 (related CLA-798, CLA-823, CLA-854). Branch `feat/cla-862-translation-review-ux` (worktree `.worktrees/cla-798`), from `origin/main`. Then CLA-853 follows (user: "has las dos en orden").
Read `## Specs` and `## Tasks` until `## Log`. Translation review is shared by every AI-translated model (ContentEntry, SiteSetting, Announcement, Project, LegalDocument, FieldOps catalogs): risk item 3, independent verification before commit.

## Specs

- **S1 — Problem.** User: "non se ven los valores de la traduccione en el website, como veo la propuesta de la ai para la traduccion?" (screenshots: Translation review rows read only "ContentEntry #453 · value · fr"; 1441 pending).
- **S2 — Scope accepted.** User: "si adelante" on the proposal: "Mostrar el texto en la tabla, por ejemplo "Home › Hero › Kicker" en lugar de "ContentEntry #453". Ver el NL original y la propuesta de la IA lado a lado, sin abrir cada fila. Filtrar por página e idioma. Aprobar varias a la vez, por ejemplo todas las FR de una página después de revisarlas."
- **S3 — After saving.** User: "ademas cuando se guarde un borador sugerir navegar a /translation-review o hacerlo automatico si es buena practica". Decision (agent, explained to the user): suggest, not automatic — the success notification of a CMS editor save that changed translatable texts offers a "Review translations" action opening Translation review filtered to that page; translations are produced asynchronously and editors save several sections in a row.
- **S4 — Order.** User: "has las dos en orden" — CLA-862 first, then CLA-853.

## Tasks

| ID | Specs | Route | Task | Commit |
|---|---|---|---|---|
| T1 | S1 S2 | worker | Translation review table: readable subject per model (ContentEntry "Page › Section › Field (item n)" from ContentSchema labels; SiteSetting key; other models keep today's label), source text and proposal columns (truncated, full on expand/tooltip), filters by page/section (ContentEntry) and locale; bulk approve with the single Approve's rules. Risk item 3 | this commit |
| T2 | S3 | worker | CMS editor save notification: "Review translations" action to Translation review filtered to the page, only when translatable texts changed; editor guide en/nl | this commit |

## Log

- **L1** (2026-12-18, user): S1–S4 as quoted. Context: `stat_value` is non-translatable by design (numbers), which is why "900 zeikenhuis maan" shows in every locale; publishing works (two backend_update builds 2026-12-18 08:15/08:16 UTC, green).
- **L2** (2026-12-18): first worker interrupted (parent restart) after writing most of T1/T2; a resume worker finished it: ContentSchema::addressLabel subject, source/proposal columns (limit 120 + tooltip), page/section/locale filters, `approve_selected` bulk action reusing canApprove()/applyTransition(), `#[Url(as: 'filters')] tableFilters` so the save notification's "Review translations" link presets the page filter, guide anchor `action-translation-review-page-approve_selected_bulk`. RED observed only for the URL preset and guide anchor (others pre-existing tests). Suite TranslationReview|WebsiteContent|ContentEntry|SiteSetting|Announcement|Documentation|ModuleGuide: 653 passed.
- **L3** (2026-12-19, user): "salta la revision independiente" — explicit exception: three verify attempts failed on the verifier quota (Antigravity) and the user chose to deliver without the independent verification, on the writer's tests (653 passed) only.
