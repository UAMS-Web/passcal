<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->nullable();
            $table->text('summary')->nullable();
            $table->longText('description')->nullable();
            $table->string('url', 500)->nullable();
            $table->string('status', 20)->default('draft'); // draft|pending|published|hidden
            $table->string('visibility', 20)->default('public'); // public|sso|link_only|group_only

            // Series anchor occurrence, stored UTC; wall-clock semantics live in `timezone`.
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('timezone', 64)->default('America/Chicago');
            $table->boolean('is_all_day')->default(false);
            $table->boolean('is_multi_day')->default(false);

            // Recurrence: none = single event; rrule = rule-based; rdate = explicit date list
            // (fallback for series whose occurrences don't fit a clean rule).
            $table->string('recurrence', 10)->default('none'); // none|rrule|rdate
            $table->string('rrule', 500)->nullable();          // RFC 5545, DTSTART excluded
            $table->json('rdates')->nullable();                // [{start, end}] local wall-clock
            $table->json('exdates')->nullable();

            $table->string('location_text')->nullable();
            $table->foreignId('place_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cost', 2000)->nullable();
            $table->string('contact_info', 1000)->nullable();
            $table->boolean('is_online')->default(false);
            $table->unsignedTinyInteger('online_type')->nullable();
            $table->string('online_url', 500)->nullable();
            $table->string('online_button_label', 500)->nullable();
            $table->text('online_instructions')->nullable();

            $table->boolean('is_starred')->default(false);
            $table->boolean('is_canceled')->default(false);

            // Registration (tier 2 feature; columns reserved now so data survives)
            $table->boolean('has_registration')->default(false);
            $table->integer('registration_limit')->nullable();
            $table->dateTime('registration_opens_at')->nullable();
            $table->dateTime('registration_closes_at')->nullable();
            $table->boolean('has_wait_list')->default(false);
            $table->integer('wait_list_limit')->nullable();

            // Accessibility gate
            $table->string('a11y_status', 20)->default('unchecked'); // unchecked|passed|failed|legacy
            $table->json('a11y_report')->nullable();

            // Import lineage
            $table->string('lw_eid', 32)->nullable()->unique(); // series hash (recurring)
            $table->unsignedInteger('lw_id')->nullable()->unique(); // LW row id (single events / series master)
            $table->boolean('rrule_verified')->default(false); // expansion reproduced source rows exactly

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['group_id', 'status']);
            $table->index('starts_at');
        });

        // Materialized occurrences (LiveWhale-style instances, the query/feed surface).
        Schema::create('event_instances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->dateTime('starts_at'); // UTC
            $table->dateTime('ends_at')->nullable(); // UTC
            $table->boolean('is_canceled')->default(false);
            $table->unsignedInteger('lw_id')->nullable()->unique(); // LW occurrence row id
            $table->unique(['event_id', 'starts_at']);
            $table->index('starts_at');
        });

        Schema::create('event_tag', function (Blueprint $table): void {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['event_id', 'tag_id']);
        });

        Schema::create('event_event_type', function (Blueprint $table): void {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_type_id')->constrained()->cascadeOnDelete();
            $table->primary(['event_id', 'event_type_id']);
        });

        Schema::create('event_image', function (Blueprint $table): void {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('image_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->primary(['event_id', 'image_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_image');
        Schema::dropIfExists('event_event_type');
        Schema::dropIfExists('event_tag');
        Schema::dropIfExists('event_instances');
        Schema::dropIfExists('events');
    }
};
