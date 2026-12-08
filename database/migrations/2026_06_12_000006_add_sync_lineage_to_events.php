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
            // MySQL keeps the unique index for the foreign key to use, so the foreign key goes first.
            $table->dropForeign(['linked_calendar_id']);
            $table->dropUnique(['linked_calendar_id', 'external_uid']);
            $table->dropColumn(['linked_calendar_id', 'external_uid']);
        });
    }
};
