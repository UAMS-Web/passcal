<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Saved embed widgets. ids are NOT auto-assigned on import: existing WordPress
        // embeds reference LiveWhale widget ids verbatim, so imported rows keep them.
        Schema::create('widgets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('name')->nullable();
            $table->string('type', 30)->default('events');
            $table->json('args')->nullable();     // decoded LiveWhale serialized args
            $table->text('syntax')->nullable();   // original LiveWhale XML definition
            $table->timestamps();
        });

        Schema::create('linked_calendars', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('provider', 30)->default('ics'); // ics|microsoft_graph
            $table->string('url', 500)->nullable();
            $table->json('defaults')->nullable(); // default image/type/visibility for synced events
            $table->json('sync_state')->nullable(); // delta tokens, content hashes
            $table->dateTime('last_refreshed_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
        });

        // Historical LiveWhale RSVPs, kept as a read-only archive.
        Schema::create('registration_archives', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('lw_id')->unique();
            $table->unsignedInteger('lw_event_id'); // LiveWhale events.id (occurrence row)
            $table->foreignId('event_id')->nullable()->constrained()->nullOnDelete();
            $table->string('firstname')->nullable();
            $table->string('lastname')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->integer('attending')->nullable();
            $table->boolean('is_cancelled')->default(false);
            $table->boolean('is_waitlisted')->default(false);
            $table->text('custom_fields')->nullable(); // raw serialized payload, as-is
            $table->string('comments_by_registrant', 500)->nullable();
            $table->dateTime('registered_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_archives');
        Schema::dropIfExists('linked_calendars');
        Schema::dropIfExists('widgets');
    }
};
