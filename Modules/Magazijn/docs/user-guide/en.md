---
module: Magazijn
title: Warehouse stock
navigation_label: Warehouse
locale: en
summary: How the office of Electro Bertels follows the counted warehouse stock — the list and the history of counts, the archive of earlier years, the products that are not in CAFCA yet, the Excel export, correcting a count, when a product was last counted (here or in CAFCA) and its last movement, locations assigned from the app and the state of the CAFCA sync.
filament: app/Filament/Bertels/Magazijn
---
## Overview {#overview}

The warehouse people count the stock with the app, by scanning barcodes. The section [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] of the Bertels panel is where the office follows those counts: you see what was counted, by whom and when, you download the Excel, you correct a count and you check that the copy of the products from CAFCA is up to date.

The products come from CAFCA (read only) and are copied every hour between 6:00 and 18:00 (the last copy of the day starts at 18:00). Nothing you do here changes CAFCA, except the one action [[action:magazijn.actions.send_to_cafca]] described under “Sending counts to CAFCA” below; it is switched off by default and needs its own permission. The copy never changes a count.

## Who can use it {#access}

Active users of Electro Bertels and every active super admin, whatever their organization. Other Claesen users do not see this section. This is the same rule as the warehouse app. Everyone with access can do everything on these screens, except sending to CAFCA: that needs the permission `magazijn.write_cafca` (admins have it; it can be given to any user or role, but not to warehouse workers by default).

## The stock list {#stock-list}

[[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] lists the active products with their [[label:magazijn.fields.barcode]], [[label:magazijn.fields.reference]], [[label:magazijn.fields.name]], [[label:magazijn.fields.location]], [[label:magazijn.fields.quantity]], [[label:magazijn.fields.counted_by]], [[label:magazijn.fields.last_counted]] and [[label:magazijn.fields.last_movement]]. A product that was never counted shows [[label:magazijn.stock.not_counted]]. Products that CAFCA no longer has active are not listed.

The three tabs above the table split the list: [[label:magazijn.table.all]] (the default), [[label:magazijn.filters.counted]] and [[label:magazijn.filters.pending]]. Search (“[[label:magazijn.table.search]]”) looks in the barcode, the reference, the description and the location. Next to the search you find the filters [[label:magazijn.fields.warehouse]], [[label:magazijn.filters.counted_since]] and [[label:magazijn.filters.app_location]]; they are always in sight and apply at once. A filter that is set is highlighted, and [[label:magazijn.table.clear_filters]] appears while a filter or a search is active.

**Last counted.** [[label:magazijn.fields.last_counted]] shows the most recent of two things: our own last count (app, panel or guest) and the last stock-take in CAFCA itself (someone changed the quantity in CAFCA, or counted there). Next to the date a badge says where it came from — [[label:magazijn.origin.app]] or [[label:magazijn.origin.cafca]] — and hovering shows who: the user's name (“Guest (LOGIN)” for a guest) or the CAFCA login. A product that only exists in our base counts from the app side; a product that was never counted anywhere shows a dash. A stock-take row that Magazijn itself wrote to CAFCA when you sent a count (see below) is **not** a CAFCA count: it is the app count, so nothing shows twice. Only stock-takes of CAFCA count here, not other movements.

**Last movement.** [[label:magazijn.fields.last_movement]] is the date of the latest line in the CAFCA stock history of the article, of any type (goods in, out, stock-take, ...). It is read during the hourly copy; see [[label:magazijn.sync.navigation_label]] below.

**Counted since.** The tabs [[label:magazijn.filters.counted]] and [[label:magazijn.filters.pending]] use the combined last count: a product counted only in CAFCA is counted. The filter [[label:magazijn.filters.counted_since]] (a date) keeps the products whose last count is on or after that day; together with the tabs, [[label:magazijn.filters.counted]] means counted since that day and [[label:magazijn.filters.pending]] means not counted since that day. The app has the same date.

**Sorting.** Every data column sorts in both directions: click the header once for ascending, again for descending and a third time for the default order (by [[label:magazijn.fields.reference]]). The sorted column is white with an arrow and the footer says “Sorted by …”. Empty values (a product without barcode or location, or one that was never counted) always come last, in both directions; a counted 0 is a value and sorts as 0. Locations sort naturally: 2, 3, 5, 10, not 10, 2, 3. On a narrow screen the table scrolls sideways inside its card and the actions column stays pinned to the right edge. The row actions are icons (hover for the name): [[action:magazijn.actions.correct_count]], [[action:magazijn.actions.send_to_cafca]], [[action:magazijn.actions.assign_location]] and [[action:magazijn.actions.remove_location]].

## One product and its history {#product-detail}

Open a product to see all its data, including the other locations, the current count and, under [[label:magazijn.history.heading]], every count ever made: the [[label:magazijn.history.previous]] and the [[label:magazijn.history.new]] quantity, the [[label:magazijn.history.user]] and [[label:magazijn.history.when]]. The history cannot be edited or deleted. Products themselves cannot be created, edited or deleted here either.

### [[action:magazijn.actions.export]] {#action-stock-export}

Downloads the same Excel file as the app. The sheet `Inventaris <year>` has a title, the export date and the number of articles, and then one line per article with Magazijn, Positie, Artikelnummer, Barcode, Omschrijving, EP (price), Aantal (counted quantity), Totaal (EP × Aantal), Eenheid, Geteld door and Geteld op. The lines are grouped per warehouse, ordered by position, with a subtotal per warehouse and a grand total at the end; products without a warehouse come last. The header stays visible and has filters. Uncounted products (only in the "all" export) and products without price leave Aantal or Totaal empty. The price is the cost price from CAFCA and is only shown in this file. The sheet `Tellingen` lists every count and correction, newest first, with the previous and new quantity, the difference and who made it. Choose under [[label:magazijn.export.scope]] between [[label:magazijn.export.counted]] and [[label:magazijn.export.all]]. The file is named `bertels-voorraad-` followed by the date and time.

### [[action:magazijn.actions.correct_count]] {#action-stock-correct_count}

Use it when a count is wrong. Enter the new [[label:magazijn.fields.quantity]] (0 to 999999, up to 3 decimals) and save. The correction is recorded as a new count under your name; earlier counts stay in the history.

If somebody counted the same product after you opened the window, nothing is saved and a warning appears. Close the window, check the new count and correct it again if it is still needed. The button is on every row of the list and on the page of the product.

## See a photo large {#photo-large}

Click a photo to see it large. The photo opens in a window over the page and fits the screen; the link [[label:magazijn.photo.open_new_tab]] under it opens the image in a new browser tab, for example to zoom in. Press Escape, click the cross or click outside the photo to close the window: you are back on the same page, nothing has changed.

You can do this in four places:

- the thumbnail in the list of [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] (clicking the photo does not open the product);
- the thumbnail in the list of [[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]];
- the thumbnail in the list of [[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]], and each of the photos of a new product when you open it: every photo opens its own image;
- the product page of [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]], which shows the latest photo of the product when there is one.

