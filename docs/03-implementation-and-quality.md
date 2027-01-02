# Xlite implementation and quality plan

Status: discussion draft · 30 December 2026

## Delivery sequence

1. Confirm the product decisions in the UX blueprint that affect the first feature.
2. Use the starter kit already in this repository, check its existing setup and baseline checks, and configure MySQL through Lerd as needed.
3. Add household membership, owner-generated invitation links and policies, expense migrations. Seed safe sample data for local development.
4. Build expense create, edit, list, filters and dashboard, applying household scoping and accurate money calculations.
5. Implement trash, restore, permanent deletion and audit events. Add clear confirmation and error states.
6. Complete responsive accessibility review, automated checks, deployment configuration and backup/restore rehearsal.

## Suggested application structure

Keep the existing starter-kit structure and conventions. Adapt pages under `resources/js/pages`, layouts under `resources/js/layouts`, and shared components under `resources/js/components`; reuse the existing UI primitives. Place routes, controllers, form requests, models, migrations and tests in their existing Laravel directories. Retain Fortify authentication, account settings, Inertia and Wayfinder unless an agreed requirement needs a change. Add policies and focused services or actions only where needed for Xlite. Avoid reorganizing the application, replacing working infrastructure, or adding dependencies without a concrete need.

## Acceptance criteria

- The owner can generate an invitation link; an authenticated recipient can accept a valid link and join the intended household. Non-owners cannot generate links; if revocation is adopted, they cannot revoke them either.
- The household owner manages reusable roles, invitations, and per-person item scope in People & permissions. Each role sets modules and actions; each person separately gets all or selected expense items. Existing members retain their current access. Only the owner can manage people or permanently delete expenses.
- An authenticated authorized member can create and edit a valid expense; invalid inputs produce useful errors without losing entries.
- Lists, search, dashboard totals and item-name breakdowns include only active expenses for the selected authorized household.
- Moving an expense to trash preserves its fields; it appears in Trash and disappears from ordinary views and totals.
- Restore returns the same expense and its contribution to totals. A user cannot access or manipulate another household's records by changing an identifier.
- Permanent deletion requires a distinct confirmation and household-owner authorization; after success the row cannot be restored from application Trash. Backup behavior is separately documented.
- Pages work with keyboard and on mobile; loading, empty and failure states are usable.

## Verification

Add feature tests for household isolation, member and owner permissions, validation, soft deletion, restore, force deletion and aggregate totals. Include edge cases for empty lists, zero, negative, decimal and overlong amounts, grouping separators, large exact values, date filters, legacy category fallback and deleted member references and unauthorized IDs. Check typing, pasting, cursor editing and form error retention on desktop and mobile. Add targeted frontend tests for critical forms and confirmation flows where appropriate. Run the relevant existing Composer and npm test, check, type-check and build scripts, plus manual keyboard and mobile checks. Verify migrations on a clean MySQL database and rehearse backup restoration before production.

## Open decisions and handoff

Resolve the questions in document 01 before fixing the affected schema and workflows; the owner and member permissions already agreed can be implemented. Once agreed, turn each delivery phase into small issues with acceptance criteria. Document actual versions, commands and deployment choices in the project README as they are selected.

## Role and invitation verification

Test each operation for owner, member, non-member and unauthenticated users. Members must be denied member management, invitation administration and permanent deletion; module visibility and action permissions must both be enforced for expense operations and offline synchronization. Verify invitation acceptance requires authentication, targets the intended household and cannot grant owner access. Test invalid invitations and prevent duplicate membership. Test seven-day expiry, owner revocation and single-use enforcement, including concurrent acceptance.

## Definition of ready and done

When updating `brick/money`, review ISO currency and fractional-precision changes before upgrading existing household data. Each issue should identify its user, behavior, authorization rules and error states.

A feature is done when its acceptance criteria pass, server-side authorization and household isolation are covered, relevant responsive and keyboard behavior is checked, migrations and rollback implications are reviewed, and documentation reflects the implemented behavior. Record any known limitation explicitly.

### System administrator

In the Lerd environment, run `lerd artisan xlite:create-system-admin` in an interactive terminal to create a new system administrator. The command prompts for name, a unique email, password and password confirmation; password input is hidden and the password is stored as a hash. It does not promote or overwrite an existing account. System administrator status is separate from household ownership. Do not pass passwords as command-line arguments or store them in documentation.

### MySQL development database

Lerd configures the app to connect to its MySQL service using the container hostname, so run Artisan through `lerd artisan` when it needs the database. The local MySQL database is `xlite`; Lerd also creates `xlite_testing`. Automated tests are deliberately isolated in memory using SQLite, as enforced by `phpunit.xml` and `Tests\TestCase`; do not redirect them to the development database. Keep a restorable backup before changing databases or applying destructive operations.

### PWA verification

Serve XLite over HTTPS (or localhost), install the PWA, sign in and open Expenses online to prepare its offline screen and household snapshot. Disconnect and reopen the app; confirm the regular Expenses screen and sidebar appear. Use Add expense to select an existing item and save an entry. Confirm it appears as pending, reconnect and keep the app open until it disappears from the queue, then check expense history. Test retrying an already accepted ID, switching accounts, revoked permissions, a deleted item and a changed household currency. Rejected entries must remain available for review, and an account must never sync another account's entry. Signing out removes the snapshot; pending entries remain on the device until their original user signs in. Clearing browser storage deletes unsynced entries. Browser installation and online detection vary by platform.

History pagination uses SQL window functions to limit each item’s preview. Deploy with MySQL 8.0 or later (or a compatible database version with window-function support). Verify the target database version before deployment.
