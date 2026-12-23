---
module: Magazijn
title: Warehouse stock
navigation_label: Warehouse
locale: en
summary: How the office of Electro Bertels follows the counted warehouse stock — the list and the history of counts, the archive of earlier years, the Excel export, correcting a count, locations assigned from the app and the state of the CAFCA sync.
filament: app/Filament/Bertels/Magazijn
---
## Overview {#overview}

The warehouse people count the stock with the app, by scanning barcodes. The section [[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] of the Bertels panel is where the office follows those counts: you see what was counted, by whom and when, you download the Excel, you correct a count and you check that the copy of the products from CAFCA is up to date.

The products come from CAFCA (read only) and are copied every hour between 6:00 and 19:00. Nothing you do here changes CAFCA, except the one action [[action:magazijn.actions.send_to_cafca]] described under “Sending counts to CAFCA” below; it is switched off by default and needs its own permission. The copy never changes a count.

## Who can use it {#access}

Active users of Electro Bertels and every active super admin, whatever their organization. Other Claesen users do not see this section. This is the same rule as the warehouse app. Everyone with access can do everything on these screens, except sending to CAFCA: that needs the permission `magazijn.write_cafca` (admins have it; it can be given to any user or role, but not to warehouse workers by default).

## The stock list {#stock-list}

[[nav:navigation.groups.magazijn > magazijn.stock.navigation_label]] lists the active products with their [[label:magazijn.fields.barcode]], [[label:magazijn.fields.reference]], [[label:magazijn.fields.name]], [[label:magazijn.fields.location]], [[label:magazijn.fields.quantity]], [[label:magazijn.fields.counted_by]] and [[label:magazijn.fields.counted_at]]. A product that was never counted shows [[label:magazijn.stock.not_counted]]. Products that CAFCA no longer has active are not listed.

Search looks in the barcode, the reference, the description and the location. Filter on [[label:magazijn.filters.status]] ([[label:magazijn.filters.counted]] or [[label:magazijn.filters.pending]]) or on [[label:magazijn.fields.warehouse]].

## One product and its history {#product-detail}

Open a product to see all its data, including the other locations, the current count and, under [[label:magazijn.history.heading]], every count ever made: the [[label:magazijn.history.previous]] and the [[label:magazijn.history.new]] quantity, the [[label:magazijn.history.user]] and [[label:magazijn.history.when]]. The history cannot be edited or deleted. Products themselves cannot be created, edited or deleted here either.

### [[action:magazijn.actions.export]] {#action-stock-export}

Downloads the same Excel file as the app. The sheet `Inventaris <year>` has a title, the export date and the number of articles, and then one line per article with Magazijn, Positie, Artikelnummer, Barcode, Omschrijving, EP (price), Aantal (counted quantity), Totaal (EP × Aantal), Eenheid, Geteld door and Geteld op. The lines are grouped per warehouse, ordered by position, with a subtotal per warehouse and a grand total at the end; products without a warehouse come last. The header stays visible and has filters. Uncounted products (only in the "all" export) and products without price leave Aantal or Totaal empty. The price is the cost price from CAFCA and is only shown in this file. The sheet `Tellingen` lists every count and correction, newest first, with the previous and new quantity, the difference and who made it. Choose under [[label:magazijn.export.scope]] between [[label:magazijn.export.counted]] and [[label:magazijn.export.all]]. The file is named `bertels-voorraad-` followed by the date and time.

### [[action:magazijn.actions.correct_count]] {#action-stock-correct_count}

Use it when a count is wrong. Enter the new [[label:magazijn.fields.quantity]] (0 to 999999, up to 3 decimals) and save. The correction is recorded as a new count under your name; earlier counts stay in the history.

If somebody counted the same product after you opened the window, nothing is saved and a warning appears. Close the window, check the new count and correct it again if it is still needed. The button is on every row of the list and on the page of the product.

## Locations assigned from the app {#app-location}

Some products have no position in CAFCA (CAFCA only knows the warehouse, or nothing). When the warehouse decides so, such a product gets a location from the app: a warehouse from the CAFCA list and a free-text position (up to 100 characters). Whoever can use these screens, and the app, can assign, change and remove it. It is always marked as assigned from the app: in the list the position is an amber badge (hover it to see who assigned it and when), the detail page shows it the same way, and the Excel export gives the Magazijn and Positie cells a light amber fill with a legend line. A product that has a position in CAFCA never gets an app location; CAFCA always wins.

Use the filter [[label:magazijn.filters.app_location]] to list the products with a location from the app. Search also finds the position assigned from the app.

On the page of a product, the table [[label:magazijn.location_history.heading]] lists every assignment, change and removal: when, what happened, the warehouse and position before and after, and who did it. The history cannot be edited or deleted.

### [[action:magazijn.actions.assign_location]] {#action-stock-assign_location}

Available on the rows of the list and on the page of every product that has no position in CAFCA. Choose the [[label:magazijn.fields.warehouse]] (only the CAFCA warehouses are offered) and enter the [[label:magazijn.fields.position]], then save. When the product already has a location from the app the button is called [[action:magazijn.actions.change_location]] and the window opens with the current values; saving the same values changes nothing. Nothing is written to CAFCA.

### [[action:magazijn.actions.remove_location]] {#action-stock-remove_location}

Removes the location assigned from the app, after a confirmation. The product shows what CAFCA knows again and the removal is kept in the history. The button only appears on products that have a location from the app.

## From the app to CAFCA {#app-location-workflow}

1. In the list, use the filter [[label:magazijn.filters.app_location]]: these are the locations the warehouse assigned that CAFCA does not know yet.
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

Who did what stays visible: for every guest action the system stores the chosen CAFCA user, the IP address and the device. The history of counts, locations and CAFCA sends shows “Guest of NAME (LOGIN)” where it normally shows a user. Turning guest mode off, or deactivating the chosen CAFCA user in CAFCA, ends running guest sessions with the next request.

## Archive {#archive}

[[nav:navigation.groups.magazijn > magazijn.archive.navigation_label]] holds the archived sheets of the office's `Inventaris.xlsx` (for example the whole year 2025), one line per row of the sheet. It is read only: nobody can add, change or delete a line here, and archived lines never change a stock count. The lines are loaded once by IT with an import; running that import again never duplicates a line.

Each line shows the [[label:magazijn.archive.fields.year]], the [[label:magazijn.archive.fields.sheet_row]], the [[label:magazijn.archive.fields.block]] ([[label:magazijn.archive.blocks.cafca]] or [[label:magazijn.archive.blocks.outside]]), the [[label:magazijn.fields.warehouse]], the [[label:magazijn.archive.fields.position]], the [[label:magazijn.fields.reference]], the [[label:magazijn.fields.name]], the [[label:magazijn.archive.fields.unit_price]], the [[label:magazijn.fields.quantity]] and the [[label:magazijn.archive.fields.total]] (unit price × quantity, as a value). The column [[label:magazijn.archive.fields.matched]] is ticked when the reference (compared without upper or lower case and without spaces around it) is a product of the warehouse. Articles of the block [[label:magazijn.archive.blocks.outside]] are not in CAFCA and cannot be counted in this section.

Search looks in the warehouse, the position, the reference and the description. Filter on [[label:magazijn.archive.fields.year]], [[label:magazijn.archive.fields.block]], [[label:magazijn.fields.warehouse]] or [[label:magazijn.archive.fields.matched]] ([[label:magazijn.archive.matched.yes]] or [[label:magazijn.archive.matched.no]]). Everyone who can use the warehouse screens can open the archive.

### [[action:magazijn.archive.actions.export]] {#action-archive-export}

Downloads one archived year as an Excel file. Choose the [[label:magazijn.archive.fields.year]]; only years that are archived are offered. The sheet `Inventaris <year> (archief)` has the title "Electro Bertels · Inventaris <year> (archief)", the export date and the number of lines, and then the lines grouped per warehouse with a subtotal per group. The articles of the block [[label:magazijn.archive.blocks.outside]] form their own group "Buiten CAFCA" at the end. The file ends with TOTAAL (all groups) and the total of CAFCA without the group "Buiten CAFCA". The totals are values, not formulas. The file is named `bertels-inventaris-archief-` followed by the year.

## CAFCA sync {#cafca-sync}

[[nav:navigation.groups.magazijn > magazijn.sync.navigation_label]] shows the latest 20 runs of the copy: the status ([[label:magazijn.sync.status.running]], [[label:magazijn.sync.status.ok]], [[label:magazijn.sync.status.partial]] or [[label:magazijn.sync.status.failed]]), when it started and finished, how many products it read and deactivated, and the error if it failed. A [[label:magazijn.sync.status.partial]] run read suspiciously few products, so it deactivated none.

### [[action:magazijn.actions.sync_now]] {#action-cafca-sync-page-sync_now}

Queues a copy of the products right away instead of waiting for the next hour. The button is disabled while a sync is running; the page tells you when it is busy. Reload the page after a minute to see the result in the list.