A row without a photo shows the empty box and nothing opens.

## Locations assigned from the app {#app-location}

Some products have no position in CAFCA (CAFCA only knows the warehouse, or nothing). When the warehouse decides so, such a product gets a location from the app: a warehouse from the CAFCA list and a free-text position (up to 100 characters). Whoever can use these screens, and the app, can assign, change and remove it. It is always marked as assigned from the app: in the list the position is an amber badge (hover it to see who assigned it and when), the detail page shows it the same way, and the Excel export gives the Magazijn and Positie cells a light amber fill with a legend line. A product that has a position in CAFCA never gets an app location; CAFCA always wins.

Use the filter [[label:magazijn.filters.app_location]] (choose [[label:magazijn.table.yes]]) to list the products with a location from the app; [[label:magazijn.table.no]] lists the others. Search also finds the position assigned from the app.

On the page of a product, the table [[label:magazijn.location_history.heading]] lists every assignment, change and removal: when, what happened, the warehouse and position before and after, and who did it. The history cannot be edited or deleted.

### [[action:magazijn.actions.assign_location]] {#action-stock-assign_location}

Available on the rows of the list and on the page of every product that has no position in CAFCA. Choose the [[label:magazijn.fields.warehouse]] (only the CAFCA warehouses are offered) and enter the [[label:magazijn.fields.position]], then save. When the product already has a location from the app the button is called [[action:magazijn.actions.change_location]] and the window opens with the current values; saving the same values changes nothing. Nothing is written to CAFCA.

### [[action:magazijn.actions.remove_location]] {#action-stock-remove_location}

Removes the location assigned from the app, after a confirmation. The product shows what CAFCA knows again and the removal is kept in the history. The button only appears on products that have a location from the app.

## From the app to CAFCA {#app-location-workflow}

