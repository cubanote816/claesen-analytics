---
module: FieldOps
title: LightAtlas
navigation_label: LightAtlas
locale: en
summary: How each client's installations are recorded, how requests and work orders are handled from the report to the validation, and how the catalogs are kept.
---
## Overview {#overview}

LightAtlas keeps the lighting installations maintained for clients: from the sites and fields down to every luminaire and electrical board, with their full maintenance history. Clients will report problems through the client portal (not live yet); the office turns problems into work orders, and technicians carry them out and report back.

You find the module in [[nav:navigation.groups.field_operations > fieldops::resource.complexes.navigation]] and the other items of that group.

The short version: a client [reports a problem](#service-requests), you [create a work order](#action-fo-maintenance-request-convert) and assign a technician, the technician [completes it](#action-my-work-orders-complete), and you [validate it](#action-fo-maintenance-work-order-validateAndClose); the result stays in the [maintenance history](#maintenance-records).

## Who can do what {#access}

- Admins and super admins use every LightAtlas screen except the catalogs.
- Only a super admin sees the [catalogs](#catalogs).
- Technicians only see [[label:fieldops::resource.work_orders.my_work_orders.navigation]] and this guide. Admins do not see that screen unless they also have the technician role. In the field app a technician sees only the installations of the clients assigned to them (plus the equipment of their own open work orders), reads their requests and history without changing them, and sees only their own work orders. An administrator assigns the clients in the user form: see «Assigning clients to a technician» in the Users and access guide.
- Project managers do not use the admin panel: they work in the field app. They see the work orders of the clients assigned to them (of every client when they have access to all clients) and their own, and for those clients they accept and answer requests, plan work orders and return submitted work. See [work orders in the field app](#project-manager-field-app).
- Clients do not use the admin panel: they will report and follow their requests in the client portal once it is live.

## How the installations are organised {#hierarchy}

LightAtlas describes every installation from the top down:

- a **site** (a sports park, for example) belongs to one client and has one or more **fields**;
- a **pole** (a mast or a roof mount) stands on one or more fields of a site;
- a pole carries any number of **frames**;
- a frame holds the **luminaires**, each on a numbered position;
- **electrical boards** can be linked to a site, a field or a pole.

[[label:fieldops::resource.clients.navigation]] and [[label:fieldops::resource.complexes.navigation]] are where you start; the menu also holds the requests, the work orders, the maintenance plans and, for a super admin, the catalogs, all described below. Fields, poles, frames, luminaires and electrical boards are not in the menu: you reach them by opening a site and following its tabs, or by clicking a marker on the map; the breadcrumb at the top shows the path you took.

Deleting a site, field, pole, frame or electrical board moves it to the bin: it is not erased and can be restored. A site deleted before stays in the sites list, but the list has no delete button and no trashed filter any more: to take a site out of LightAtlas, switch its [[label:fieldops::resource.complexes.fields.is_sports_facility]] off. In the admin panel luminaires have no delete button: you [replace](#action-luminaire-replaceLuminaire) or [retire](#action-luminaire-removeLuminaire) them, so their history stays. A luminaire deleted elsewhere (in the field app, for example) can be restored.

## Clients {#clients}

[[nav:navigation.groups.field_operations > fieldops::resource.clients.navigation]] lists the clients with their contact details and number of sites. This screen is read-only: clients are kept up to date elsewhere. A client's page shows the contact details and the client's sites; click a site to open it.

## Sites {#complexes}

[[nav:navigation.groups.field_operations > fieldops::resource.complexes.navigation]] lists the sites. They come from the company's other systems, so there is no button to create one, and the client and address cannot be changed here. A site page has a map and the tabs [[label:fieldops::resource.terrains.navigation]] and [[label:fieldops::resource.electrical_boards.navigation]].

The list shows one row per site: the [[label:fieldops::resource.complexes.fields.name]] with the client underneath, the [[label:fieldops::resource.complexes.fields.city]], the [[label:fieldops::resource.complexes.fields.location]] ([[label:fieldops::resource.complexes.location_state.confirmed]]: a point someone placed or confirmed; [[label:fieldops::resource.complexes.location_state.approximate]]: a point found from the address that nobody confirmed; [[label:fieldops::resource.complexes.location_state.to_locate]]: no point yet), the [[label:fieldops::resource.complexes.fields.equipment]] (fields, poles and electrical boards), the [[label:fieldops::resource.complexes.fields.open_requests]] and the [[label:fieldops::resource.complexes.fields.is_sports_facility]] switch. Search by name, client or city. The filters narrow the list by [[label:fieldops::resource.complexes.filters.client]], by [[label:fieldops::resource.complexes.filters.equipment.label]] (with or without) and by open requests ([[label:fieldops::resource.complexes.filters.open_requests.with]] or [[label:fieldops::resource.complexes.filters.open_requests.without]]). The list shows 25 sites per page. At the end of each row, icon buttons open or edit the site (point at one to see its name). On a phone each site is a card that keeps the client and the location in view. Above the list, tabs split the sites and show how many each holds: [[label:fieldops::resource.complexes.tabs.all]] (every site, the hidden ones too), [[label:fieldops::resource.complexes.tabs.to_review]] (sites the company's other systems cannot confirm as sports sites; see below), [[label:fieldops::resource.complexes.tabs.location_to_check]] (the sites with no coordinates, or at the placeholder point 50.503887, 4.469936, or with no street, or with a street that has no house number, such as «z/n»; a site someone confirmed is not left out of it for that reason alone) and [[label:fieldops::resource.complexes.tabs.hidden]] (the sites LightAtlas does not show). A tab works together with the search and the filters: it narrows the same list. The numbers on the tabs count all sites and do not change with the search or the filters.

Not every site is a sports site. The [[label:fieldops::resource.complexes.fields.is_sports_facility]] column of the list tells which ones LightAtlas shows: a sports site is shown (everything starts like that), one that is [[label:fieldops::resource.complexes.status.hidden_in_lightatlas]] is left out of the map and the list of sites in LightAtlas. Nothing is deleted when you hide a site, and showing it again brings it back exactly as it was. Clients, work orders and offline changes already on a technician's phone are not affected. Use the [[label:fieldops::resource.complexes.filters.sports_site.label]] filter to see only sports sites, only the hidden ones, or all of them (the default). Only admins and super admins can change it.

Some sites are entered twice, often under another client and at the same address. A person can mark one of them as a duplicate of the other, the site that stays: see [[action:fieldops::resource.complexes.actions.mark_duplicate]]. A duplicate is hidden from the LightAtlas map (the list and the detail) and is left out of the [[label:fieldops::resource.complexes.tabs.to_review]] tab; it stays in this list, in the client portal and in the API list, with a small [[label:fieldops::resource.complexes.duplicates.badge]] badge under its name. Nothing is moved, merged or deleted, and [[action:fieldops::resource.complexes.actions.unmark_duplicate]] brings the site back exactly as it was. The page of a duplicate has a chip that links to the site that stays, and the page of the site that stays lists its duplicates with links. Use the [[label:fieldops::resource.complexes.duplicates.filter.label]] filter to see only the duplicates, none of them, or all (the default). Only admins and super admins can mark and unmark.

The [[label:fieldops::resource.complexes.tabs.to_review]] tab lists the sites where the company's other systems suggest the site may not be a sports site: the only projects they hold for the site, or for its client, are not sports projects. The column [[label:fieldops::resource.complexes.fields.review_reason]] says why. Nothing is hidden by itself and the name of a site is never used: those sites keep showing in LightAtlas until someone decides. On a row, or on several selected sites, use [[action:fieldops::resource.complexes.actions.confirm_sports]] (they stay shown) or [[action:fieldops::resource.complexes.actions.confirm_not_sports]] (they are hidden in LightAtlas, after the same warning as hiding). These are the only two actions in this tab: the hide and show actions of the other tabs are not offered here, because [[action:fieldops::resource.complexes.actions.confirm_not_sports]] already hides the site; the [[label:fieldops::resource.complexes.fields.equipment]] column is left out to give [[label:fieldops::resource.complexes.fields.review_reason]] more room. The decision is recorded with who and when, and the site leaves the tab. A site somebody already decided by hand is never put back in the tab. New sites that arrive from the company's other systems start as sports sites. Every night the suggestion is checked again for all the sites nobody decided by hand, new and existing: a site can enter the tab, and it leaves it by itself when the suggestion no longer applies. This only proposes: nothing is hidden by itself and a decision made by hand is never touched.

### [[action:filament-actions::view.single.label]] {#action-complex-view}

Opens the site with its map and its tabs. At the top of the map it summarises what the site holds: [[label:fieldops::resource.complexes.summary.fields]], [[label:fieldops::resource.complexes.summary.poles]], [[label:fieldops::resource.complexes.summary.luminaires]], [[label:fieldops::resource.complexes.summary.electrical_boards]] and [[label:fieldops::resource.complexes.summary.open_requests]]. The block [[label:fieldops::resource.complexes.erp.heading]] shows the name, the client and the address as plain text: they are changed in the ERP and the nightly update brings them here.

### [[action:filament-actions::edit.single.label]] {#action-complex-edit}

Change the map position and the photos and documents. There is no zoom field: when you place or move the pin, the zoom of the map at that moment is saved with it, and saving without moving the pin keeps the zoom that was stored. The name, the client and the address are not editable: the block [[label:fieldops::resource.complexes.erp.heading]] shows them as plain text, they are changed in the ERP and the nightly update brings them here (a name typed here would be overwritten), so saving never changes them. Moving the pin on the map and saving marks the site as [[label:fieldops::resource.complexes.status.location_confirmed]] (nightly imports never overwrite confirmed coordinates). Saving without moving the pin leaves the location as it was; to confirm the current position as it is, use [[action:fieldops::resource.complexes.actions.confirm_location]].

### [[action:fieldops::resource.complexes.actions.open_in_lightatlas]] {#action-complex-openInLightAtlas}

On the site page and on its edit page: opens the site in the LightAtlas app (`/map/sites/` followed by the site number) in a new tab. It is not shown when the address of the LightAtlas app has not been configured.

### [[action:fieldops::resource.complexes.actions.confirm_location]] {#action-complex-confirmLocation}

On the site page and on its edit page, only while the site has a position and is not yet [[label:fieldops::resource.complexes.status.location_confirmed]]: confirms the position it already has, without moving the pin. Use it when the approximate position is already right. A site without a position (not geocoded yet) does not offer it: place the pin and save instead.

### [[action:fieldops::resource.complexes.actions.hide]] / [[action:fieldops::resource.complexes.actions.show]] {#action-complex-toggleSportsSite}

Click the [[label:fieldops::resource.complexes.fields.is_sports_facility]] icon in the list (in every tab except [[label:fieldops::resource.complexes.tabs.to_review]]), or use the button on the site page, to hide a site in LightAtlas or to show it again. The record keeps who decided and when. When the site you hide has fields, poles, electrical boards, open requests or open work orders, a dialog first shows how many of each; confirm to hide it. Showing a site again never asks. Deleted sites cannot be hidden or shown.

### [[action:fieldops::resource.complexes.actions.mark_duplicate]] {#action-complex-markDuplicate}

On the page of a site (and on its edit page): marks the site as a duplicate of another one. Pick the [[label:fieldops::resource.complexes.duplicates.kept_label]]: the sites at the same address (same street and zip code, ignoring case, accents and punctuation) are offered first, each with its name, client and city; type to search any other site that is not deleted and not a duplicate itself. A dialog first says what the duplicate holds (fields, poles, electrical boards, open requests, open work orders), which is hidden from LightAtlas with it. If both sites have fields, poles or electrical boards, nothing is done: you are told to choose which site stays and to move or remove the equipment of the other one first; nothing is moved or deleted automatically. The site that stays cannot itself be a duplicate, a site that others are marked against cannot become a duplicate (unmark those first), and a site cannot be a duplicate of itself. Marking does not change the sports decision, the version or the equipment, and it records who and when.

### [[action:fieldops::resource.complexes.actions.unmark_duplicate]] {#action-complex-unmarkDuplicate}

On the page of a duplicate (and on its edit page), after you confirm: removes the duplicate mark, with who and when. The site shows in LightAtlas again as before (unless it is hidden for another reason) and can enter [[label:fieldops::resource.complexes.tabs.to_review]] again if it was proposed there.

### [[action:fieldops::resource.complexes.actions.hide]] {#action-complex-hideInLightAtlas_bulk}

Select sites in the list (in every tab except [[label:fieldops::resource.complexes.tabs.to_review]]) and hide them together. The dialog adds up what the selected sites hold (fields, poles, electrical boards, open requests, open work orders). Sites that are already hidden, and deleted ones, are left as they are.

### [[action:fieldops::resource.complexes.actions.confirm_sports]] {#action-complex-confirmSportsSite_bulk}

In the [[label:fieldops::resource.complexes.tabs.to_review]] tab: select sites and confirm them as sports sites. They stay shown in LightAtlas; the decision is recorded (who and when) and they leave the tab.

### [[action:fieldops::resource.complexes.actions.confirm_not_sports]] {#action-complex-confirmNotSportsSite_bulk}

In the [[label:fieldops::resource.complexes.tabs.to_review]] tab: select sites and confirm they are not sports sites. A dialog first adds up what they hold (fields, poles, electrical boards, open requests, open work orders); nothing is deleted. They are hidden in LightAtlas, the decision is recorded (who and when) and they leave the tab. Showing them again later brings everything back.

### [[action:fieldops::resource.complexes.actions.confirm_sports]] {#action-complex-confirmSportsSiteRow}

In the [[label:fieldops::resource.complexes.tabs.to_review]] tab, on the row of a site (icon button): confirms that this site is a sports site. It stays shown in LightAtlas; the decision is recorded (who and when) and it leaves the tab.

### [[action:fieldops::resource.complexes.actions.confirm_not_sports]] {#action-complex-confirmNotSportsSiteRow}

In the [[label:fieldops::resource.complexes.tabs.to_review]] tab, on the row of a site (icon button): confirms that this site is not a sports site. A dialog first shows what it holds (fields, poles, electrical boards, open requests, open work orders); nothing is deleted. It is hidden in LightAtlas, the decision is recorded (who and when) and it leaves the tab. Showing it again later brings everything back.

### [[action:fieldops::resource.complexes.actions.show]] {#action-complex-showInLightAtlas_bulk}

Select sites in the list and show them again in LightAtlas, unchanged.

### [[action:filament-actions::restore.single.label]] {#action-complex-restore}

Brings back a deleted site.

### [[action:filament-actions::restore.multiple.label]] {#action-complex-restore_bulk}

Brings back the selected deleted sites.

### [[action:fieldops::resource.terrains.actions.create]] {#action-complex-terrains-createTerrain}

In the fields tab: opens a new field with this site already filled in.

### [[action:filament-actions::edit.single.label]] {#action-complex-terrains-edit}

In the fields tab: change a field's name, type and position without leaving the site.

### [[action:fieldops::resource.terrains.actions.archive]] {#action-complex-terrains-archive}

In the fields tab: marks an active field as archived without deleting it or breaking its history. Archived fields are hidden from the default list until you switch the [[label:fieldops::resource.terrains.filters.archived]] filter.

### [[action:fieldops::resource.terrains.actions.restore_archive]] {#action-complex-terrains-restoreArchive}

In the fields tab: brings an archived field back to active status.

### [[action:filament-actions::delete.single.label]] {#action-complex-terrains-delete}

In the fields tab: moves the field to the bin, after you confirm.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-complex-electrical-boards-createElectricalBoard}

In the electrical boards tab: creates a new electrical board linked to this site.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-complex-electrical-boards-attach}

In the electrical boards tab: links an existing board to this site. Search it by its location description.

### [[action:filament-actions::detach.single.label]] {#action-complex-electrical-boards-detach}

In the electrical boards tab: removes the link. The board itself stays.

## Fields {#terrains}

A field belongs to one site. Its page has a map and the tabs [[label:fieldops::resource.structures.navigation]] and [[label:fieldops::resource.electrical_boards.navigation]]. Fields that are no longer in use can be archived (keeping their outline versions, linked poles and history) instead of deleted; the list shows active fields by default and includes the [[label:fieldops::resource.terrains.filters.archived]] filter. An archived field no longer accepts new requests or work orders: they are refused, while the ones it already has stay as they are. Its [maintenance plans](#maintenance-plans) create nothing until you restore it. After that, a plan that missed one or more cycles creates a single work order dated today; a plan that did not miss any creates its work order ahead of time, with the future visit date.

### [[action:filament-actions::create.single.label?label=fieldops::resource.terrains.model_label]] {#action-terrain-create}

Enter the [[label:fieldops::resource.terrains.fields.name]] and the [[label:fieldops::resource.terrains.fields.complex]] (filled in when you start from a site), and optionally the [[label:fieldops::resource.terrains.fields.terrain_type]], the map position and media.

### [[action:filament-actions::view.single.label]] {#action-terrain-view}

Opens the field with its map and its tabs.

### [[action:filament-actions::edit.single.label]] {#action-terrain-edit}

Change the field's details.

### [[action:fieldops::resource.terrains.actions.archive]] {#action-terrain-archive}

Marks an active field as archived after you confirm. It is hidden from default lists, site field counts and the client portal while preserving its poles, frames and outline history.

### [[action:fieldops::resource.terrains.actions.restore_archive]] {#action-terrain-restoreArchive}

Brings an archived field back to active status after you confirm. A maintenance plan on it that came due while it was archived creates one work order, already overdue, the next time due plans are run.

### [[action:filament-actions::delete.single.label]] {#action-terrain-delete}

On the edit page: moves the field to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-terrain-delete_bulk}

Moves the selected fields to the bin.

### [[action:filament-actions::restore.single.label]] {#action-terrain-restore}

Brings back a deleted field.

### [[action:filament-actions::restore.multiple.label]] {#action-terrain-restore_bulk}

Brings back the selected deleted fields.

### [[action:fieldops::resource.structures.actions.create]] {#action-terrain-structures-createStructure}

In the poles tab: opens a new pole on this field.

### [[action:filament-actions::detach.single.label]] {#action-terrain-structures-detach}

In the poles tab: removes the link between the pole and this field. The pole itself stays, even if this was its only field.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-terrain-electrical-boards-createElectricalBoard}

In the electrical boards tab: creates a new electrical board linked to this field.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-terrain-electrical-boards-attach}

In the electrical boards tab: links an existing board to this field.

### [[action:filament-actions::detach.single.label]] {#action-terrain-electrical-boards-detach}

In the electrical boards tab: removes the link. The board itself stays.

## Poles {#structures}

A pole belongs to one site, receives an automatic read-only [[label:fieldops::resource.structures.fields.code]] (`P1`, `P2`, `P3`…) that is never reused, and can be linked to zero, one or more fields of that site; when you link another field, only fields of that site are offered. Its [[label:fieldops::resource.structures.fields.height]] is entered and shown in metres (3–80 m). Its page has the tabs [[label:fieldops::resource.terrains.navigation]], [[label:fieldops::resource.luminaire_frames.navigation]] and [[label:fieldops::resource.electrical_boards.navigation]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.structures.model_label]] {#action-structure-create}

Choose the [[label:fieldops::resource.structures.fields.structure_type]] and the fields (filled in when you start from a field), then the height, the access and protection details, the map position and media. If another pole of the same site stands within 10 metres of the position you chose (the default distance), you are warned first: open the existing one, link your fields to it, or create the new one anyway.

### [[action:filament-actions::view.single.label]] {#action-structure-view}

Opens the pole with its map and its tabs.

### [[action:filament-actions::edit.single.label]] {#action-structure-edit}

Change the pole's details.

### [[action:filament-actions::delete.single.label]] {#action-structure-delete}

On the edit page: moves the pole to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-structure-delete_bulk}

