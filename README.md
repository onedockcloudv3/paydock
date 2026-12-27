# Paydock by DOS

**Paydock** is a standalone point-of-sale and business operations platform from **DOS — Digital Origin Studios**.

> Retail management, simplified.

## Phase 1 — Foundation

This repository starts the independent Paydock product. The initial foundation establishes the product identity, application architecture, design tokens, tenant/business model, and development conventions. Retail checkout, inventory, restaurant operations, payments, licensing, and hosted billing are subsequent phases.

### Technology

- PHP 8.3+
- Laravel 13 API
- PostgreSQL (primary) with a portability-conscious schema
- Vue 3 + TypeScript + Vite
- Sanctum for API authentication
- Redis for queues/cache when deployed

### Repository layout

```
apps/
  api/       Laravel application
  web/       Vue 3 + TypeScript application
docs/
  architecture.md
  phase-1-foundation.md
```

### Development

See [Phase 1 setup](docs/phase-1-foundation.md). Never commit real credentials, production data, licence keys, or customer information.

## Product editions

Paydock is planned for three delivery models:
1. Hosted cloud subscription.
2. Encrypted self-hosted commercial edition.
3. Full-source commercial edition.

The source-code edition is a commercial licence; it is not automatically an OSI open-source licence. Distribution and licence enforcement will be implemented in a later phase.

## Brand

Paydock is a product of **DOS — Digital Origin Studios**. The supplied light and dark logo variants are the visual source of truth. The interface uses a dark navy foundation with blue/cyan accents and restrained neutral surfaces.

## Status

Phase 1 foundation in progress. Do not use this repository as a production POS until authentication, authorisation, tenant isolation, payment handling, backup/restore, and security testing have been completed.
