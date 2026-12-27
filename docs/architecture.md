# Paydock architecture

## Product boundaries

Paydock is an independent product published by DOS — Digital Origin Studios. It is not a OneDock module and must not depend on OneDock services to run.

## Application shape

- `apps/api`: Laravel API and domain services.
- `apps/web`: Vue 3 + TypeScript browser application.
- Shared contracts should be introduced only when multiple clients need them.

## Domain boundaries

1. Identity and access
2. Business tenancy
3. Branches and registers
4. Catalogue
5. Inventory
6. Sales and returns
7. Payments
8. Purchasing
9. Hospitality
10. Reporting
11. Licensing and distribution

Phase 1 implements the application foundation and business/branch tenancy primitives. The other domains are introduced in later phases.

## Multi-tenancy principles

- A business is the tenant boundary.
- A business may own multiple branches.
- Users are associated with a business and may be assigned to one or more branches.
- Every tenant-owned query must be scoped server-side.
- Never trust a tenant or branch identifier supplied by a browser without checking membership and permission.
- Audit important administrative and financial changes.
- Use database constraints and transactions for integrity.

## Distribution modes

Hosted, encrypted self-hosted, and full-source editions share the same domain model. Packaging and licence enforcement are deployment concerns, not separate business logic forks.

## Security principles

- Secrets are environment variables and never committed.
- Authentication is server-side; frontend route guards are only a usability layer.
- Apply least-privilege permissions.
- Use CSRF protection for stateful browser sessions.
- Rate-limit authentication and sensitive endpoints.
- Avoid logging credentials, payment data, or licence secrets.