Moves the selected poles to the bin.

### [[action:filament-actions::restore.single.label]] {#action-structure-restore}

Brings back a deleted pole.

### [[action:filament-actions::restore.multiple.label]] {#action-structure-restore_bulk}

Brings back the selected deleted poles.

### [[action:fieldops::resource.terrains.actions.attach]] {#action-structure-attachTerrain}

At the top of the pole page: links one more field of the same site to the pole.

### [[action:fieldops::resource.terrains.actions.attach]] {#action-structure-terrains-attach}

The same, from the fields tab. In that tab you can also unlink a field, but not the pole's last one.

### [[action:fieldops::resource.luminaire_frames.actions.create]] {#action-structure-luminaire-frames-createLuminaireFrame}

In the frames tab: opens a new frame on this pole. A pole can hold as many frames as needed, ordered by [[label:fieldops::resource.luminaire_frames.fields.sort_order]].

### [[action:filament-actions::attach.single.label]] {#action-structure-luminaire-frames-attach}

In the frames tab: links an existing frame to this pole, with no maximum per pole.

### [[action:filament-actions::detach.single.label]] {#action-structure-luminaire-frames-detach}

In the frames tab: removes the link. The frame itself stays.

### [[action:fieldops::resource.electrical_boards.actions.create]] {#action-structure-electrical-boards-createElectricalBoard}