1. In the list, set the filter [[label:magazijn.filters.app_location]] to [[label:magazijn.table.yes]]: these are the locations the warehouse assigned that CAFCA does not know yet.
2. Enter each position in CAFCA.
3. Press [[action:magazijn.actions.sync_now]] on the [[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] page (or wait for the next hourly copy).

When the copy finds a position in CAFCA for a product with a location from the app, the CAFCA position replaces it: the app location is cleared and the history gets the entry [[label:magazijn.location_history.actions.cafca_override]] without a user. As long as CAFCA has no position, the location from the app stays untouched by the copy.

## Sending counts to CAFCA {#send-to-cafca}

The warehouse counts in the app and the office decides when a count goes to CAFCA. Sending writes what CAFCA's own stock-take writes, signed with **your** CAFCA login: one line in the CAFCA stock history (a stock-take with the counted quantity) and the new quantity on the location of the product. Nothing else in CAFCA is touched, and an existing location is never changed or removed.

The action only appears when two things are true: writing to CAFCA is switched on (an IT setting, off by default) and you have the permission `magazijn.write_cafca`. Your CAFCA login (for example HG) is the one linked to your account under Users ("CAFCA user"); without a linked, active CAFCA login you cannot send. Without a login nothing is sent and the screen says so.

What is sent, per product:

- **Quantity.** The product has exactly one location in CAFCA: its quantity there becomes the counted quantity. Products with several locations are not sent.
- **Location.** Only for a product that has no location at all in CAFCA, and that got a location from the app: the location is created in CAFCA (warehouse and a position of at most 2 characters) with the counted quantity. Locations already in CAFCA are never changed.

Before anything is written the window shows, per product, the quantity in CAFCA now and the quantity that will be written. Nothing is sent when:

- the quantity in CAFCA is no longer the one Magazijn last copied (somebody changed it): the result says [[label:magazijn.cafca.status.changed]];
- CAFCA booked a movement for the product after the count was made: the result says [[label:magazijn.cafca.status.moved]]. Count again, or use the switch in the window to send anyway; a forced send is recorded as forced;
- the count was already sent.

After a successful send the product is read from CAFCA again, so the list shows CAFCA's state, and the location from the app disappears because CAFCA now has it.

On the page of a product, the table [[label:magazijn.cafca.history.heading]] lists every attempt: when, status, what, the quantities, the CAFCA login, whether it was forced, the CAFCA history number and the result. It cannot be edited or deleted. To undo a send, make a new stock-take in the CAFCA client with the previous quantity; a location created by mistake is removed in the CAFCA client.

### [[action:magazijn.actions.send_to_cafca]] {#action-stock-send_to_cafca}

On every counted product (row and product page). Open it, check the quantities and press [[label:magazijn.actions.send_to_cafca_submit]]. The window has a switch to send anyway when CAFCA changed after the count; leave it off when in doubt.

### [[action:magazijn.actions.send_to_cafca]] (selection) {#action-stock-send_to_cafca_bulk}

Select several products in the list and use the action in the toolbar: up to 200 products at a time, each one checked and written on its own. At the end a summary tells how many were sent, changed in CAFCA, had no CAFCA login or failed, with the reason per product that was not sent. A product that fails does not stop the others.

## Guest mode {#guest-mode}

Guest mode lets a warehouse person use the app **without signing in**: they press the guest button on the sign-in screen, pick a CAFCA user and say “I am a guest of …”. Everything they do from then on is stored in the name of that CAFCA user, and every count goes to CAFCA straight away, signed with that user's login. It is switched off by default; IT turns it on and off with `MAGAZIJN_GUEST_ENABLED`.

**Responsibility.** Nothing proves who the guest really is: there is no PIN and no code, and anyone on the warehouse network can choose any CAFCA user. The CAFCA user named in “I am a guest of …” is the one who shows up in CAFCA for that stock change. Only switch guest mode on when the warehouse accepts that, and only choose yourself.

What a guest can do: look products up, count (the count is saved and sent to CAFCA at once, with the same checks as [[action:magazijn.actions.send_to_cafca]]: if CAFCA changed, the product has several locations or writing to CAFCA is switched off, the count stays saved and the app shows why) and assign locations (locations stay in this system; CAFCA never receives them). A guest never gets into this panel.

Who did what stays visible: for every guest action the system stores the chosen CAFCA user, the IP address and the device. The history of counts, locations and CAFCA sends shows “Guest (LOGIN)” where it normally shows a user (in Dutch “Gast (LOGIN)”). Turning guest mode off, or deactivating the chosen CAFCA user in CAFCA, ends running guest sessions with the next request.

## Archive {#archive}

[[nav:navigation.groups.magazijn > magazijn.archive.navigation_label]] holds the archived sheets of the office's `Inventaris.xlsx` (for example the whole year 2025), one line per row of the sheet. It is read only: nobody can add, change or delete a line here, and archived lines never change a stock count. The lines are loaded once by IT with an import; running that import again never duplicates a line.

Each line shows the [[label:magazijn.archive.fields.year]], the [[label:magazijn.archive.fields.sheet_row]], the [[label:magazijn.archive.fields.block]] ([[label:magazijn.archive.blocks.cafca]] or [[label:magazijn.archive.blocks.outside]]), the [[label:magazijn.fields.warehouse]], the [[label:magazijn.archive.fields.position]], the [[label:magazijn.fields.reference]], the [[label:magazijn.fields.name]], the [[label:magazijn.archive.fields.unit_price]], the [[label:magazijn.fields.quantity]] and the [[label:magazijn.archive.fields.total]] (unit price × quantity, as a value). The column [[label:magazijn.archive.fields.matched]] shows [[label:magazijn.table.yes]] (green, with a check) when the reference (compared without upper or lower case and without spaces around it) is a product of the warehouse and [[label:magazijn.table.no]] otherwise. [[label:magazijn.archive.blocks.cafca]] is shown in green and [[label:magazijn.archive.blocks.outside]] in neutral grey: it is not a warning. Articles of the block [[label:magazijn.archive.blocks.outside]] are not in CAFCA and cannot be counted in this section.

Search looks in the warehouse, the position, the reference and the description. The filters are in sight next to the search: [[label:magazijn.archive.fields.year]], [[label:magazijn.archive.fields.block]], [[label:magazijn.fields.warehouse]] and [[label:magazijn.archive.fields.matched]] ([[label:magazijn.table.yes]] or [[label:magazijn.table.no]]). Every column sorts in both directions, with the empty values last; the default order is the row of the sheet. There are no tabs, no selection and no row actions. Everyone who can use the warehouse screens can open the archive.

### [[action:magazijn.archive.actions.export]] {#action-archive-export}

Downloads one archived year as an Excel file. Choose the [[label:magazijn.archive.fields.year]]; only years that are archived are offered. The sheet `Inventaris <year> (archief)` has the title "Electro Bertels · Inventaris <year> (archief)", the export date and the number of lines, and then the lines grouped per warehouse with a subtotal per group. The articles of the block [[label:magazijn.archive.blocks.outside]] form their own group "Buiten CAFCA" at the end. The file ends with TOTAAL (all groups) and the total of CAFCA without the group "Buiten CAFCA". The totals are values, not formulas. The file is named `bertels-inventaris-archief-` followed by the year.

## New products {#candidates}

Some articles are not in CAFCA yet. The warehouse reports them from the app instead of losing them, and the office creates them in CAFCA by hand later. [[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]] is that list. Nothing here writes to CAFCA: the list only exists in Magazijn, and a product that you mark as created in CAFCA arrives through the normal copy.

Everyone who can use the warehouse screens can open it. Candidates cannot be created, edited or deleted by hand here: they come from the app or from the initial load, and the office only closes them.

## How a product is reported {#candidates-app}

When a scan or a search finds nothing in the app, the warehouse person can report the product: the scanned barcode (prefilled), the description (required), the brand, the supplier reference, the unit, the location (warehouse and position), the counted quantity and, optionally, up to five photos. The candidate is saved under the person who reported it. While it is waiting it can be counted again, like any product; each count stays in the history.

Before saving, the app asks whether it is one of the articles that look alike (see “Is it one of these?” below). If the person picks an existing article, that article is counted and no candidate is made.

Pressing “Product melden” always does something visible: either the product is saved, or a window “Lijkt op een bestaand product” opens with the articles and new products that look alike. In that window the person picks one of them, chooses “Toch nieuw product melden” to report it anyway, or “Annuleren” to go back to the form. The button is locked while the report is being sent, so tapping it twice saves the product once. After saving, the app confirms it (“Product gemeld”) and opens the product with its latest count and an empty field for a new count; saving the same quantity again within 10 minutes asks for confirmation first.

**Repeated reports.** When the same person reports a product again within 10 minutes with the same barcode, the same supplier reference or the same description (ignoring case and spaces), and the first one is still waiting or created in CAFCA, nothing new is made: the app opens the product that person already reported. Only “Toch nieuw product melden” makes a second one on purpose. Reports by other people are never held back this way; they see the existing product among the suggestions.

## Filling in with AI {#candidates-ai}

When the office switches it on, the warehouse app shows a button “Invullen met AI” on the screen where a new product is reported. The person takes one to three photos of the box or label; the app first tries to read the barcode itself and then sends the photos to an AI provider, which proposes the description (in Dutch, in the style of the CAFCA descriptions, and of the same brand when the brand is recognised), the brand, the supplier reference, the unit and the barcode. The app only fills the fields that are still empty, never what the person typed, and marks the filled ones as filled in by AI.

- **The person stays responsible.** The result is a proposal: read it and correct it before saving. A field the AI cannot read stays empty; the AI is told never to guess.
- **The photos are sent to the AI provider** (today Anthropic, configurable) to be read, and are not kept by this step. When the product is saved, the app attaches the same photos to the new product, like any other photo.
- **Checks on the answer.** A barcode is only accepted with a correct check digit; the brand is written like the brand in CAFCA when it matches; the unit is one that CAFCA uses.
- **Switch and limits.** The button only appears when the AI assistant is switched on (`MAGAZIJN_AI_ENABLED`, off by default) and a provider is ready. It is limited to 10 uses per minute per user; if it fails, is off or the phone is offline, the form stays as it was and the product can be reported by hand. Guests of the app can use it too.
- **Cost.** Every use is logged in the AI usage and cost screens of the Intelligence module, under the module Magazijn and the feature product photo reading. The provider and model are chosen there (AI providers screen) or in the configuration; no change in the warehouse app is needed to switch.

## Is it one of these? {#candidates-matching}

The app and the screen look for existing articles (the CAFCA copy, live search included) and for other candidates that look like the reported product, the waiting ones and the ones already marked as created in CAFCA but not yet copied back:

- **Strong:** the same EAN (a 12 digit UPC-A and the same code as 13 digit EAN count as one), the same reference after ignoring case, spaces, dashes and dots, or the same supplier reference.
- **Weak:** a similar name. Numbers and measures weigh more than words, so “4x16” is not “4x10”.
- **Same family:** the same name with another reference prefix and its own EAN (for example Niko 100- and 101-) is only a hint, never a duplicate.

Each suggestion shows how sure it is (a percentage) and why. The suggestions are stored when a product is reported or loaded and can be refreshed with [[action:magazijn.candidates.actions.refresh_suggestions]] after the next CAFCA copy brought new articles.

## The list {#candidates-list}

[[nav:navigation.groups.magazijn > magazijn.candidates.navigation_label]] shows the [[label:magazijn.candidates.fields.photo]], the [[label:magazijn.fields.barcode]], the [[label:magazijn.fields.name]], the latest [[label:magazijn.fields.quantity]], the [[label:magazijn.fields.location]], who reported it ([[label:magazijn.candidates.fields.reported_by]]), when ([[label:magazijn.candidates.fields.reported_at]]), the [[label:magazijn.candidates.fields.status]] and the best [[label:magazijn.candidates.fields.suggestion]] with its confidence. The statuses are [[label:magazijn.candidates.statuses.pending]], [[label:magazijn.candidates.statuses.existing]], [[label:magazijn.candidates.statuses.created_in_cafca]], [[label:magazijn.candidates.statuses.rejected]] and [[label:magazijn.candidates.statuses.duplicate]].

The tabs above the table are the statuses — [[label:magazijn.candidates.statuses.pending]] (the default), [[label:magazijn.candidates.statuses.existing]], [[label:magazijn.candidates.statuses.created_in_cafca]], [[label:magazijn.candidates.statuses.rejected]], [[label:magazijn.candidates.statuses.duplicate]] — and [[label:magazijn.table.all]]. Next to the search, always in sight, are the filters [[label:magazijn.candidates.fields.source]] ([[label:magazijn.candidates.sources.app]], [[label:magazijn.candidates.sources.inventaris_2025]] or [[label:magazijn.candidates.sources.inventaris_2026]]) and [[label:magazijn.candidates.fields.suggestion]] (whether a candidate looks like an article). There is no “group by”: sort on [[label:magazijn.candidates.fields.suggestion]] to see the candidates that look alike next to each other. Every column sorts in both directions and the empty values always come last: by [[label:magazijn.fields.quantity]] (the latest count; a counted 0 comes before “not counted”), by [[label:magazijn.fields.location]] (naturally: 2, 5, 10), by who reported it (people by name, guests after them), by [[label:magazijn.candidates.fields.status]] (waiting, existing, created, rejected, duplicate) and by whether there is a photo. The list starts with the newest reports. The row actions are icons in the column [[label:magazijn.candidates.fields.resolve]]: [[action:magazijn.candidates.actions.mark_existing]], [[action:magazijn.candidates.actions.mark_created_in_cafca]], [[action:magazijn.candidates.actions.mark_duplicate]] and [[action:magazijn.candidates.actions.reject]]. Search looks in the barcode, the description and the location. Open a candidate to see all its data, every suggestion with its reason, its photos and the table [[label:magazijn.candidates.counts.heading]].

### [[action:magazijn.candidates.actions.mark_existing]] {#action-candidate-mark_existing}

Use it when the candidate turns out to be an article CAFCA already has. Search the article (the best suggestion is prefilled) and confirm. The candidate gets the status [[label:magazijn.candidates.statuses.existing]] and keeps the link, your name and the time. Its latest count becomes the count of the article, recorded under your name like a correction. If the article was already counted, that count is not overwritten: you get a warning and the candidate's count stays in its own history. Nothing is written to CAFCA. Only waiting candidates can be linked.

### [[action:magazijn.candidates.actions.mark_created_in_cafca]] {#action-candidate-mark_created_in_cafca}

Use it after you created the product in CAFCA by hand. The candidate gets the status [[label:magazijn.candidates.statuses.created_in_cafca]]; the article itself arrives in Magazijn with the next copy from CAFCA, where it can be counted. The counts of the candidate stay in its history.

### [[action:magazijn.candidates.actions.reject]] {#action-candidate-reject}

Use it when the product must not be created in CAFCA (a mistake, a duplicate you found yourself). Enter the [[label:magazijn.candidates.fields.reason]] (up to 500 characters); the candidate gets the status [[label:magazijn.candidates.statuses.rejected]] and the reason stays on it.

### [[action:magazijn.candidates.actions.mark_duplicate]] {#action-candidate-mark_duplicate}

Use it when the same new product was reported twice, for example after a double tap in the app. Open the copy and pick the [[label:magazijn.candidates.fields.original]]: another candidate that is [[label:magazijn.candidates.statuses.pending]] or [[label:magazijn.candidates.statuses.created_in_cafca]], found by description, barcode or supplier reference. The copy gets the status [[label:magazijn.candidates.statuses.duplicate]], your name, the time and a link to the original ([[label:magazijn.candidates.fields.duplicate_of]]). When the original is still waiting and has no valid count, the latest valid count of the copy is added to the original under your name; when the original already has a count, nothing moves and you get a warning. The copy keeps its own counts and photos. Only waiting candidates can be marked, and never as a duplicate of themselves.

### [[action:magazijn.candidates.actions.void_count]] {#action-candidate-candidate-counts-void_count}

In the table [[label:magazijn.candidates.counts.heading]] of a waiting candidate, use it on a count that was saved by mistake, for example the same count saved twice. Enter the [[label:magazijn.candidates.fields.reason]] (up to 500 characters). The count is not deleted: it stays in the history, struck through and marked [[label:magazijn.candidates.counts.voided]], with who voided it, when and why. A voided count no longer counts as the latest count: the list, the Excel export, [[action:magazijn.candidates.actions.mark_existing]] and [[action:magazijn.candidates.actions.mark_duplicate]] use the latest count that is not voided. A voided count cannot be voided again, and the counts of a closed candidate cannot be voided.

### [[action:magazijn.candidates.actions.export]] (selection) {#action-candidate-export_bulk}

Select the candidates you are going to create in CAFCA and use the action in the toolbar. The Excel sheet `Nieuwe producten` has the fields in the order CAFCA asks for them: Referentie / lev.ref., Omschrijving, Merk, Eenheid, EAN, Magazijn, Positie, Aantal and Gemeld door, grouped by warehouse and ordered by position. Texts stay texts (an EAN keeps its leading zero). The file is named `bertels-nieuwe-producten-` followed by the date and time.

### [[action:magazijn.candidates.actions.refresh_suggestions]] {#action-candidate-refresh_suggestions}

Looks again for existing articles that look like each waiting candidate. Run it after the CAFCA copy brought new articles, for example after you created products in CAFCA. It only reads.

## Missing data (Aanvullingen) {#suggestions}

After a count the warehouse often sees that a product has no barcode, no brand or no position in CAFCA. Instead of blocking the count, the app can ask for this data afterwards, and the answers arrive here: [[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]] lists what the warehouse found, for the office to enter in CAFCA by hand. Nothing here writes to CAFCA, and nothing changes the product: when CAFCA itself has the value after the next copy, the product shows it.

Everyone who can use the warehouse screens can open it. Suggestions cannot be created, edited or deleted by hand here; the office only closes them.

## How the app collects them {#suggestions-app}

After a count of a product that has no barcode, no brand or no position, the app shows a card that never blocks: the person can skip it and goes on to the next product. The card offers three ways to fill in what is missing: “Barcode scannen” (the app reads the barcode on the phone), “Zelf invullen” (the person types the barcode or the brand) and “Foto maken” (one photo of the product; when the AI assistant is switched on, the AI reads the brand, and the barcode when the phone could not). The AI is optional: without it the photo is still saved and the person fills in the rest. The person checks the proposal and saves it. A position is added with the existing location form (see “Locations assigned from the app”).

- **Barcode.** Only an EAN-8, UPC-A or EAN-13 with a correct check digit is accepted. A barcode that already belongs to another product of the CAFCA copy is refused, and the app says which product has it.
- **Brand.** It is written like the brand already used in the copy (capitals and spaces do not matter); an unknown brand is kept as typed.
- **One suggestion waits per product and field.** A newer barcode or brand replaces the waiting one; one that the office already handled is never changed, a later one becomes a new row.
- **A waiting proposal shows on the product.** A barcode or brand that waits for the office shows on the product in the app as “voorstel”, so nobody asks for it again. “Voorstel wijzigen” corrects it: the corrected value replaces the waiting one.
- **The photo is the photo of the product.** It shows in the list below and as a thumbnail in [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]].
- **Guests** can suggest too; the suggestion then says “Guest (LOGIN)” like their counts.

