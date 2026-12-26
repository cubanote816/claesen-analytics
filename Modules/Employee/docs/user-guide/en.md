---
module: Employee
title: Employees
navigation_label: Employees
locale: en
summary: How employee records come from the ERP, what you can change here, how to read an employee's hours, and how the AI performance analysis works.
filament: Modules/Cafca/Filament
---
## Overview {#overview}

The employee screens show the people of the company as they are known in the ERP (Cafca): their details, their worked hours and, for admins, an AI analysis of their performance. You find them in [[nav:navigation.groups.workforce_performance > employees/resource.navigation_label]]. The same group also has two overviews of worked hours: the hours dashboard and the hours per project.

## Who can do what {#access}

- Every user of the admin panel except the technician role opens these screens and this guide.
- Anyone who opens the list can [synchronise it with the ERP](#action-employee-sync).
- Only admins and super admins can change an employee's contact details, open the AI performance tab and start an AI analysis.

## Where the data comes from {#erp}

Employees are not created or deleted here: they come from the ERP. Every night (at 02:00 and again at 04:00) the employee list is synchronised with the ERP, and you can also [synchronise it yourself](#action-employee-sync).

The synchronisation copies the name, function, email, mobile number, address, dates and whether the employee is active, for every employee changed in the ERP since the last run. Here you can add an email, a mobile number, notes and a profile photo; the name and function always follow the ERP. When an employee is changed in the ERP for any reason, the next synchronisation replaces the email and mobile number here with the ERP values, even if only another field changed. Notes are never touched by the synchronisation.

## The employee list {#employees}

### [[action:employees/resource.actions.sync.label]] {#action-employee-sync}

Fetches the latest changes from the ERP right away, without asking first, and tells you how many employees were created and updated.

### [[action:filament-actions::view.single.label]] {#action-employee-view}

Opens the employee. The tabs at the top lead to the details, the edit form, the AI performance and the hours.

## An employee {#employee}

### [[action:employees/resource.actions.view_hours.label]] {#action-employee-view_hours}

Opens the [hours](#hours) of this employee.

### [[action:employees/resource.actions.analyze.label]] {#action-employee-analyze}

Admins only. After you confirm, the AI analyses the employee's recent work and updates the AI performance tab. The page waits until the analysis is done, which can take a moment.

### [[action:employees/resource.actions.edit.label]] {#action-employee-edit}

Opens the edit form.

## Editing an employee {#edit}

Admins only. You can change the email, the mobile number, the notes and the profile photo (see [where the data comes from](#erp)).

### [[action:employees/resource.actions.save.label]] {#action-employee-save}

Saves your changes.

### [[action:employees/resource.actions.cancel.label]] {#action-employee-cancel}

Leaves the form without saving.

### [[action:filament-actions::delete.single.label]] {#action-employee-delete}

Not available: employees cannot be deleted here, because they come from the ERP. When the ERP marks an employee as inactive, the synchronisation does the same here.

## AI performance {#ai-performance}

Admins only. This tab shows the latest AI analysis of the employee and when it was made.

### [[action:employees/resource.actions.refresh_ai.label]] {#action-employee-refreshAi}

After you confirm, the profile is recalculated right away. It can be refreshed once every 24 hours; earlier, you are told the limit was reached. A result calculated in the last 7 days may be reused.

### [[action:employees/resource.actions.download_pdf.label]] {#action-employee-downloadPdf}

Downloads a PDF report with the employee's position in the team, percentile, burnout risk and hours per project for this week and month.

## Hours {#hours}

The hours tab shows the employee's worked hours for one month, week by week, with the trend of the year. Use the two buttons at the top, which show the name of the month they lead to, to move between months.

### Previous month {#action-employee-prev_month}

Shows the month before. The button shows that month's name.

### Next month {#action-employee-next_month}

Shows the month after. The button shows that month's name.