In the electrical boards tab: creates a new electrical board linked to this pole.

### [[action:fieldops::resource.electrical_boards.actions.attach]] {#action-structure-electrical-boards-attach}

In the electrical boards tab: links an existing board to this pole.

### [[action:filament-actions::detach.single.label]] {#action-structure-electrical-boards-detach}

In the electrical boards tab: removes the link. The board itself stays.

## Frames {#luminaire-frames}

A frame is the support that holds the luminaires on a pole. Its page shows the frame with the luminaires on their positions and the tab [[label:fieldops::resource.luminaires.navigation]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaire_frames.model_label]] {#action-luminaire-frame-create}

Pick the [[label:fieldops::resource.luminaire_frames.fields.frame_type]] from the gallery, then the site and [[label:fieldops::resource.luminaire_frames.fields.structures]] (filled in when you start from a pole). Optionally choose the [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] (must belong to at least one of the frame's poles) and [[label:fieldops::resource.luminaire_frames.fields.sort_order]].

### [[action:filament-actions::view.single.label]] {#action-luminaire-frame-view}

Opens the frame with its luminaires.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-edit}

Change the frame's details, including its [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] and [[label:fieldops::resource.luminaire_frames.fields.sort_order]]. Removing a pole that provided the selected field clears the invalid field automatically.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-frame-delete}

On the edit page: moves the frame to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-frame-delete_bulk}