## Typing ahead and known brands in the app {#app-autocomplete}

The app helps while someone types, with data from the copy of the CAFCA products in Magazijn. Nothing is asked from CAFCA for it, so it is fast and also works when CAFCA does not answer.

- **Name, reference or ID.** While typing in “Naam, referentie of ID” (from two characters, or one digit for an ID) the app shows up to 8 products under the field: the reference and the name, with the barcode in grey. A product matches on the start of its CAFCA id, a part of its reference, the start of its barcode, or when every word typed is in its name. Exact matches come first, then the ones that start with what was typed. When you are counting a zone, the products of that zone come right after an exact match, before the other zones' products; each group keeps the same order. Tapping a product opens it directly. “Zoeken” keeps searching live in CAFCA, as before.
- **Barcode typed by hand.** The same list shows while typing a barcode (from two digits); the start of a barcode matches, and a UPC-A matches its EAN-13 equivalent. Tapping a product opens it; “Zoeken” keeps the exact lookup.
- **Known brands.** In the field “Merk” (when filling in missing data and when reporting a product) the app offers the brands that products in the copy already have, the most used first. A brand that is not in the list can still be typed; it is written like the known one when only capitals or spaces differ.
- Only active products are offered. When the list cannot be loaded (no connection, an error) the field simply works without suggestions and no error is shown.

