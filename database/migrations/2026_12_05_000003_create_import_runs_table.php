<?php

declare(strict_types=1);

// cspell:ignore passcal livewhale

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per run of passcal:import-livewhale. A run that stops partway
        // keeps a null `completed_at`. `--fresh` does not clear this table.
        Schema::create('import_runs', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('completed_at')->nullable();
            // The newest LiveWhale change date in the backup, ignoring dates
            // later than the run: it dates the backup the run read.
            $table->dateTime('newest_change_at')->nullable();
        });

        // The freshness check reads the run, not each event.
        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('lw_modified_at');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dateTime('lw_modified_at')->nullable()->after('lw_id');
        });

        Schema::dropIfExists('import_runs');
    }
};
