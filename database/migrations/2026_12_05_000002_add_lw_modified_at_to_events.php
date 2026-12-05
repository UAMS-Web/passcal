<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            // LiveWhale's own change date. Only the import writes it, so it dates
            // the backup; `updated_at` moves on later saves. Not backfilled from
            // `updated_at`, which may already have moved.
            $table->dateTime('lw_modified_at')->nullable()->after('lw_id');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('lw_modified_at');
        });
    }
};
