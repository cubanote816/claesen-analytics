# Design system — Claesen back-office (Filament V5)

Synced 2026-11-30 (read-only). Only values found in the sources are listed.

**Sources read:** `DESIGN.md` (documented summary), `resources/css/filament/admin/theme.css` (panel theme, wins on conflicts), `resources/css/app.css`, `tailwind.config.js`, `public/css/filament/filament/app.css` (compiled Filament), `check_theme.css` (compiled Tailwind sample).

**Fonts:** production uses **Outfit** (`--font-sans` in `resources/css/app.css` and `theme.css`; `->font('Outfit')` per `DESIGN.md`). Outfit is **not embedded** in the artboards (no remote fonts allowed); artboards use the system stack `ui-sans-serif, system-ui, "Segoe UI", Roboto, Helvetica, Arial, sans-serif`. Metrics differ slightly from Outfit.

**Token counts:** colors 60 (brand scales 44, orange 1, industrial 1, gray 11, dark surfaces 3) · typography 1 family + 7 sizes · spacing 1 base unit · radius 5 · shadows/rings 4 · components 8 rules.

## Colors

| Token | Value | Usage | Source |
|---|---|---|---|
| primary-50 … 950 | #e0f7ff #b3ecff #80dfff #4dd2ff #26c7ff **#00aeef** #009bd6 #0084b8 #006e99 #004866 #002a3d | Claesen Cyan: all primary actions, links, focus, active nav | `resources/css/filament/admin/theme.css`, `tailwind.config.js` |
| success-50 … 950 | #f4facc #e9f599 #deef66 #d3ea33 #c8e500 **#a5d610** #8db70e #75980c #5d790a #455a08 #2d3b05 | Claesen Lime: positive/approved | `tailwind.config.js` (500 also `theme.css`) |
| danger-50 … 950 | #fce0ef #f9b3df #f680cd #f34dbb #f026a9 **#e6007e** #b80065 #8a004c #5c0032 #2e0019 #14000b | Claesen Magenta: risk, errors | `tailwind.config.js` (500 also `theme.css`) |
| warning-50 … 950 | #fff9e6 #fff0b3 #ffe780 #ffde4d #fcd34d **#fcd34d** #cca300 #997a00 #665200 #332900 #1a1400 | Claesen Amber: pending / non-blocking | `tailwind.config.js` (500 also `theme.css`) |
| claesen-orange | #f97316 | Signature accent, premium stat card only | `resources/css/app.css` (`--color-claesen-orange`) |
| industrial | #0b0b0f | Dark-mode near-black | `theme.css`, `tailwind.config.js` |
| gray-50 … 950 | #f8f9fa #f1f3f5 #e9ecef #dee2e6 #adb5bd #6c757d #495057 #343a40 #212529 #14141b #0b0b0f (50,100,200,300,400,500,600,700,800,900,950) | Page bg, borders, text. Panel theme gray; `tailwind.config.js` maps gray to slate and `DESIGN.md` documents slate (conflict: theme.css used here as it styles the panel) | `theme.css` |
| surface / surface-lighter / border | #14141b / #1c1c28 / #252533 | Dark-mode sidebar, sections, borders | `theme.css` |
| topbar | #ffffff, border-bottom rgba(15,23,42,.08) | Light topbar | `theme.css` |

Note: `check_theme.css` resolves `--color-primary-500` to indigo (Tailwind default). It is a compile artifact, not a brand value; ignored.

Contrast guidance (from `DESIGN.md`): primary-500 and orange fail AA as a background for light text. Artboards use primary-800 `#006e99` for text/solid buttons with white, and dark text on orange.

## Typography

| Token | Value | Source |
|---|---|---|
| font-sans | `"Outfit", ui-sans-serif, system-ui, sans-serif` | `resources/css/app.css`, `theme.css`, `tailwind.config.js` |
| text-xs / sm / base / lg / xl / 2xl / 3xl | 0.75 / 0.875 / 1 / 1.125 / 1.25 / 1.5 / 1.875 rem | `public/css/filament/filament/app.css` |
| headline-lg / md / body-md / label-sm | 1.875rem/2.25rem 600 · 1.5rem/2rem 600 · 1rem/1.5rem 400 · 0.875rem/1.25rem 500 | `DESIGN.md` |
| tracking-signature | letter-spacing -0.02em, line-height 1.25 | `theme.css` |

## Spacing / radius / shadows

| Token | Value | Source |
|---|---|---|
| spacing | base `--spacing: .25rem` (Tailwind default scale) | `public/css/filament/filament/app.css` |
| radius xs / sm / md / lg / xl | .125 / .25 / .375 / .5 / .75 rem | `check_theme.css` |
| page-header padding | block-start 1rem, block-end .5rem | `theme.css` |
| shadow-signature | `0 0 0 1px rgba(0,0,0,.05), 0 10px 40px -10px rgba(0,0,0,.07)` | `resources/css/app.css`, `theme.css` |
| shadow-signature-dark | `0 0 0 1px rgba(255,255,255,.08), 0 20px 50px -12px rgba(0,0,0,.6)` | `theme.css` |
| inner-glow-orange | `inset 0 0 20px rgba(249,115,22,.05)` | `app.css`, `theme.css` |
| ring (cards) | `ring-gray-950/5` (1px, 5% gray-950) | `check_theme.css` |

## Component rules

- **Sidebar** (`.fi-sidebar`): light panel, grouped navigation; dark mode surface `#14141b` with border `#252533` (`theme.css`). Active item uses primary.
- **Topbar** (`.fi-topbar`): white, bottom border rgba(15,23,42,.08).
- **Page header** (`.fi-page-header`): breadcrumb on its own row above heading and actions; non-link breadcrumb segments at 55% opacity (`theme.css`).
- **Section / card** (`.fi-section`): flat, ring + border, hierarchy by border not shadow (`DESIGN.md`, Elevation).
- **Table** (`.fi-ta-ctn`): flat, dense, same card shell.
- **Badge**: tinted by semantic color (primary/success/danger/warning), dark text on light tint.
- **Buttons**: primary = cyan solid with light text; success/danger/warning map 1:1 (`DESIGN.md`).
- **Stat card**: standard card; the signature variant uses claesen-orange as solid background (`DESIGN.md`). Do not mix orange and cyan in one component.
