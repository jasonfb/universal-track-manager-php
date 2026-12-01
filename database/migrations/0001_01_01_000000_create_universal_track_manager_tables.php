<?php

use Illuminate\Database\Migrations\Migration;
use UniversalTrackManager\Database\SchemaInstaller;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('universal-track-manager.connection');
    }

    public function up(): void
    {
        app(SchemaInstaller::class)->install();
    }

    public function down(): void
    {
        // Intentionally empty. These tables may hold history adopted from the
        // Ruby gem, so a rollback must not drop them.
    }
};
