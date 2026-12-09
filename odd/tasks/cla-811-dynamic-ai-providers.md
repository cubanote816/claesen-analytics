# CLA-811: Dynamic AI provider registration + list/grid toggle

Branch: feat/cla-811-dynamic-ai-providers
Delivery: single-pr
Test runner: bin/wt-test --filter=Intelligence

Forecast: ~500 authored changed lines (T1~70, T2~120, T3~90, T4~200, T5~60, T6~160)

## Specs

S1 — `intelligence_ai_providers` DB table: `id` (UUID), `key` (string, unique slug e.g. "deepseek"), `label` (string), `driver` (string enum: "openai_compat"), `base_url` (string), `api_key_env_var` (string), `models` (JSON array of strings), `is_active` (bool default true), `created_by_user_id` (FK users nullOnDelete), timestamps.

S2 — `AiProvider` Eloquent model: fillable, casts (`models` → array, `is_active` → bool), `active()` scope (`is_active = true`), `toProviderConfig()` → `['label', 'models', 'driver', 'base_url', 'api_key_env_var']`.

S3 — `OpenAiCompatibleDriver` implements `TextGenerationProvider`: POST `{base_url}/v1/chat/completions`; standard OpenAI request (`model`, `messages`, `max_tokens`, `temperature`); parse `choices[0].message.content`; register every call (success and error) with `AiUsageRecorder` using `PROVIDER_OPENAI`; respect `timeoutSeconds`; never log prompt or response body; throw `TextGenerationException` with class name + HTTP status only.

S4 — `TextGenerationManager` + `AiTaskSettingsService` provider merging: unknown provider key → check `AiProvider::active()` before rejecting; `driver()` returns `OpenAiCompatibleDriver` for DB providers; `AiTaskSettingsService::providerOptions()` merges config providers + active DB providers; `models($provider)` returns DB models for DB providers; `assertAllowed()` validates DB providers against their DB model list.

S5 — `AiProvidersPage` UI:
- Page header action "Add provider" (modal with key, label, driver select, base_url, api_key_env_var, models TagsInput).
- "Registered providers" section at the top of the page (above task sections): shows config providers (read-only) and DB providers (editable/deletable).
- List/grid toggle (Livewire property `$providerView`, default `'grid'`) — grid: provider cards (name, models count, driver badge, API key status); list: compact rows.
- DB provider cards/rows have inline Edit and Delete actions (Edit opens same modal; Delete asks confirmation).

S6 — Lang files en + nl: new keys for add/edit/delete provider modal fields, section headings, and notifications.

## Tasks

| ID | Specs | Route | Status | Commit |
|----|-------|-------|--------|--------|
| T1 | S1, S2 | inline | ⬜ Todo | — |
| T2 | S3 | inline | ⬜ Todo | — |
| T3 | S4 | inline | ⬜ Todo | — |
| T4 | S5 | inline | ⬜ Todo | — |
| T5 | S6 | inline | ⬜ Todo | — |
| T6 | tests | inline | ⬜ Todo | — |

## Log

L1: User request (2026-12-09): "AI providers implementemos la funcionalidad para agregar un nuevo provider, ademas de poder mostralos en forma de lista como esta pero tambien de grid". Recommendation accepted: OpenAiCompatibleDriver + DB registration + list/grid toggle.
