# MAG-30 — Magazijn panel: see a photo large (Stock, Missing data, New products)

Backend panel only (claesen-analytics, branch `feat/mag-30-panel-photo-large` from `main`, worktree `.worktrees/mag-30`). Linear MAG-30.

## Specs

- S1 — User, verbatim: "tambien en el panel poder ver la imagen en grande que ahora no se puede" (screenshot: New products view `/bertels/magazijn-nieuwe-producten/638`, section "Photos" with a small thumbnail).
- S2 — Clicking a photo thumbnail opens a modal with the photo large (fits the screen: max ~90vh / full modal width, `object-fit: contain`) and a link "Open in new tab" (translated like the rest of the panel's Magazijn strings: nl "Openen in nieuw tabblad"; add the other panel locales the module already has). Closing returns to the page unchanged. Keyboard (Escape) closes.
- S3 — Where: the list thumbnails of Stock (`StockResource`, `product-photo` column), Missing data (`ProductSuggestionResource`, `product-photo` column) and New products (`CandidateResource`, `candidate-photo` column), and every photo in the New products view ("Photos", `SpatieMediaLibraryImageEntry` at `CandidateResource.php` ~291) — each of several photos opens its own image. Also show the product photo (latest, same large view) on the Stock product view page (`ViewStock`) when the product has one.
- S4 — One shared way to do it (one Blade component or one Filament action/pattern reused in all places), Filament v5 idioms; no new JS dependency. Clicking the thumbnail in a list must not trigger the row's record URL navigation.
- S5 — Tests (Livewire/panel, public rendering): each place renders a trigger for the large view with the photo URL; the modal/large view contains the image URL and the "new tab" link; no trigger without a photo. Existing panel tests (`ProductSuggestionPanelTest`, `CandidatePanelTest`, `MagazijnStockScreenTest`) stay green.
- S6 — Docs: Magazijn user guide en+nl (`Modules/Magazijn/docs/user-guide/{en,nl}.md`): click a photo to see it large.

## Tasks

- T1 — S2–S6. Route: worker. Commit: d8cdfeb2. Evidence: PhotoLargeViewTest RED 7 failed → 10 passed; ProductSuggestionPanel 21, CandidatePanel 20, MagazijnStockScreen 20, BertelsTablePattern 27, MagazijnDocumentationPage 2, ModuleGuideCoverage 52 passed; modal not checked in a browser.

## Log

- L1 — User (2026-12-28), verbatim: "si cierra mag-27. ademas necesico que cuando se este buscando tanto por Naam, referentie of ID como por Barcode se ofresca la opcion de auto completado con la data que tenmos en nuestra bd, dememos hacerlo igual cuando bamos a escribir la arca de los productos podemos usar los que ya tenemos en nuestra bd y ademas ataquemos a 1. La foto del producto no carga en producción. En la ficha de 120-76400 se ve rota («Foto van het product»). Es un bug distinto: lo abro como ticket aparte si querés. tambien en el panel poder ver la imagen en grande que ahora no se puede". This document covers the panel; MAG-28 the photo in the app, MAG-29 the autocomplete.
- L2 — User GO on the 3-ticket plan ("GO, los 3").
