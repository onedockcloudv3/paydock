<?php

// The users migration already creates password_reset_tokens for this initial schema.
// This migration is intentionally a no-op so later schema revisions can move the table
// without breaking installations that have already applied the initial migrations.

use Illuminate\Database\Migrations\Migration;

return new class extends Migration {
    public function up(): void {}
    public function down(): void {}
};
