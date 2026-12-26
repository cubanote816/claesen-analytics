---
module: BertelsUsers
title: Electro Bertels users
navigation_label: Bertels users
locale: en
summary: How super admins create and manage the accounts of Electro Bertels on the Bertels panel — internal employees and external workers, roles, activation emails and sessions.
filament: app/Filament/Bertels/Resources, app/Filament/Bertels/Pages
---
## Overview {#overview}

The Bertels panel has its own list of users: the people of Electro Bertels. You find it in [[nav:navigation.groups.user_management > users/resource.plural_model_label]]. It only shows users of the Electro Bertels organization; users of Claesen are managed on the Claesen panel.

## Who can do what {#access}

Only a super admin opens these screens and this guide. Admins and other users of Electro Bertels do not see them.

## Account types and roles {#account-types}

The new-user form works like the one on the Claesen panel. The [[label:users/resource.fields.account_type]] decides how the user is added:

- **Internal employee**: you pick the person in the [[label:users/resource.fields.employee]] list, which shows the active Electro Bertels employees (from Cafca, with their specialty when known) who are not linked to an account yet, whatever e-mail Cafca holds for them. The name and the email address Cafca holds for the person are filled in for you; you can change the address. With a company address (the domain shown under the field) the user signs in with Microsoft and receives no activation email — that is also what the warehouse app needs. With any other address (for example a personal one) it becomes a local account that receives an activation email; such an account cannot use the warehouse app. The address must not belong to another user. Once the account exists, the person leaves the list.

  An internal user does not need an employee record in Cafca: leave the [[label:users/resource.fields.employee]] empty and choose only the [[label:users/resource.fields.cafca_user]]. The name and the email address are then taken from CAFCASYSTEM (you can still change the address), and the same address rules apply — a company address is a Microsoft account without activation email, any other address is a local account that receives one. You must choose an employee, a CAFCA user, or both; otherwise the form is refused. The CAFCA user must be active and not linked to another user, and a CAFCA user without a name cannot be used without an employee.

  Below it the [[label:users/resource.fields.cafca_user]] list (optional when an employee is chosen) shows the active CAFCASYSTEM users — the CAFCA accounts that sign — as "name · login · email", leaving out those already linked to another user. When the employee's name matches exactly one of them (order, capitals and accents do not matter), that user is already selected; otherwise the field stays empty and you can choose one or leave it blank. The help text shows both e-mail addresses of the person (the CAFCA employee's and the CAFCASYSTEM one). With a CAFCASYSTEM user chosen the email field is filled with its company address, otherwise with the employee's address; you can still change it. The login of the chosen user is what signs the person's stock counts when they are sent to CAFCA: without a linked, active login nothing can be sent. You can change or clear the link later when editing the user, and the users list shows it in the [[label:users/resource.fields.cafca_login]] column. The list is refreshed by the daily CAFCA synchronisation.
- **External worker (not in Cafca)**: you type the name and an email address outside the company domain. The user receives an activation email to choose a password.

Because the address decides the kind, you cannot change an email from a company address to another address or the other way round. To switch, create a new user.

Besides the existing roles, two are meant for the warehouse and the shop floor:

- **Seller**: an office user of Electro Bertels. Like the other office roles, a seller opens the Bertels panel.
- **Warehouse worker**: uses the Magazijn app only (sign in with Microsoft there). A user whose only role is warehouse worker cannot open the Bertels panel or the Claesen panel and lands on the "no access" page. Give them another office role as well if they must also work in the panel.

## The users {#users}

### [[action:filament-actions::create.single.label?label=users/resource.model_label]] {#action-bertels-user-create}

Choose the [[label:users/resource.fields.account_type]]. For an internal employee pick the [[label:users/resource.fields.employee]] and/or the [[label:users/resource.fields.cafca_user]]; for an external worker enter the name and the email. Then tick at least one of the [[label:users/resource.fields.roles]]. Super admin and client are never offered. The user is added to Electro Bertels; an external worker receives the activation email as soon as the account is saved.

### [[action:filament-actions::edit.single.label]] {#action-bertels-user-edit}

Change the name or the email (within the same kind of account), or switch [[label:users/resource.fields.is_active]] off to block the account without removing it. Roles are changed with the button below.

### [[action:users/resource.actions.change_roles]] {#action-bertels-user-changeRoles}

On the edit page: tick the roles the user should have. If you have two-factor authentication set up, you confirm with your code first. Super admin and client cannot be given here.

### [[action:users/resource.actions.resend_activation]] {#action-bertels-user-resendActivationEmail}

On the edit page of an active local account that has not chosen a password yet. After you confirm, the user receives a new link, valid for 72 hours; the previous link stops working. Microsoft accounts never get one.

### [[action:users/resource.actions.revoke_sessions]] {#action-bertels-user-revokeSessions}

On the edit page: after you confirm, the user is signed out on every device and has to sign in again. Use it when a device is lost or you suspect an account is compromised. To keep someone out, also switch [[label:users/resource.fields.is_active]] off.

### [[action:filament-actions::delete.single.label]] {#action-bertels-user-delete}

On the edit page: removes the user permanently, after you confirm. To keep the account and its history, switch [[label:users/resource.fields.is_active]] off instead.

### [[action:filament-actions::delete.multiple.label]] {#action-bertels-user-delete_bulk}

Select users in the list to remove them permanently, after you confirm.

## KNX staff {#knx-staff}

The people who may work in the KNX app (office and field) are kept in [[nav:navigation.groups.user_management > knx_staff.plural_model_label]]. The section is there even while the KNX app is switched off, so you can prepare the staff first. Nobody is ever deleted: to stop someone using the KNX app, switch [[label:knx_staff.fields.active]] off.

A person can exist without an account. To let someone sign in to the KNX app, link an Electro Bertels account that is active, has a password and has the matching role in Users: `knx_office` for the office type, `knx_field` for the field type. This screen never changes roles. If the role does not match, saving fails and tells you which role to assign in Users first. An account can only be linked to one person.

## Warnings {#knx-staff-warnings}

Two situations are saved but flagged, because they do not block anything:

- The linked account has no password (a Microsoft account). It cannot sign in to the KNX app, which only accepts a password.
- The linked [[label:knx_staff.fields.cafca_employee]] is inactive in CAFCA.

### [[action:filament-actions::create.single.label?label=knx_staff.model_label]] {#action-knx-staff-create}

Enter the [[label:knx_staff.fields.name]] (the [[label:knx_staff.fields.initials]] are filled in for you and can be changed, 8 characters at most), choose the [[label:knx_staff.fields.kind]] and optionally the [[label:knx_staff.fields.knx_role]]. Optionally choose the [[label:knx_staff.fields.user]] and the [[label:knx_staff.fields.cafca_employee]]; a CAFCA employee can be linked to one person only. The person is added to Electro Bertels.

### [[action:filament-actions::edit.single.label]] {#action-knx-staff-edit}

Change any of the fields, or switch [[label:knx_staff.fields.active]] off to cut off access to the KNX app without removing the person or their history.