Moves the selected frames to the bin.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-frame-restore}

Brings back a deleted frame.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-frame-restore_bulk}

Brings back the selected deleted frames.

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaires.model_label]] {#action-luminaire-frame-luminaires-create}

In the luminaires tab: adds a luminaire to this frame. Choose the [[label:fieldops::resource.luminaires.fields.luminaire_type]] and a free [[label:fieldops::resource.luminaires.fields.frame_position]]; the subgroup follows from the type, and a serial number is made for you when you leave it empty.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-luminaires-edit}

In the luminaires tab: change a luminaire's details. Clear the serial number to get a new one.

### [[action:fieldops::resource.luminaires.actions.remove]] {#action-luminaire-frame-luminaires-removeLuminaire}

In the luminaires tab: the same as [retiring a luminaire](#action-luminaire-removeLuminaire) from its own page.

## Luminaires {#luminaires}

A luminaire always sits on a position of a frame, and one position holds one current luminaire. Its page shows its details, photos and maintenance history.

### [[action:filament-actions::create.single.label?label=fieldops::resource.luminaires.model_label]] {#action-luminaire-create}

Pick the [[label:fieldops::resource.luminaires.fields.luminaire_type]] from the gallery, then the site, field, pole and frame, and the position. Optionally set a [[label:fieldops::resource.luminaires.fields.terrain_override]] when this position lights a different field of the pole than the frame's [[label:fieldops::resource.luminaire_frames.fields.default_terrain]] (stored on the position so it survives replacements).

### [[action:filament-actions::view.single.label]] {#action-luminaire-view}

Opens the luminaire.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-edit}

Change the luminaire's details, including its [[label:fieldops::resource.luminaires.fields.terrain_override]]. On this page its type and subgroup cannot be changed: to fit another type, [replace](#action-luminaire-replaceLuminaire) the luminaire.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-restore}

Brings back a deleted luminaire.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-restore_bulk}

Brings back the selected deleted luminaires.

### [[action:fieldops::resource.luminaires.actions.open_in_frame]] {#action-luminaire-openFrame}

Opens the luminaire's frame with this luminaire highlighted.

### [[action:fieldops::resource.luminaires.actions.schedule_maintenance]] {#action-luminaire-scheduleMaintenance}

