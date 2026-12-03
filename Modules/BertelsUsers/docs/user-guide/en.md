---
module: BertelsUsers
title: Electro Bertels users
navigation_label: Bertels users
locale: en
summary: How super admins create and manage the accounts of Electro Bertels on the Bertels panel — Microsoft or local accounts, roles, activation emails and sessions.
filament: app/Filament/Bertels
---
## Overview {#overview}

The Bertels panel has its own list of users: the people of Electro Bertels. You find it in [[nav:navigation.groups.user_management > users/resource.plural_model_label]]. It only shows users of the Electro Bertels organization; users of Claesen are managed on the Claesen panel.

## Who can do what {#access}

Only a super admin opens these screens and this guide. Admins and other users of Electro Bertels do not see them.

## Microsoft or local account {#account-types}

Every new user is one of two kinds, decided by the email address:

- A **Microsoft account** has a company address (the domain shown under the email field). The user signs in with Microsoft and never receives an activation email.
- A **local account** has any other address. The user receives an activation email to choose a password.

Because the address decides the kind, you cannot change an email from a company address to another address or the other way round. To switch, create a new user.

## The users {#users}

### [[action:filament-actions::create.single.label?label=users/resource.model_label]] {#action-bertels-user-create}

Choose the [[label:users/resource.fields.account_type]], enter the [[label:users/resource.fields.name]] and the [[label:users/resource.fields.email]], and tick at least one of the [[label:users/resource.fields.roles]]. Super admin and client are never offered. The user is added to Electro Bertels; a local account receives its activation email as soon as it is saved.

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