## The suggestions list {#suggestions-list}

[[nav:navigation.groups.magazijn > magazijn.suggestions.navigation_label]] shows the [[label:magazijn.suggestions.fields.photo]] of the product, its [[label:magazijn.suggestions.fields.reference]] and [[label:magazijn.fields.name]], the [[label:magazijn.suggestions.fields.field]] (barcode or brand), what CAFCA has now ([[label:magazijn.suggestions.fields.cafca_value]]), the [[label:magazijn.suggestions.fields.value]], the [[label:magazijn.suggestions.fields.source]] ([[label:magazijn.suggestions.sources.scan]], [[label:magazijn.suggestions.sources.ai]] or [[label:magazijn.suggestions.sources.manual]]), who suggested it, when and the [[label:magazijn.suggestions.fields.status]].

The tabs above the table are the statuses — [[label:magazijn.suggestions.statuses.pending]] (the default), [[label:magazijn.suggestions.statuses.entered]], [[label:magazijn.suggestions.statuses.rejected]] and [[label:magazijn.suggestions.statuses.filled_by_sync]] — and [[label:magazijn.table.all]]. [[label:magazijn.suggestions.statuses.filled_by_sync]] is set by the system: when the copy from CAFCA brings a barcode or brand for the product, the waiting suggestion for that field closes by itself, whatever its value. Next to the search are the filters [[label:magazijn.suggestions.fields.field]] and [[label:magazijn.suggestions.fields.source]]. Every column sorts in both directions and the empty values always come last; the list starts with the newest suggestions. The row actions are icons in the column [[label:magazijn.suggestions.fields.resolve]]: [[action:magazijn.suggestions.actions.mark_entered]] and [[action:magazijn.suggestions.actions.reject]]. Search looks in the reference, the description and the suggested value.

