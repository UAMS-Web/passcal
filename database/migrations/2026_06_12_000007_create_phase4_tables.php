<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Live RSVP (the archive table holds LiveWhale history).
        Schema::create('registrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_instance_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('firstname');
            $table->string('lastname');
            $table->string('email');
            $table->string('phone')->nullable();
            $table->unsignedInteger('attending')->default(1);
            $table->string('comments', 500)->nullable();
            $table->string('status', 20)->default('confirmed'); // confirmed|waitlisted|cancelled|attended|no_show
            $table->string('cancel_token', 40)->unique();
            $table->timestamps();
            $table->index(['event_id', 'status']);
        });

        Schema::create('event_suggestions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('to_group_id')->constrained('groups')->cascadeOnDelete();
            $table->foreignId('suggested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('pending'); // pending|accepted_linked|accepted_copy|declined
            $table->timestamps();
            $table->unique(['event_id', 'to_group_id']);
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('is_shared')->default(false)->after('is_starred');
            // Linked copies: stay synced to their origin event on update.
            $table->foreignId('origin_event_id')->nullable()->after('external_uid')
                ->constrained('events')->nullOnDelete();
            // Public submissions: who sent it in (null = staff-created).
            $table->string('submitter_name')->nullable();
            $table->string('submitter_email')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_event_id');
            $table->dropColumn(['is_shared', 'submitter_name', 'submitter_email']);
        });
        Schema::dropIfExists('event_suggestions');
        Schema::dropIfExists('registrations');
    }
};
