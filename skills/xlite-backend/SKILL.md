---
name: xlite-backend
description: Implement and review Xlite's Laravel and MySQL domain logic. Use when changing household access, expense persistence, reports, or trash lifecycle.
---

# Xlite backend

Read docs/02-architecture-and-system-design.md and docs/03-implementation-and-quality.md first. Follow the chosen Laravel starter kit's conventions. Enforce authentication, household scoping and policies on the server for every operation. Use decimal money, validated inputs, migrations and transactions where needed. Exclude soft-deleted expenses from normal queries and aggregates; allow members to view, add, edit, trash and restore household expenses; restrict member management and force delete to the household owner and preserve audit events. Add meaningful feature tests covering isolation and changed behavior. Flag unresolved remaining role, ownership and currency decisions before encoding them as product policy.

Keep the existing starter-kit structure and working flows. Change interfaces and add or adjust functionality only as required; reuse existing components and conventions before adding dependencies or abstractions.