### [[action:magazijn.suggestions.actions.mark_entered]] {#action-product-suggestion-mark_entered}

Use it after you typed the barcode or brand in CAFCA by hand and confirm. The suggestion gets the status [[label:magazijn.suggestions.statuses.entered]] with your name and the time. Nothing is written to CAFCA; the product shows the value after the next copy. Only waiting suggestions can be handled.

### [[action:magazijn.suggestions.actions.reject]] {#action-product-suggestion-reject}

Use it when the value must not be used (a wrong barcode, another article). Enter the [[label:magazijn.suggestions.fields.reason]] (up to 500 characters); the suggestion gets the status [[label:magazijn.suggestions.statuses.rejected]] and the reason stays on it, under the status.

## Initial load of the products outside CAFCA {#candidates-initial-load}

The articles of the office's `Inventaris.xlsx` that CAFCA does not know (sheets 2025 and 2026) are loaded once by IT as candidates with source [[label:magazijn.candidates.sources.inventaris_2025]] or [[label:magazijn.candidates.sources.inventaris_2026]]: one per article, with the location from 2025 when it has one and a count with the 2026 quantity (or the 2025 quantity, noted as such). Running the load again never duplicates a candidate.

## Several people counting: zones {#zones}

The inventory is done by several people at different moments, and they must not count what somebody else already counted. A **zone** is a place of the warehouse, identified by its name. There are two kinds: the **CAFCA zones** (the warehouses CAFCA knows, the same list the app offers for “Locations assigned from the app”) and the **own zones** of the office, for places that exist in the warehouse but not in CAFCA. A product belongs to the zone that is its shown warehouse: the CAFCA one, or the warehouse of its location assigned from the app. Nothing about zones is ever written to CAFCA.

