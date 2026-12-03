# Documentation RAG: chunks and evaluation set

This folder holds the foundations for a retrieval-augmented assistant over the in-app user guides (Linear CLA-726, epic CLA-717). There is no vector index or chatbot yet. They come later, and they will be built on the contract below.

What exists today:

- `php artisan docs:export-chunks`: exports every user guide as chunks.
- `docs/rag/eval/{en,nl}.jsonl`: questions with the chunks that answer them.
- `tests/Feature/Documentation/ExportDocumentationChunksTest.php`: keeps the contract, the access rules and the evaluation set honest.

Scope (decision of 2026-11-20): end-user guides only (`Modules/*/docs/user-guide/{en,nl}.md`). Technical and AI docs are out.

## Export

```bash
php artisan docs:export-chunks                     # → storage/app/docs/chunks.jsonl
php artisan docs:export-chunks --output=/tmp/c.jsonl --commit=abc1234
```

- **Output.** One JSON object per line, sorted by `id`. The export is not committed: it is generated from the guides.
- **Deterministic.** The same guides, translations, access rules and commit always give the same bytes, against a database that has the panel sites and the roles. The test runs it twice and compares the hashes.
- **Locales.** Every locale file a guide has is exported (today `en` and `nl`).
- **Fails loudly** in these cases:
  - a guide has an unresolved placeholder, or has no documentation page on any panel;
  - a role or a panel's site is missing;
  - the access rule cannot express what a page decides (see below).

## Chunk contract

There is one chunk per anchored section of a guide: every `##` and `###` heading with an `{#anchor}`. The text runs until the next such heading.

| Field | Example | Meaning |
|---|---|---|
| `id` | `Safety:en:action-inspection-regenerate_pdf` | `module:locale:anchor`. Stable while the anchor stays. |
| `module` | `Safety` | Guide module: the folder under `Modules/`, or `BertelsUsers`. |
| `locale` | `en` | Language of the text. |
| `title` | `Safety` | Guide title in that language. |
| `heading_path` | `["Safety", "Inspections", "Regenerate PDF"]` | Guide title, then the `##` section, then the `###` heading if there is one. |
| `text` | `Makes the PDF report again, …` | The section as plain text. Placeholders are resolved, so button names are the real labels in that language. Lists become `- item` lines, table rows become `cell | cell` lines, code blocks keep their lines, and paragraphs are separated by a blank line. A section that has only a heading uses the heading as its text. |
| `url` | `/documentation/safety#action-inspection-regenerate_pdf` | Relative link to the section. The admin panel is preferred when the guide is on several panels. |
| `urls` | `{"admin": "/documentation/safety#…"}` | The link on every panel that shows the guide. The Website guide is on `admin` and `bertels`. |
| `audience` | `end-user` | Always `end-user` in v1. |
| `access` | `{"admin": {"allow": ["super_admin", "admin"], "deny": ["client"]}}` | Per panel, who can open the guide. See below. |
| `source_path` | `Modules/Safety/docs/user-guide/en.md` | Markdown source. |
| `content_hash` | `sha256(text)` | Changes when the text changes, for incremental re-indexing. |
| `commit` | `abc1234` | Git commit of the export: `--commit`, else `git describe --always --dirty` (ends in `-dirty` when the tree has changes), else `unknown`, for example inside a container that cannot see the repository. |

### Access

`access` is computed, not declared. It always follows the code that guards the page.

- **The rule.** A user can open the guide on a panel when they hold **at least one `allow` role and no `deny` role**. Users can hold several roles, and some roles take access away: `client` everywhere, and `technician` on the guides whose screens exclude technicians. So "has one of the roles" is not enough; a retriever must apply both lists.
- **How it is computed.** A role is tried as an unsaved, active user of the panel's organization: Claesen for `admin`, the site's organization for `bertels`. The user goes through three gates:
  - `User::hasPanelAccess()`, enforced by `EnsurePanelAccess` on the admin panel;
  - the panel's `canAccessPanel()`;
  - the documentation page's `canAccess()`.

  `allow` lists the roles that open the guide alone. `deny` lists the roles that close it when added to an allowed role.
- **Checked.** The rule is then checked against every combination of the roles in `GuideChunks::ROLES` (256 per panel). The export fails if any combination disagrees with the pages. The tests also compare it with real requests by users holding two roles.
- **No writes.** Nothing is written to the database, and the export leaves no user signed in.
- **Limits:**
  - **Per guide, not per section.** A guide that covers several screens follows its main screen. For example, the Intelligence guide is open to admins, while its BI settings and AI usage sections describe screens only super admins can open.
  - **Conservative on `bertels`.** `hasPanelAccess()` is also applied there, although that panel does not enforce it. A Bertels user without one of the panel roles may open a guide the rule does not list. Bertels users are created as viewer or admin.
  - **Organization still matters.** The rule assumes the user belongs to the panel's organization. A retriever must also check that, as the panels do.
- **Today's results:**
  - `client` is denied everywhere, and project managers reach no guide on the admin panel.
  - Technicians reach only the FieldOps guide.
  - Core and Bertels users are super admin only.

## Evaluation set

`docs/rag/eval/<locale>.jsonl` holds one case per line:

```json
{"question": "How do I close a work order the technician has finished?", "expected": ["FieldOps:en:action-fo-maintenance-work-order-validateAndClose"], "source": "draft"}
```

- **`expected`:** the chunk ids that answer the question. A retriever is good when it ranks one of them at the top. The test fails when an id is no longer exported, for example after an anchor was renamed.
- **`source`:** `draft` means the question was written from the guides (2026-12-02, 39 per locale). Questions that real users asked get `real`, plus who or where they came from, for example `"real: support mail 2026-12"`. Add real questions as they come in; they are worth more than drafts.
- **Languages:** the `en` and `nl` sets ask the same questions. Keep them aligned when you add one.

## Next steps (not decided yet)

The index and the assistant are decided after these foundations. The recommendation on record is Meilisearch hybrid search (keyword plus vectors), with permission filtering before retrieval.