For a current luminaire: opens a new [work order](#work-orders) for it. The client is not told by itself; you can send the [visit notice](#visit-notice) yourself once the work order has a date in the future.

### [[action:fieldops::resource.luminaires.actions.replace]] {#action-luminaire-replaceLuminaire}

For a current luminaire. Enter the new type and its serial number (unique), the maintenance date and the reason; the technician, root cause, solution and notes are optional. In one step the old luminaire is retired, the new one takes its place on the same position, and a replacement record links the two in the maintenance history. You land on the new luminaire. If someone changed that position in the meantime, nothing is saved and you are asked to try again.

### [[action:fieldops::resource.luminaires.actions.remove]] {#action-luminaire-removeLuminaire}

For a current luminaire. Enter the maintenance date and the reason (the root cause and notes are optional). The luminaire is retired, a removal record is added to the maintenance history, and its position on the frame stays empty. You land on the frame.

## Electrical boards {#electrical-boards}

An electrical board is created and linked from the electrical boards tab of a site, a field or a pole; one board can be linked to several of them. Its page shows where it is used and its maintenance history.

### [[action:filament-actions::view.single.label]] {#action-electrical-board-view}

Opens the board with the places it is used.

### [[action:filament-actions::edit.single.label]] {#action-electrical-board-edit}

Change the board's details.

### [[action:filament-actions::delete.single.label]] {#action-electrical-board-delete}

On the edit page: moves the board to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-electrical-board-delete_bulk}

Moves the selected boards to the bin.

### [[action:filament-actions::restore.single.label]] {#action-electrical-board-restore}

Brings back a deleted board.

### [[action:filament-actions::restore.multiple.label]] {#action-electrical-board-restore_bulk}

Brings back the selected deleted boards.

### [[action:fieldops::resource.electrical_boards.actions.schedule_maintenance]] {#action-electrical-board-scheduleMaintenance}

Opens a new [work order](#work-orders) for this board. The client is not told by itself; you can send the [visit notice](#visit-notice) yourself once the work order has a date in the future.

## Requests {#service-requests}

Clients report a problem with a luminaire, an electrical board, a pole or a field through the client portal. A field that is archived cannot be reported. The portal is not live yet, so requests only appear here once it is. Every report becomes a request with the status [[label:fieldops::resource.maintenance_requests.status.received]], and all active admins and super admins get a notice by email and in the panel.

You find them in [[nav:navigation.groups.field_operations > fieldops::resource.maintenance_requests.navigation_label]], newest first. The figures above the list cover the last 30 days: requests received, the average time to a first response, to an assigned work order, to resolution and to the client's confirmation, and the share of requests that were reopened. [[label:fieldops::resource.maintenance_requests.widget.open_alerts]] counts every open alert, whatever its age.

A request page shows the [[label:fieldops::resource.maintenance_requests.sections.context]] (client, equipment, category, impact and description), the [[label:fieldops::resource.maintenance_requests.sections.public_conversation]] the client sees, your [[label:fieldops::resource.maintenance_requests.sections.internal_notes]] and the [[label:fieldops::resource.maintenance_requests.sections.attachments]].

The client follows the request in the portal: they can add messages and attachments, confirm a [[label:fieldops::resource.maintenance_requests.status.resolved]] request (it becomes [[label:fieldops::resource.maintenance_requests.status.closed]]), or reopen it (it becomes [[label:fieldops::resource.maintenance_requests.status.reopened]] and loses its link to the old work order).

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-request-view}

Opens the request with its conversation and the buttons below.

### [[action:fieldops::resource.maintenance_requests.actions.respond]] {#action-fo-maintenance-request-respond}

Answer the client, leave a note for colleagues, or change the status. The first time you use it (or convert the request), the request counts as acknowledged, which is what the first-response figure measures.

- A [[label:fieldops::resource.maintenance_requests.form.public_response]] is added to the public conversation, and the client is notified.
- An [[label:fieldops::resource.maintenance_requests.form.internal_note]] stays inside the panel; nobody is notified.
- By hand you can only move a request from [[label:fieldops::resource.maintenance_requests.status.received]] to [[label:fieldops::resource.maintenance_requests.status.in_review]], [[label:fieldops::resource.maintenance_requests.status.rejected]] or [[label:fieldops::resource.maintenance_requests.status.duplicate]], and from [[label:fieldops::resource.maintenance_requests.status.in_review]] or [[label:fieldops::resource.maintenance_requests.status.reopened]] to [[label:fieldops::resource.maintenance_requests.status.rejected]] or [[label:fieldops::resource.maintenance_requests.status.duplicate]]. Other statuses follow the work order, and any other change is refused.

### [[action:fieldops::resource.maintenance_requests.actions.convert]] {#action-fo-maintenance-request-convert}

Turns the request into a work order on the same equipment, after you confirm. It works for requests that are [[label:fieldops::resource.maintenance_requests.status.received]], [[label:fieldops::resource.maintenance_requests.status.in_review]] or [[label:fieldops::resource.maintenance_requests.status.reopened]]; for other statuses it is refused.

