# Phase 1 — Foundation

## Prerequisites

- PHP 8.3+
- Composer 2
- Node.js 20+
- PostgreSQL 15+
- Optional Redis for local queue/cache development

## Start the web application

```bash
cd apps/web
npm install
npm run dev
```

The browser application runs at http://localhost:5173. The dashboard currently uses empty-state data and is a foundation preview, not a connected POS.

## Start the API

From the repository root:

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
```

Configure PostgreSQL credentials in `.env` first. The API status endpoint is `GET /api/v1/status`.

## Phase 1 scope

- Product identity and design system.
- Laravel API skeleton.
- Vue 3 + TypeScript application.
- Initial dashboard and responsive navigation.
- Business onboarding and branch-management UX foundations.
- Tenant-aware identity and access model to be completed with migrations, models, policies and tests.

## Not production-ready yet

The current dashboard is a visual shell. Authentication screens, backend registration flows, business/branch persistence, role management, tenant isolation tests, and deployment automation must be completed and verified before production use.
