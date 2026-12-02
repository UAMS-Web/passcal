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
            $table->foreignId('linked_calendar_id')->nullable()->after('lw_id')
                ->constrained()->nullOnDelete();
            $table->string('external_uid')->nullable()->after('linked_calendar_id');
            $table->unique(['linked_calendar_id', 'external_uid']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropUnique(['linked_calendar_id', 'external_uid']);
            $table->dropConstrainedForeignId('linked_calendar_id');
            $table->dropColumn('external_uid');
        });
    }
};
