---
module: Performance
title: Performance
navigation_label: Performance
locale: en
summary: How the project list and the AI project insights work, and which analyses run by themselves every day.
---
## Overview {#overview}

Performance gives a financial and operational view of the projects in the ERP, with an AI analysis per project: a summary and an efficiency score for active projects, and a strategic analysis (SWOT) for finished projects. You find it in [[nav:navigation.groups.workforce_performance > performance::projects.navigation_label]].

The Projects entry in the menu carries a **DEMO** badge. Treat the figures and analyses as guidance, not as final numbers.

## Who can do what {#access}

Every user of the admin panel except the technician role opens these screens and this guide.

## What runs by itself {#schedule}

- Every night at 02:00 the employees and invoices are synchronised with the ERP, and an AI analysis is queued for every project. Finished projects that were already analysed, and active projects whose data did not change, are skipped.
- Every morning at 09:00 the figures and the efficiency score of the active projects are recalculated. Until a project has a positive margin, its score says little.

## Projects {#projects}

[[label:performance::projects.navigation_label]] lists the projects from the ERP. The tabs at the top filter all projects, the active ones (the tab that opens by default), projects with hours this month and projects with invoices still to be collected. Click a project to open its insight.

## Project insights {#project-insights}

A project insight shows the project's figures, the team that worked on it and the latest AI analysis. A new analysis is queued and appears once the queue has processed it; reload the insight to see it.

### [[action:filament-actions::view.single.label]] {#action-project-insight-view}

Opens a project's insight. From [[label:performance::projects.navigation_label]] a click on a project does the same.

### [[action:performance::project_insight.fields.reanalyze]] {#action-project-insight-reanalyze}

In the list of insights (which has no menu entry of its own), for finished projects: after you confirm, a new AI analysis of the project is queued. If the project already has its strategic analysis, nothing changes.

### [[action:performance::project_insight.actions.ai_analysis.label]] {#action-project-insight-ai_analysis}

At the top of a project insight, for active and finished projects: after you confirm, a new AI analysis is queued. For an active project it refreshes the summary and the efficiency score when the project data changed; for a finished project the strategic analysis is made once and is not redone.
