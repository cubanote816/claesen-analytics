---
module: Safety
title: Safety
navigation_label: Safety
locale: en
summary: How safety checklists are set up, how site inspections and incident reports come in from the Safety app, and what happens with their PDF reports.
---
## Overview {#overview}

The Safety module keeps the safety checks on the job sites. Project managers fill them in on site with the Safety app on their phone; the admin panel is where the checklists are prepared and where the results are followed up.

You find the module in [[nav:navigation.groups.safety_vca > safety::inspections.navigation]] and [[nav:navigation.groups.safety_vca > safety::checklists.navigation]].

The short version: [prepare a checklist](#action-checklist-create), project managers use it in the app, and every result shows up under [[label:safety::inspections.navigation]], and its [PDF report](#pdf-report) is made in the background.

## Who can do what {#access}

Every user of the admin panel can open these screens, except the technician role. This guide follows the same rule.

- An inspection's details, its PDF and its photos can only be opened by the person who submitted it and by a super admin.
- Only a super admin can [archive](#action-inspection-archive) and [restore](#action-inspection-restore) an inspection.
- Project managers do not use the admin panel: they work in the Safety app.

## The Safety app {#safety-app}

The Safety app is the phone app for project managers. In it they pick a project and a checklist, note who is present, and answer the questions. They only see their own inspections.

## Checklists {#checklists}

A checklist is the template a project manager fills in. It has a name, a [[label:safety::checklists.fields.type]] — [[label:safety::checklists.types.inspection]] or [[label:safety::checklists.types.incident]] — and can be switched on or off with [[label:safety::checklists.fields.is_active]]. The app only offers active checklists.

Each question has its text in Dutch and the answers it allows: [[label:safety::checklists.fields.allow_yes]], [[label:safety::checklists.fields.allow_no]] and [[label:safety::checklists.fields.allow_na]]. At least one answer must stay allowed. Drag questions to change their order.

When a checklist becomes active, the project managers and super admins get a notification that a new checklist is available.

### [[action:filament-actions::create.single.label?label=safety::checklists.model_label]] {#action-checklist-create}

Enter the name and type, then add the questions with [[action:safety::checklists.actions.add_question]] and choose the allowed answers for each.

### [[action:filament-actions::edit.single.label]] {#action-checklist-edit}

Change the name, type, active switch or questions of a checklist.

### [[action:filament-panels::resources/pages/edit-record.form.actions.save.label]] {#action-checklist-save}

At the top of the edit page: stores your changes to the checklist.

### [[action:filament-actions::delete.single.label]] {#action-checklist-delete}

On the edit page: removes the checklist. A checklist that inspections already use cannot be removed; to stop offering it, switch [[label:safety::checklists.fields.is_active]] off instead.

### [[action:filament-actions::delete.multiple.label]] {#action-checklist-delete_bulk}

Select checklists in the list and delete them together.

## Inspections {#inspections}

[[label:safety::inspections.navigation]] lists every inspection and incident report sent from the Safety app, newest first. Each one records the project, the checklist, who filled it in, who was present (or, for an incident, who was involved) and an answer per question: OK, NOK or N/A, with an optional remark and photo.

The [[label:safety::inspections.columns.project]] column shows the project name from CAFCA with its project code underneath; when the project is not known in CAFCA, only the code is shown. Search on either the name or the code.

There is no score. An inspection with at least one NOK answer has defects; filter on them to find them quickly. The list also shows short statistics for the last weeks.

### The 30-day rule {#compliance}

Every active project should get an inspection at least every 30 days. An incident report also counts.

- Every morning, when at least one active project had no inspection in the last 30 days, the super admins get a notification with the number of those projects.
- Every Monday, when the reminder is set up, project managers who submitted no inspection in the last 30 days get an email reminder. Accounts younger than seven days are left out.

### The PDF report {#pdf-report}

After an inspection is submitted, its PDF report is made in the background, in Dutch, and emailed once to the configured recipients. The report and the email show the project name with its project code; the email subject keeps the code.

### [[action:filament-actions::view.single.label]] {#action-inspection-view}

Opens the inspection with all its answers, remarks and photos. Only for the person who submitted it and for super admins.

### [[action:safety::inspections.actions.download_pdf]] {#action-inspection-download_pdf}

Opens the PDF report in a new tab. Shown once a report has been made.

### [[action:safety::inspections.actions.regenerate_pdf]] {#action-inspection-regenerate_pdf}

Makes the PDF report again, for example after a problem while it was created. A report that is already marked as emailed is not emailed again. Not shown for archived inspections.

### [[action:safety::inspections.actions.correct_date]] {#action-inspection-correct_date}

Super admins only. Corrects the date of an inspection that was carried out earlier than it was submitted, for example on paper or without a connection. The date shown is normally the moment the app sent the inspection.

- The new date can never be later than that submission and at most 3 months before it.
- A reason is required. Who changed the date, the old and new date and the reason are kept in the activity log for one year.
- A new PDF report is made with the corrected date. A report that was already emailed is not emailed again, and the previous PDF file is kept.
- The [30-day rule](#compliance) and its reminders use the corrected date, so moving a date back can make a project show up as overdue.

Not shown for archived inspections.

### [[action:safety::inspections.actions.archive]] {#action-inspection-archive}

Super admins only. Archives an inspection: its answers, photos and PDF are kept, but its PDF and photos can no longer be opened until it is restored. Archived inspections still count for the Monday reminder of the [30-day rule](#compliance).

### [[action:filament-actions::restore.single.label]] {#action-inspection-restore}

Super admins only. Brings an archived inspection back, with its PDF and photos.
