# Paydock database migrations

Laravel's application base path is the repository root, while the Paydock migration files live in `apps/api/database/migrations`. Always pass that directory explicitly; a bare `php artisan migrate` would otherwise look in the default root `database/migrations` directory and can report that there is nothing to migrate.

## Inspect pending migrations

```sh
composer migrate:status
```

## Apply pending migrations

Run this from the repository root in the Paydock production runtime after confirming the production `DB_URL` points to the intended Neon database:

```sh
composer migrate:production
```

This invokes Laravel's migration runner with `--force` and the explicit migration path. It does not use `migrate:fresh`, `migrate:refresh`, `db:wipe`, or any reset command. Laravel records completed migrations in its normal `migrations` table, so subsequent runs apply only migrations that remain pending.

Do not add migrations to the deployment startup command: migrations should be an explicit, controlled release operation, not run on every container restart. CI separately executes the complete migration set against an isolated in-memory SQLite database to catch missing files, syntax errors, and dependency/order problems without touching production.

## Neon notes

Use the existing production environment variables already configured on Render. Never commit a database URL or credentials. If Neon connection pooling causes migration-lock or DDL issues, configure a dedicated direct (unpooled) connection for the migration operation rather than replacing or exposing the application's secret.
