# Phase 1 — Foundation

## Prerequisites

- PHP 8.3+
- Composer 2
- Node.js 22+
- PostgreSQL 15+ (SQLite is used by the automated test suite)
- Optional Redis for production queue/cache workloads

## Local setup

### API

From the repository root:

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Set PostgreSQL credentials in `.env`, then run:

```bash
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

The API status endpoint is `GET http://localhost:8000/api/v1/status`.

### Web application

```bash
cd apps/web
cp .env.example .env
npm install
npm run dev
```

The Vue application runs at http://localhost:5173 and calls the API at `VITE_API_BASE_URL`.

For local stateful authentication, keep `FRONTEND_URL=http://localhost:5173`, `SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173`, and `SESSION_DOMAIN=localhost` aligned with the browser origin.

## Implemented foundation

- Paydock by DOS product identity and responsive dashboard shell.
- Laravel 13 API and Vue 3 + TypeScript application.
- Business registration creates an owner account and a main branch in one database transaction.
- Stateful session login, logout and current-user endpoint through Sanctum.
- Business profile read/update endpoints.
- Branch list/create/update endpoints scoped to the authenticated business.
- Password reset request and reset endpoints with throttling and non-enumerating responses.
- Staff invitation creation, invitation acceptance, role assignment, activation/deactivation, branch assignment, revocation and business-scoped team listing.\n- Per-business role permission matrix for administrator, manager, cashier and staff roles, with owner-only permission editing and server-side enforcement.\n- Role hierarchy prevents staff from inviting or promoting users to an equal or higher access level.
- SMTP-capable mail configuration for invitations and password recovery.
- Initial migrations for businesses, users, branches, branch assignments, Sanctum tokens, sessions, cache and staff invitations.
- GitHub Actions CI for frontend typecheck/build and backend tests.

## API endpoints

Public:
- `POST /api/v1/register`
- `POST /api/v1/login`
- `POST /api/v1/password/forgot`
- `POST /api/v1/password/reset`
- `POST /api/v1/invitations/accept`

Authenticated:
- `POST /api/v1/logout`
- `GET /api/v1/me`
- `GET|PUT /api/v1/business`
- `GET|POST /api/v1/branches`
- `PUT /api/v1/branches/{branch}`
- `GET /api/v1/staff`
- `POST /api/v1/staff/invitations`\n- `PATCH /api/v1/staff/{staff}`\n- `DELETE /api/v1/staff/invitations/{invitation}`\n- `GET /api/v1/permissions/me`\n- `GET|PUT /api/v1/permissions`

## Mail configuration

For real invitation and password-reset delivery, configure `MAIL_MAILER=smtp` plus `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, and `MAIL_FROM_NAME`. The default local mailer is `log`; it does not deliver messages to inboxes.

## Security notes

- Registration creates a business owner; public registration cannot select an elevated role.
- Staff invitations are token-hashed at rest and expire after seven days.
- Branch and staff queries are scoped to the signed-in user's business.
- Owner/admin role checks are enforced server-side for management endpoints.
- Tenant isolation, permission coverage, invitation acceptance, reset flows and deployment settings still require further automated tests and security review before production use.

## Not production-ready yet

The dashboard includes staff invitations, invitation acceptance, staff activation, role changes, branch assignment and a role permission matrix. Email delivery requires SMTP configuration. The permission matrix is now configurable per business, but it still requires a full production security review and broader endpoint-by-endpoint authorization coverage. Payment processing, retail checkout, inventory and restaurant operations are later phases.
