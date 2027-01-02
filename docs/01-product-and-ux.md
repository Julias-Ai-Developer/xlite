# Xlite product and UX blueprint

Status: discussion draft · updated 30 December 2026

## Product vision

Xlite is a shared family expense tracker that helps a household understand where its money goes, record expenses quickly, and recover records removed by mistake. Initial release targets responsive web browsers, with a comfortable mobile experience.

## Starter-kit approach

Build on the existing Laravel Vue starter kit. Adapt its pages, layouts, navigation and reusable components to Xlite, retaining its established authentication and account settings flows unless a product requirement calls for a change. Add only the screens and behavior needed for the agreed product scope.

## Proposed scope

- Account sign-in and a shared family household. Users can belong to multiple households and switch between them.
- Record an expense: item name, amount, currency, date, optional notes and the signed-in payer.
- Dashboard with spending totals and item breakdown for a chosen period; searchable, filterable expense history.
- Manage household members; only the household owner administers membership and generates invitation links for family members. Members can view household spending; the owner can configure which expense and item actions each member can perform.
- Trash for deleted expenses. Items remain there indefinitely until the household owner explicitly and permanently deletes them. Trash is excluded from normal lists and totals. Members can restore expenses when the owner grants that permission.

The scope beyond the agreed access and trash rules is proposed. Budgets, recurring expenses, income, attachments, bank connections, exports, notifications and native apps are deferred until priorities are agreed.

## Core journeys

1. **First use:** after registration, go to household settings. Until the user creates or joins a household, spending pages and actions are unavailable and navigation directs them to setup. Invitation links remain available through authentication, and account settings and sign-out remain accessible. New households currently use UGX.
2. **Record:** open Add expense, select an item, enter an amount and date, optionally add notes, then save. The signed-in user is recorded as the payer; edits preserve the original payer. Select a managed expense item from a searchable, household-scoped list that shows all items when opened, including while editing. Create an item in a modal without leaving the expense form, or manage item names on the Expense items page. Selecting an item does not copy a previous amount, date, payer or notes; each save creates a separate expense. Validate inline; retain input on error.
3. **Review:** choose a period, inspect totals and item breakdown, then filter the expense list. Show the active filters and a clear reset action.
4. **Move to trash:** request deletion, confirm that the record can be restored, and show a success message with a link to Trash.
5. **Restore or permanently delete:** inspect Trash, select an item and restore it, or confirm irreversible permanent deletion. If dependencies prevent restoration, explain the conflict and offer a resolution.

6. **Invite family:** the owner generates an invitation link and shares it; the recipient signs in or registers and accepts the invitation to join the household. Expired, revoked or otherwise invalid links show a clear error.

## Information architecture

Dashboard · Expenses · Expense items · Trash · Household settings · Account. On mobile use compact navigation and a prominent Add expense action. On desktop use a sidebar and content area. Provide loading, empty, error and permission-denied states for every screen.

## UX rules

- Show the household currency and comma-grouped amounts consistently. UGX uses whole shillings (for example, `UGX 25,000`); USD uses two decimal places (for example, `$25.50`). Format amounts while typing, reject letters and unsupported characters, and never silently round amounts.
- Label destructive actions clearly; permanent deletion requires an explicit confirmation and is restricted to the owner.
- Use semantic controls, keyboard navigation, visible focus, accessible labels and sufficient contrast. Do not rely on color alone.
- Keep forms short and support small screens, long item names, large totals and empty datasets.
- Charts need text equivalents; totals must state the period and currency. Show zero for empty numerical totals and counts.

## Agreed household decisions

- Users may belong to multiple households and switch between them. Each person may create at most two households; creating a second requires enabling Multiple households in settings (off by default). Turning it off does not remove existing household access. Invitations they accept do not count toward this limit. The creator remains the creator for this limit even if ownership is transferred.
- Invitations are single-use, expire after seven days, and can be revoked by the owner.
- Each household has one currency, UGX by default; the owner can choose from the current ISO currencies provided by `brick/money` in Currency settings. When active or trashed expenses exist, the owner supplies a rate (1 current unit = target units) and confirms conversion. Each expense is rounded individually to the nearest target minor unit, with ties rounded up; permanently deleted expenses cannot be converted.
- Each household has one owner, who must transfer ownership to an existing member before leaving.

Additional roles, language, timezone, and first-release features beyond the agreed scope remain open.

## Agreed roles and access

Roles apply to household membership. The owner can view, add, edit, trash and restore expenses, manage members and invitations, and permanently delete expenses. Members can view household spending. Existing and new members initially retain the existing actions; the owner can adjust each member’s permissions to add, edit, trash or restore expenses and to add, rename or delete unused items. Members cannot manage membership or permanently delete expenses. Additional roles are undecided.

Invitation links are generated by the owner and shared with family members. A recipient signs in or registers and accepts the invitation. An accepted invitation grants the Member role.

## Screen requirements

- **Dashboard:** period selector, active-expense total, item breakdown and a clear route to expense history.
- **Expense items:** add, rename and delete household-scoped items; renaming updates linked expenses, and items in use, including in Trash, cannot be deleted.
- **Expenses:** group entries by item and show the total for the selected period; use View to open a modal with individual entries and their edit and trash actions. Default to the current month, with all months, a chosen month, today, yesterday and custom dates available. Apply search and date changes automatically; Reset returns to the current month and clears the search.
- **Trash:** list trashed expenses with restore for members; show permanent delete only to the owner, with a separate confirmation.
- **Household settings:** owner controls for members, their permissions and invitation links; other members can view the household context.
- **Invitation:** identify the household before acceptance, preserve the invitation through authentication, and explain invalid links.

All proposed screen details are subject to the open product decisions above.

### Entry and account navigation

- Signed-out visitors go directly to login; signed-in users open their first permitted household page, or household setup if needed.
- The top navigation shows an avatar with the account name, email, profile settings, security and logout. Account actions require a connection.

### System administration

- System administrators can open Registered households to see household names and their owners, even when they have not joined or created a household. Personal spending and household controls remain restricted to household members and owners respectively.

### Monthly bills and shopping list

- The household owner configures a monthly bill for an expense item in Monthly bills, with a start month, expected amount and due day (default: day 1). Expense items only hold the name and default type. Changes to the expected amount take effect from a chosen month and preserve earlier amounts. Days beyond a month's length fall on its last day. Outstanding previous months remain visible.
- Payments automatically allocate their total from the earliest outstanding month, without skipping or repaying fully paid months; the user reviews the allocation before saving. One monthly expense is created. Trashing or restoring that expense changes the paid status. Bill payments cannot be edited directly; trash and record them again to correct allocations.
- Searchable bill and shopping item selectors support creating an item atomically when the user has permission. The shopping list groups records by item and shows planned entries and purchases in View. Only one active entry can be added per item; existing duplicates remain visible for review. Marking an entry bought asks for the actual amount and date and creates one occasional expense. Bought entries cannot be purchased twice.
- New items default to occasional; monthly and unspecified are also available. A monthly item's recurring schedule is configured under Monthly bills.
- Owners grant access to the new modules and actions in People & permissions. Item restrictions apply to both modules. Paying or buying also requires permission to add expenses.
- Dates display and accept dd/mm/yyyy while stored values remain ISO dates. Bill and shopping operations require a connection. Currency conversion includes their planned amounts and bill allocations.

- Monthly expense details show a separate row for each covered month; trashing any row moves the entire linked payment to Trash.

- Monthly bills show monthly expense items; Shopping list shows occasional and unspecified items. Records remain stored when an item no longer matches its module.