The work order is an emergency with high priority when the client reported an emergency impact, otherwise corrective with medium priority, and it takes the client's description. The request becomes [[label:fieldops::resource.maintenance_requests.status.planned]] and a system message in the public conversation tells the client a work order was created. You land on the work order's edit page to [assign a technician and the dates](#action-fo-maintenance-work-order-edit). The conversion is refused when the field of the request was archived in the meantime. The client is not told about the visit by itself: once the work order has a date in the future you can [notify the client](#action-fo-maintenance-work-order-notifyClient).

### [[action:fieldops::resource.maintenance_requests.actions.open_work_order]] {#action-fo-maintenance-request-openWorkOrder}

Shown once the request has a work order: opens it.

### [[action:fieldops::resource.maintenance_requests.actions.cancel]] {#action-fo-maintenance-request-cancel}

For requests that are [[label:fieldops::resource.maintenance_requests.status.received]], [[label:fieldops::resource.maintenance_requests.status.in_review]] or [[label:fieldops::resource.maintenance_requests.status.reopened]]. A [[label:fieldops::resource.maintenance_requests.form.cancellation_reason]] is required: it is added to the public conversation and the client is notified. The request becomes [[label:fieldops::resource.maintenance_requests.status.cancelled]].

## Work orders {#work-orders}

A work order is a job on one luminaire, electrical board, pole or field. You find them in [[nav:navigation.groups.field_operations > fieldops::resource.work_orders.navigation]]. The list has no create button: a work order starts from a request ([[action:fieldops::resource.maintenance_requests.actions.convert]]) or from the equipment ([schedule maintenance on a luminaire](#action-luminaire-scheduleMaintenance) or [on an electrical board](#action-electrical-board-scheduleMaintenance)). When you create one you can make it recurring; that creates a [maintenance plan](#maintenance-plans). Work orders on a pole or on a whole field are created in the field app, not in this panel; they appear in this list like the others.

A work order goes through these statuses: [[label:fieldops::resource.work_orders.status.planned]] → [[label:fieldops::resource.work_orders.status.assigned]] → [[label:fieldops::resource.work_orders.status.in_progress]] → [[label:fieldops::resource.work_orders.status.awaiting_validation]] → [[label:fieldops::resource.work_orders.status.completed]], or [[label:fieldops::resource.work_orders.status.cancelled]]. The technician starts and submits it in [My work orders](#my-work-orders); the office checks the result and closes it. If the work order came from a client request, the request follows: it becomes [[label:fieldops::resource.maintenance_requests.status.in_progress]] when the technician starts.

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-work-order-view}

Opens the work order: its context, planning, the technician's report and the timeline of every step.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-work-order-edit}

Available while the work order is [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] or [[label:fieldops::resource.work_orders.status.awaiting_validation]].

- While it is planned or assigned you edit the planning: type, priority, [[label:fieldops::resource.work_orders.fields.assignee]], [[label:fieldops::resource.work_orders.fields.scheduled_for]], [[label:fieldops::resource.work_orders.fields.due_at]], the problem and the [[label:fieldops::resource.work_orders.fields.instructions]]. With a technician it becomes [[label:fieldops::resource.work_orders.status.assigned]], without one [[label:fieldops::resource.work_orders.status.planned]]. When you assign or change the technician, the new technician is notified, and so is the previous one. Changing the date does not tell the client; send a [visit notice](#visit-notice) yourself when you want to.
- While it awaits validation the planning is locked and you can correct the technician's report (root cause, solution applied, notes and tasks) before you close it.

### [[action:fieldops::resource.work_orders.actions.open_equipment]] {#action-fo-maintenance-work-order-openEquipment}

Opens the luminaire, electrical board, pole or field the work order is about.

### [[action:fieldops::resource.work_orders.actions.view_record]] {#action-fo-maintenance-work-order-viewMaintenanceRecord}

Shown once the work order is closed: opens the [maintenance record](#maintenance-records) it produced.

### [[action:fieldops::resource.work_orders.actions.notify_client]] {#action-fo-maintenance-work-order-notifyClient}

Sends the client's contacts a [visit notice](#visit-notice) with the date of the visit. You can add a [[label:fieldops::resource.work_orders.fields.notice_message]] of your own. Admins use it in this panel; project managers of the client use it in the field app. It is shown only while the work order is [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] or [[label:fieldops::resource.work_orders.status.in_progress]] and its date is in the future. A message appears afterwards: how many contacts were told, or why nobody could be.

### [[action:fieldops::resource.work_orders.actions.validate]] {#action-fo-maintenance-work-order-validateAndClose}

For a work order [[label:fieldops::resource.work_orders.status.awaiting_validation]]. After you confirm, it becomes [[label:fieldops::resource.work_orders.status.completed]] and a maintenance record is added to the equipment's history. The person who assigned the work order is notified. A linked client request becomes [[label:fieldops::resource.maintenance_requests.status.resolved]]: the solution (or, without one, the completion notes) is shown to the client as the answer, and the client is notified.

### [[action:fieldops::resource.work_orders.actions.return_for_correction]] {#action-fo-maintenance-work-order-returnForCorrection}

For a work order [[label:fieldops::resource.work_orders.status.awaiting_validation]] that is not right yet. Give a [[label:fieldops::resource.work_orders.fields.return_reason]]; the work order goes back to [[label:fieldops::resource.work_orders.status.in_progress]] and the technician is notified with your reason.

### [[action:fieldops::resource.work_orders.actions.override]] {#action-fo-maintenance-work-order-overrideAndClose}

For exceptional cases only: closes a work order that is [[label:fieldops::resource.work_orders.status.planned]], [[label:fieldops::resource.work_orders.status.assigned]] or [[label:fieldops::resource.work_orders.status.in_progress]] without waiting for the technician. An [[label:fieldops::resource.work_orders.fields.override_reason]] is required and is kept on the maintenance record. Everything else happens as with [[action:fieldops::resource.work_orders.actions.validate]], including resolving a linked request.

### [[action:fieldops::resource.work_orders.actions.cancel]] {#action-fo-maintenance-work-order-cancel}

For any work order that is not completed or already cancelled. The dialog has two texts. The [[label:fieldops::resource.work_orders.fields.cancellation_reason]] is required and only the office sees it: it stays on the work order and in the internal notes of the request, and the person who assigned the work order is notified. The [[label:fieldops::resource.work_orders.fields.cancellation_client_message]] is optional and appears only when the work order came from a client request: the request becomes [[label:fieldops::resource.maintenance_requests.status.rejected]], this message is the answer the client sees and the client is notified with it. If you leave it empty, the client receives a neutral text in their own language (the language saved in their profile: Dutch, English, French or German; English for any other), never the internal reason.

## Work orders in the field app {#project-manager-field-app}

The field app (LightAtlas) works with the same work orders as this panel, through the API. What a person sees depends on the role:

- Admins and super admins see every work order.
- Project managers see the work orders of the clients assigned to them, or of every client when they have access to all clients, plus the ones assigned to them. A work order of another client is not shown and its page is refused. The same rule applies to the lists, the reports and the CSV export.
- Technicians and every other role (viewer, financial manager, HR manager) see only the work orders assigned to them.
- Clients never see work orders.

For the work orders of their clients, a project manager can:

- accept a request, which turns it into a work order, and answer it;
- create a work order on a luminaire, an electrical board, a pole or a field of those clients;
- plan a work order that is [[label:fieldops::resource.work_orders.status.planned]] or [[label:fieldops::resource.work_orders.status.assigned]]: change the technician, the date, the due date, the priority, the type and the texts. What they leave out stays as it is, and sending an empty technician removes the technician. Only employees that are active and have an active user can be chosen;
- return work that is [[label:fieldops::resource.work_orders.status.awaiting_validation]] for correction, as with [[action:fieldops::resource.work_orders.actions.return_for_correction]], and validate or close it;
- tell the client about the visit with [[action:fieldops::resource.work_orders.actions.notify_client]], see the [visit notice](#visit-notice).

A project manager who is only the assignee of another client's work order can see it and carry it out, but cannot plan or return it. Dates are Brussels time.

## Visit notice for the client {#visit-notice}

The system never tells the client about a visit by itself: not when a work order is created, converted from a request or generated by a plan, and not when its date changes. An admin or a project manager sends the notice by hand, with [[action:fieldops::resource.work_orders.actions.notify_client]] on the work order, in this panel (admins) or in the field app (admins and project managers of the client), and can add a message of their own, up to 1000 characters.

- Who is told: the contacts of the client. A contact is a user linked to the client with access to view it, active, with the client role; technicians assigned to the client are not contacts. They receive a notification and an email, in their own language, according to their notification preferences. A client without any active contact cannot be notified, and nothing is sent.
- What the notice shows: the site, the equipment, the date and your message, if you wrote one. It never shows the technician, the instructions or the problem description.
- The first notice announces the visit as planned. If the date changed since the last notice, the next one says the visit was moved and shows the previous and the new date. Sending it again for the same date repeats the planned notice, as a reminder.
- Only a work order that is planned, assigned or in progress, with a date in the future, can be announced. A visit whose date has already passed, and a work order that awaits validation, is completed or is cancelled, cannot.
- Every notice is kept in the timeline of the work order (who sent it and when), and the field app shows the latest one on the work order.

## Maintenance records {#maintenance-records}

A maintenance record is the permanent history of what was done on a piece of equipment: closing a work order, replacing or retiring a luminaire each add one. Records cannot be created, changed or deleted by hand. They are not in the menu; you reach them from a work order, from a luminaire or from an electrical board.

### [[action:filament-actions::view.single.label]] {#action-fo-maintenance-record-view}

Opens the record: the problem, cause, solution, notes and, for a replacement, the old and the new luminaire.

### [[action:fieldops::resource.luminaires.actions.back_to_luminaire]] {#action-fo-maintenance-record-openLuminaire}

On a record of a luminaire: opens that luminaire.

### [[action:fieldops::resource.luminaires.actions.back_to_luminaire]] {#action-fo-maintenance-record-backToLuminaire}

When you opened the list of records from a luminaire, this button takes you back to it.

## Maintenance plans {#maintenance-plans}

A maintenance plan repeats a work order on a schedule. Plans are made when you create a work order and choose a recurrence. You find them in [[nav:navigation.groups.field_operations > fieldops::resource.maintenance_plans.navigation]]; there is no create button. When a plan comes round, the next work order is created for you up to 14 days before the visit (configurable, and never more than one cycle ahead: a weekly plan creates it at most 7 days before), so you can plan it and tell the client in advance. If a plan has missed several cycles, you get one work order dated today, and the plan continues with its next cycle. A plan on an archived field is skipped until the field is restored.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-plan-edit}

Change the technician, the [[label:fieldops::resource.maintenance_plans.fields.next_due_at]], how often it repeats, the instructions, or switch the plan off with [[label:fieldops::resource.maintenance_plans.fields.active]].

## My work orders {#my-work-orders}

[[nav:navigation.groups.field_operations > fieldops::resource.work_orders.my_work_orders.navigation]] is the technician's screen; only users with the technician role see it. It lists your own work orders that are planned, assigned or in progress, sorted by due date.

### [[action:fieldops::resource.work_orders.my_work_orders.start]] {#action-my-work-orders-start}

For a planned or assigned work order, after you confirm: it becomes [[label:fieldops::resource.work_orders.status.in_progress]], and a linked client request does too. You can only start your own work orders.

### [[action:fieldops::resource.work_orders.my_work_orders.complete]] {#action-my-work-orders-complete}

For a work order in progress. Three steps:

1. **[[label:fieldops::resource.work_orders.sections.tasks_performed]]** — tick what you did; the list depends on whether it is a luminaire or an electrical board.
2. **[[label:fieldops::resource.work_orders.sections.review]]** — the root cause, the solution applied (required), notes and when you finished (not before you started).
3. **[[label:fieldops::resource.work_orders.my_work_orders.photos_step]]** — they are added to the equipment's photos, not to the work order.

The work order becomes [[label:fieldops::resource.work_orders.status.awaiting_validation]] and the person who assigned it is notified, so the office can [validate](#action-fo-maintenance-work-order-validateAndClose) it or [return it](#action-fo-maintenance-work-order-returnForCorrection).

## Catalogs {#catalogs}

The catalogs are the lists the rest of LightAtlas chooses from: the types of field, pole, frame and luminaire, maintenance types, and the access, protection and electrical board types. Only a super admin sees them; they sit behind one item, [[nav:navigation.groups.field_operations > fieldops::resource.catalogs.navigation]]; open it to see the catalogs listed below it.

They all work the same way: add an entry with the button at the top of the list, change it with the edit button on its row, and delete it from its edit page or by selecting rows. Deleting moves most entries to the bin, where they stay visible in the list and can be restored. Luminaire types and luminaire subgroups are the exception: they are deleted permanently, and only when nothing uses them anymore.

## [[label:fieldops::resource.catalogs.terrain_types]] {#catalog-terrain-types}

The kinds of field (football, tennis, …). Each has a [[label:fieldops::resource.catalogs.fields.type]], a [[label:fieldops::resource.catalogs.fields.pin_color]], the marker shown for it on the maps, and optional [[label:fieldops::resource.catalogs.fields.default_length_m]] and [[label:fieldops::resource.catalogs.fields.default_width_m]] used as initial outline dimensions for rectangular sports.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.terrain_types]] {#action-terrain-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-terrain-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-terrain-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-terrain-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-terrain-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-terrain-type-restore_bulk}

Brings back the selected deleted entries.

## [[label:fieldops::resource.catalogs.structure_types]] {#catalog-structure-types}

The kinds of pole. Each has a [[label:fieldops::resource.catalogs.fields.name]], a [[label:fieldops::resource.catalogs.fields.pin_color]] and its marker on the maps (conical mast, lattice mast, hinged mast or roof mount).

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.structure_types]] {#action-structure-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-structure-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-structure-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-structure-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-structure-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-structure-type-restore_bulk}

Brings back the selected deleted entries.

## [[label:fieldops::resource.catalogs.maintenance_types]] {#catalog-maintenance-types}

The types a work order can have. Next to the [[label:fieldops::resource.catalogs.fields.name]], the built-in types carry a [[label:fieldops::resource.catalogs.fields.code]] (preventive, corrective, emergency, replacement); leave it empty for a type of your own.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.maintenance_types]] {#action-fo-maintenance-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-fo-maintenance-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-fo-maintenance-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-fo-maintenance-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-fo-maintenance-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-fo-maintenance-type-restore_bulk}

Brings back the selected deleted entries.

## [[label:fieldops::resource.catalogs.frame_types]] {#catalog-frame-types}

The frame models, each with a [[label:fieldops::resource.catalogs.fields.name]] and an [[label:fieldops::resource.catalogs.fields.image]] that you upload or draw. The list shows how many frames use each model.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.frame_types]] {#action-luminaire-frame-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-frame-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-frame-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-frame-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-luminaire-frame-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-luminaire-frame-type-restore_bulk}

Brings back the selected deleted entries.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-frame-type-markVerified}

For an [[label:fieldops::resource.catalogs.unverified]] entry: see [Verifying AI-suggested entries](#ai-verification).

## [[label:fieldops::resource.catalogs.luminaire_subgroups]] {#catalog-luminaire-subgroups}

The groups luminaire types belong to, by [[label:fieldops::resource.catalogs.fields.group_name]] and [[label:fieldops::resource.catalogs.fields.brand]].

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.luminaire_subgroups]] {#action-luminaire-subgroup-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-subgroup-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-subgroup-delete}

On the edit page: deletes the entry permanently, after you confirm. While luminaires or types still use it, the database refuses and you see an error, so check first that nothing uses it.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-subgroup-delete_bulk}

