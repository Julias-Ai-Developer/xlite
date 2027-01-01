# Xlite architecture and system design

Status: discussion draft · 30 December 2026

## Technology and boundaries

The repository already contains the Laravel Vue starter kit: Laravel, Vue, Inertia, TypeScript and Tailwind CSS, with Fortify authentication and Wayfinder. Use the installed dependencies and lockfiles as the source of truth for versions. MySQL is the intended persistence engine; configure it through Lerd. Laravel serves authenticated Inertia pages and handles validation, authorization and database transactions. Vue owns interaction and presentation. Start as a modular monolith; avoid a separate API unless a real client requires one.

## Working within the starter kit

Keep the existing directory structure, routing, layouts, shared UI components, authentication, settings and tooling. Customize existing interfaces for Xlite and add Laravel and Vue files in the corresponding existing directories only when needed for product behavior. Follow the kit’s established patterns before introducing dependencies, abstractions or replacement infrastructure. Preserve existing behavior unless an agreed requirement calls for changing it.

## Proposed domain model

- **users:** identity and authentication.
- **households:** name, base currency, timezone and owner relationship.
- **household_user:** household membership and role, unique per household/user.
- **household_invitations:** household, creator, secure invitation token representation, status, and timestamps; links expire after seven days, are single-use, and can be revoked by the owner. Only the owner can create invitations; the owner can revoke invitations. Validate the link server-side before adding an authenticated user as a member.
- **expense_items:** household-scoped reusable names, unique case-insensitively within a household. Renaming updates linked active and trashed expenses; items referenced by expenses cannot be deleted.
- **expenses:** household_id, expense_item_id, item name (`description`), payer user ID, amount in exact integer minor units, currency, expense date, notes, creator, timestamps and deleted_at.

Use foreign keys and indexes for household/date and household/deleted_at. Store monetary values as decimals, never floating point. Decide behavior for removed members; preserve historical expense attribution. All queries and mutations must be scoped to the current household, with server-side authorization on every operation. The owner controls each member’s visible modules and spending and item actions. Only the owner can manage members or permanently delete expenses.

## Trash lifecycle

Use Laravel soft deletes for expenses. A normal delete sets deleted_at; ordinary lists, dashboard aggregates and reports exclude trashed rows. Trash queries include only trashed records within the authorized household. Restore clears deleted_at after validating dependencies and access. Force delete is a separate, explicitly confirmed operation available only to the household owner. Retain trashed expenses indefinitely, with no automated purge. Record actor and time for trash, restore and permanent deletion in an audit log that does not rely on the deleted expense remaining present. A backup may retain deleted records according to its own policy; define that policy before production.

## Request flow

Browser → Laravel authentication and household selection → policy authorization and validated request → application/domain operation → MySQL → Inertia response → Vue page. Database transactions protect multi-row changes. Treat user-provided values as untrusted; never trust a household ID or role from the client without server-side membership checks.

## Security and operations

Use starter-kit authentication and Laravel's CSRF protections, secure session configuration, password hashing and input validation. Apply least privilege to database credentials and protect secrets outside version control. Production requires HTTPS, backups and tested restores, migrations, logging with sensitive-data minimization, and monitoring. Decide hosting, backup retention, privacy requirements and recovery objectives before deployment.

## Integration and risks

Prefer Laravel's built-in patterns and the kit's conventions. Use database migrations and seeders for development; no production secrets or realistic personal data in fixtures. Main unresolved risks: multi-household access isolation, historical member references, concurrency on restore, currency precision, and ownership transfer, invitations and backup retention.

## Role-based access control

Each household has one owner and reusable household-specific roles. Roles define visible modules and allowed actions; each member separately has either all expense items or an explicit list, including the possibility of no items. Existing memberships retain their previously configured access until the owner changes it. Only the owner manages people, roles and invitations or permanently deletes expenses. Item scope is enforced in history, dashboard aggregates, Trash, item management, direct mutations and offline synchronization. A restricted invitation stores the role and item scope before acceptance, and the scope is applied transactionally with membership creation. An action is effective only when its module is visible. There is one owner, who transfers ownership to an existing member before leaving. Never rely on hidden UI controls as authorization.

Existing members without a named role receive individual roles copied from their previous module and action settings, so editing one does not change another member's access. Item restrictions and already assigned roles remain unchanged. Older invitations without a selected role create an individual default role upon acceptance; new invitations retain their chosen role. A former owner receives a named role with the same full member access previously granted after a transfer.

## Implementation constraints and decisions

- Store amounts as exact integer minor units in `DECIMAL(15,0)`. Use `brick/money` current ISO currency definitions for fractional precision and validation; UGX has zero fractional digits, USD has two and KWD has three. Existing amounts keep their stored minor units. Accept positive amounts with no more than the currency's fractional precision or 15 total minor-unit digits; never use floating point for storage or silently round. The owner may convert the household currency using an explicitly entered rate. Convert each active and trashed expense with arbitrary-precision arithmetic and half-up rounding to the target minor unit; reject zero or overflowing results and commit all changes atomically. Record the rate and each original and converted amount. Serialize currency changes and expense creation using the household row lock.
- Resolve the source of truth for ownership before implementing transfer; enforce consistency between owner identity and membership role.
- Generate unpredictable invitation secrets, store a one-way representation, avoid logging links, and validate and consume links atomically as a single-use operation. Enforce the agreed seven-day expiry and owner revocation.
- Scope payer references to the same household. Define historical behavior before allowing removal; prevent cross-household references at the application boundary.
- Soft-delete transitions and audit entries should commit together. Handle repeated restore or deletion requests predictably and test concurrent operations.

## Legacy category data

Categories are no longer part of expense entry or navigation. Preserve the category table and nullable historical references. Existing expenses without an item name use their former category name as a display fallback. New and edited expenses require an item name, and the dashboard groups spending by item.

## Expense item migration and test isolation

Existing active and trashed expenses are linked to household-scoped items using their names; legacy category fallback names are retained. Category data remains available for historical fallback. The migration cannot be automatically rolled back because doing so would discard managed items. Tests must use the in-memory SQLite database; `phpunit.xml` forces the test connection and `Tests\TestCase` refuses to boot against any other database.

- Record the authenticated creator as payer for new expenses, ignoring any client-supplied payer. Editing preserves the original payer and historical entries are not rewritten.

### Online-first PWA

XLite includes an installable PWA. Opening Expenses while signed in and online prepares the normal Expenses screen, its current household, items and visible history for offline use. The screen data is stored in browser storage; the service worker caches the public shell and versioned build assets, not authenticated server responses. Offline entries are stored individually on that device and retried while XLite is open and connected. The server rechecks the account, membership, permission, item and currency, and records a unique receipt in the same transaction as the expense to prevent duplicate retries. Rejected entries stay on the device for review. Signing out removes the offline page and household snapshot but preserves pending entries until the original user signs back in. Local browser storage can be read by someone with access to that browser profile, and clearing it removes unsynced entries.

When item access is reduced, the next online synchronization invalidates an offline page containing newly restricted items. Information already downloaded to a device cannot be recalled while that device is offline, and a person can retain information they previously saw.