An own zone can also be chosen as the warehouse of a location assigned from the app, as long as it is active. Its name is unique (capitals do not matter) and can never be the name of a CAFCA warehouse.

## “I count here”: who works in a zone {#zones-claims}

In the app, a person who starts working in a zone picks it (“Ik tel hier”). That marks them as **present** in the zone: others see “Jan works here · last active 10:42” before they pick it. It is only information, never a reservation or a lock:

- Several people can work in one zone at the same time; nothing is ever refused and nobody has to “take over”.
- A presence is shown while the last activity is at most 15 minutes old — marking the zone again, or any count the person saves on a product of the zone, is activity — and it ends earlier when the person lets go of the zone (“Zone loslaten”), which removes only their own presence. The time is set by `MAGAZIJN_ZONE_PRESENCE_MINUTES` (default 15).
- “Bekijken” only reads a zone and marks nobody present.
- The person is the signed-in user; for a guest it is the CAFCA user the guest chose, so two guests are two different people.
- While a zone is picked, the app shows only its products (the not yet counted first).

## “Already counted” and “My counts” {#zones-warning}

When a person opens a product that was already counted since the date of “Counted since” (today when no date is set) by somebody else, the app shows a card that never blocks: “Already counted by NAME, when: quantity”, with “Next” and “Count again”. The same card, with the same rule, appears for a count made in CAFCA itself.