Deletes the selected entries permanently; entries still in use are skipped and you are told how many.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-subgroup-markVerified}

For an [[label:fieldops::resource.catalogs.unverified]] entry: see [Verifying AI-suggested entries](#ai-verification).

## [[label:fieldops::resource.catalogs.luminaire_types]] {#catalog-luminaire-types}

The luminaire models: [[label:fieldops::resource.catalogs.fields.name]], [[label:fieldops::resource.catalogs.fields.product_family]], [[label:fieldops::resource.catalogs.fields.model_reference]], [[label:fieldops::resource.catalogs.fields.subgroup]], a picture and its typical use. The list shows how many luminaires use each model.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.luminaire_types]] {#action-luminaire-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-luminaire-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-luminaire-type-delete}

On the edit page: deletes the entry permanently, after you confirm. While luminaires or types still use it, the database refuses and you see an error, so check first that nothing uses it.

### [[action:filament-actions::delete.multiple.label]] {#action-luminaire-type-delete_bulk}

Deletes the selected entries permanently; entries still in use are skipped and you are told how many.

### [[action:fieldops::resource.catalogs.mark_verified]] {#action-luminaire-type-markVerified}

For an [[label:fieldops::resource.catalogs.unverified]] entry: see [Verifying AI-suggested entries](#ai-verification).

## [[label:fieldops::resource.catalogs.access_types]] {#catalog-access-types}

How a pole can be reached. Only a [[label:fieldops::resource.catalogs.fields.name]]: type it in your own language and it is translated into the other languages automatically, shortly after you save.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.access_types]] {#action-access-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-access-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-access-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-access-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-access-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-access-type-restore_bulk}

Brings back the selected deleted entries.

## [[label:fieldops::resource.catalogs.safety_types]] {#catalog-safety-types}

The protections a pole can have. Only a [[label:fieldops::resource.catalogs.fields.name]], translated into the other languages automatically, shortly after you save.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.safety_types]] {#action-safety-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-safety-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-safety-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-safety-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-safety-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-safety-type-restore_bulk}

Brings back the selected deleted entries.

## [[label:fieldops::resource.catalogs.electrical_board_types]] {#catalog-electrical-board-types}

The kinds of electrical board. Only a [[label:fieldops::resource.catalogs.fields.name]], translated into the other languages automatically, shortly after you save.

### [[action:filament-actions::create.single.label?label=fieldops::resource.catalogs.electrical_board_types]] {#action-electrical-board-type-create}

Adds a new entry.

### [[action:filament-actions::edit.single.label]] {#action-electrical-board-type-edit}

Change the entry.

### [[action:filament-actions::delete.single.label]] {#action-electrical-board-type-delete}

On the edit page: moves the entry to the bin, after you confirm.

### [[action:filament-actions::delete.multiple.label]] {#action-electrical-board-type-delete_bulk}

Moves the selected entries to the bin.

### [[action:filament-actions::restore.single.label]] {#action-electrical-board-type-restore}

Brings back a deleted entry.

### [[action:filament-actions::restore.multiple.label]] {#action-electrical-board-type-restore_bulk}

Brings back the selected deleted entries.

## Verifying AI-suggested entries {#ai-verification}

When someone identifies a luminaire with the AI photo recognition in the field app and it suggests a model that is not in the catalog yet, they can add it on the spot. That creates a luminaire type (and, for a new brand, a luminaire subgroup named LED) marked [[label:fieldops::resource.catalogs.source_ai_suggestion]]. Frame types created by the AI are marked [[label:fieldops::resource.catalogs.source_ai_generated]]. Only users allowed to use the AI tools can do this.

These entries can be used right away. Until a super admin checks them, the [[label:fieldops::resource.catalogs.fields.verified_by]] column shows [[label:fieldops::resource.catalogs.unverified]] in amber, in [[label:fieldops::resource.catalogs.luminaire_types]], [[label:fieldops::resource.catalogs.luminaire_subgroups]] and [[label:fieldops::resource.catalogs.frame_types]].

To check one: open it with [[action:filament-actions::edit.single.label]] and correct the name or details if needed, then use [[action:fieldops::resource.catalogs.mark_verified]] on its row. It records that you checked the entry and removes the amber [[label:fieldops::resource.catalogs.unverified]] mark; nothing else changes. A luminaire type and its subgroup are verified separately. A duplicate of an existing model can only be deleted once no luminaire uses it.
