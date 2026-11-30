---
module: Intelligence
title: Intelligence and billing control
navigation_label: Intelligence
locale: en
summary: How the monthly billing control finds what still has to be invoiced or collected, how its alerts are handled, and how the Cafca data copy and the BI settings work.
---
## Overview {#overview}

The Intelligence module works on a copy of the Cafca data, the company's administration system. It never changes anything in Cafca: you act in Cafca yourself, and use these screens to see what needs attention.

You find the screens in [[label:navigation.groups.intelligence_hub]]:

- [[nav:navigation.groups.intelligence_hub > intelligence::billing.navigation_label]]: the monthly billing control.
- [[nav:navigation.groups.intelligence_hub > intelligence::mirror_sync.navigation_label]]: the copy of the Cafca data.
- [[nav:navigation.groups.intelligence_hub > intelligence::bi_config.navigation_label]]: names and thresholds.

The short version: once a month the [billing check](#billing-guardian) looks for projects that still need an invoice or a payment, you [handle each alert](#alert-workflow), and the month [can be closed](#month-close) when nothing important is left.

## Who can do what {#access}

| Screen | Who |
| --- | --- |
| [[label:intelligence::billing.navigation_label]] and the [project details](#project-detail) | Super admin, admin |
| [[label:intelligence::mirror_sync.navigation_label]] | Super admin, admin, financial manager |
| [[label:intelligence::bi_config.navigation_label]] | Super admin |

This guide is for everyone who can open [[label:intelligence::billing.navigation_label]]. Sections about a screen you cannot open are there for context.

## The billing check {#billing-guardian}

The billing check (the "Guardian") compares the costs, invoices and payments in the Cafca copy and creates an alert for each thing that needs attention. It runs automatically on the 2nd of every month at 07:00, for the previous month. You can also [run it yourself](#action-monthly-billing-control-page-run_guardian) for another month.

It sends no emails and no notifications: its alerts appear on the [[label:intelligence::billing.navigation_label]] screen.

### Alert types {#alert-types}

| Alert | When | Severity |
| --- | --- | --- |
| Missing invoice | A project had costs in the month above the minimum, but no invoice dated in that month (credit notes do not count). Projects with neither a contract price nor a linked estimate are skipped unless the BI settings include them. | High |
| Overdue receivable | An unpaid invoice (not a credit note) is past its due date, with an open balance above the minimum. | Critical after 60 days overdue, otherwise high |
| Unbilled cost | A project has costs in the month that are not marked as invoiced, above the minimum. | High above €10,000, otherwise medium |
| Billing gap | An active project with costs in the period had no invoice for a number of days, counted back from the day of the run (also when it was never invoiced). | Medium |
| Closed with balance | A project closed in Cafca still has unpaid invoices (not credit notes) with an open balance above the minimum. | High |
| Credit note | A credit note was made in the month. For information only. | Low |
| Month-close blocker | Critical or high alerts are still open or in review. The next run for that month closes it once none are left. | Critical |

The minimum amounts, the number of days for a billing gap, and whether projects without a contract price count for missing invoices are set in [[label:intelligence::bi_config.navigation_label]]; a change applies from the next run. The 60-day and €10,000 limits are fixed.

## Billing control {#billing-control}

Pick the month at the top. The screen shows whether the month can be closed, four counters, and four sections:

- **Still to invoice** — alerts for the chosen month: missing invoices, unbilled costs and billing gaps.
- [[label:intelligence::billing.sections.overdue.title]] — overdue-invoice alerts from every month, not only the chosen one.
- [[label:intelligence::billing.sections.closed.title]] — alerts from every month, not only the chosen one.
- **Credit notes** — those of the chosen month, for information.

A dismissed alert disappears from the overdue and closed sections, with its buttons. Click a row to open its [details](#alert-details).

### Closing the month {#month-close}

The top of the screen advises whether the month can be closed in Cafca: only when the month is over, there is no active month-close blocker, no critical or high alert is still open or in review, and no confirmed alert is waiting for its action in Cafca. Closing the month itself happens in Cafca.

### Handling an alert {#alert-workflow}

Each alert goes through these steps, with the buttons on its row:

1. [[action:intelligence::billing.row_actions.review]] — someone starts looking at it. The alert becomes [[label:intelligence::billing.statuses.in_review]].
2. From [[label:intelligence::billing.statuses.in_review]]: [[action:intelligence::billing.row_actions.confirm]] — the problem is real; take the action in Cafca. Or [[action:intelligence::billing.row_actions.dismiss]] — a false alarm or already handled.
3. [[action:intelligence::billing.row_actions.resolve]] — after the action in Cafca, or to close a dismissed alert. A [[label:intelligence::billing.statuses.resolved]] alert no longer counts for the month close.

[[action:intelligence::billing.row_actions.reopen]] brings a dismissed alert back to [[label:intelligence::billing.statuses.open]].

When the check runs again for a month, the alerts it finds again are updated: open alerts and alerts in review with the latest figures, confirmed alerts only with the open amount. Dismissed and resolved alerts are left as they are.

### Alert details {#alert-details}

The details show the project and client, the invoice and its payment status (when the alert has an invoice), the amount, a recommendation, the figures from Cafca the alert is based on, when it was created, reviewed and resolved, and its notes. From there you can open, when available, the [project details](#project-detail) and the project insights.

The amount of a missing-invoice alert is the cost found, not an invoice amount: you decide in Cafca what to invoice.

### [[action:intelligence::billing.actions.run_guardian]] {#action-monthly-billing-control-page-run_guardian}

Runs the billing check for the month you picked, after a confirmation. When it is done, a message says how many alerts were found, created, updated and skipped.

## Project details {#project-detail}

Opened from the alert details and from some employee statistics. It shows one project: its status, client, contract price, what was invoiced, what is paid on invoices marked as paid in Cafca, the open balance, the total and unbilled costs, its invoices, a cost overview per type, and the history of its billing alerts. Nothing can be changed here.

## The Cafca copy {#mirror-sync}

[[label:intelligence::mirror_sync.navigation_label]] shows when the last update of the copy of the Cafca data started, the last runs with their duration, and the error of the last failed run. The page updates itself.

The copy is updated every night at 04:00: projects, clients, deliveries, employees, hours, materials, invoices, costs and estimates. After a successful nightly run, the clients and complexes of the FieldOps module are updated from it. Each run refreshes the hours and costs of the last six months, the invoices of the last six months plus every unpaid one, and the active projects.

### [[action:intelligence::mirror_sync.actions.refresh_now]] {#action-mirror-sync-status-page-refresh_now}

Starts an update of the copy now, in the background, like the nightly one. Not available while such an update is already running.

### [[action:intelligence::mirror_sync.actions.sync_employees]] {#action-mirror-sync-status-page-sync_employees}

Updates only the employees. You get a notification when it is done.

### [[action:intelligence::mirror_sync.actions.sync_clients]] {#action-mirror-sync-status-page-sync_clients}

Updates the clients from Cafca, then the FieldOps clients. You get a notification when it is done.

### [[action:intelligence::mirror_sync.actions.sync_complexes]] {#action-mirror-sync-status-page-sync_complexes}

Updates the deliveries from Cafca, then the FieldOps complexes. You get a notification when it is done.

### [[action:intelligence::mirror_sync.actions.sync_all_manual]] {#action-mirror-sync-status-page-sync_all_manual}

Updates employees, clients and complexes, one after the other. Only one of these four updates can run at a time.

## BI settings {#bi-config}

[[label:intelligence::bi_config.navigation_label]] holds:

- [[label:intelligence::bi_config.sections.project_types]] and [[label:intelligence::bi_config.sections.estimate_status]]: names for Cafca's codes.
- [[label:intelligence::bi_config.sections.margins]]: target margins per offer variant.
- [[label:intelligence::bi_config.sections.labor_sync]]: the hours of the day when the hours may be copied from Cafca, so the copy does not slow down people working in Cafca. Outside that window the hours are skipped and the rest is still copied. When only the start or only the end is filled in, there is no restriction.
- [[label:intelligence::bi_config.sections.guardian]]: the thresholds of the [billing check](#alert-types).

### [[action:intelligence::bi_config.actions.save]] {#action-bi-config-page-save}

Stores the settings. The billing check uses its thresholds from its next run.

## Offer simulator {#offer-simulator}

A prototype that estimates an offer from a project description with AI, and shows similar Cafca projects as reference. It is only available to super admins outside the production environment, and has no menu item.

### [[action:intelligence::offer_simulator.actions.simulate]] {#action-offer-simulator-simulate}

Estimates the offer for the description, category, postcode and complexity you entered. Very short descriptions and some off-topic ones are refused.