The Account tab of the app lists “My counts today”: the counts of the signed-in person (for a guest: of the chosen CAFCA user), newest first.

## The zones page {#zones-page}

[[nav:navigation.groups.magazijn > magazijn.zones.navigation_label]] shows the progress of ALL zones: the [[label:magazijn.zones.fields.name]] (with the description of an own zone), the [[label:magazijn.zones.fields.type]] ([[label:magazijn.zones.types.cafca]] or [[label:magazijn.zones.types.own]]), the status, the number of [[label:magazijn.zones.fields.total]] (active products), how many are [[label:magazijn.zones.fields.counted]] and the percentage, who works in the zone now ([[label:magazijn.zones.fields.present]]: the names with “last active HH:MM”, several possible; it sorts by the most recent activity) and when and by whom it was last counted. “Last counted” and “Last counted by” follow the same [[label:magazijn.filters.counted_since]] date: with a date only counts on or after that day count (“—” when there is none since), without a date they show the last count ever. The filter [[label:magazijn.filters.counted_since]] is the same date as in the stock list: with it, “counted” means counted on or after that day. The filter [[label:magazijn.zones.fields.type]] and the search narrow the list. **Click a zone row** to open the stock list filtered by that zone ([[label:magazijn.filters.zone]]) with the same [[label:magazijn.filters.counted_since]] day: there you see what was counted and what is still missing (the tabs [[label:magazijn.filters.counted]] and [[label:magazijn.filters.pending]]); the active zone shows as a removable filter. The icon buttons of a row (edit, delete) do not open it. Every column sorts in both directions and the empty values always come last. Inactive own zones are listed too, so they can be switched on again; the app does not offer them.

### [[action:magazijn.inventory_since.action]] {#action-zones-page-inventory_since}

Sets the one central date [[label:magazijn.inventory_since.label]]: the day the inventory started. It is the starting value of [[label:magazijn.filters.counted_since]] in the stock list and on this page (you can still change or empty it there, it is only the default) and the app uses it too when somebody has not chosen a date on the device. Leave it empty and save to clear it: everything then starts without a date, as before. Under the title of the page you see the date, who set it and when. Without a date, “counted” means counted at any moment ever (including the January CAFCA inventory), which is why the percentages can look high on a fresh start.

### [[action:magazijn.zones.actions.create]] {#action-zones-page-create_zone}

Adds an own zone: [[label:magazijn.zones.fields.name]] (required, unique, never the name of a CAFCA warehouse), an optional [[label:magazijn.zones.fields.description]] and [[label:magazijn.zones.fields.active]]. A name that is taken or belongs to CAFCA is refused with a message.

### [[action:magazijn.zones.actions.edit]] {#action-zones-page-edit_zone}

Changes the name, description or active flag of an own zone (CAFCA zones cannot be edited: they come from CAFCA). A renamed zone keeps the people present in it. Products that were put in the zone from the app keep the old name as their warehouse, so rename with care.

### [[action:magazijn.zones.actions.delete]] {#action-zones-page-delete_zone}

Deletes an own zone and the presences in it after you confirm. Products that were put in it from the app keep the name as their warehouse. Use [[label:magazijn.zones.fields.active]] off instead when the zone may come back.

## CAFCA sync {#cafca-sync}

[[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] starts with a summary of three cells — [[label:magazijn.sync.summary.last_sync]] (when the last finished run ended and how it went), [[label:magazijn.sync.summary.products_read]] (in the last run that finished without errors) and [[label:magazijn.sync.summary.next_sync]] (the next hour the copy really runs: every hour from 6:00 to 18:00, so after 18:00 it says tomorrow at 6:00) — and then the table with the latest 20 runs of the copy: the status ([[label:magazijn.sync.status.running]], [[label:magazijn.sync.status.ok]], [[label:magazijn.sync.status.partial]] or [[label:magazijn.sync.status.failed]]), when it started and finished, how many products it read and deactivated, and the error if it failed. Under the products read, +3 or −3 is the difference with the previous run that finished without errors (failed runs in between do not count). Every column sorts both ways (empty values come last) and the [[label:magazijn.sync.columns.status]] filter narrows the list; only the latest 20 runs are ever listed. A [[label:magazijn.sync.status.partial]] run read suspiciously few products, so it deactivated none.

The same run also reads the CAFCA stock history — only reading, step by step: it never asks for more than a fixed number of lines per run and continues where the last run stopped, so the first runs after the introduction only cover the oldest part of the history (for the current eleven million lines, about two days of hourly runs). Until it has caught up, [[label:magazijn.fields.last_counted]] and [[label:magazijn.fields.last_movement]] can still be empty for products whose history is not read yet. Nothing is ever written to CAFCA by this reading.

### [[action:magazijn.actions.sync_now]] {#action-cafca-sync-page-sync_now}

Queues a copy of the products right away instead of waiting for the next hour. The button is disabled while a sync is running; the page tells you when it is busy. Reload the page after a minute to see the result in the list.
