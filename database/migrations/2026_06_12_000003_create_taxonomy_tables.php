<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('places', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->boolean('is_preset')->default(false);
            $table->boolean('requires_reservation')->default(false);
            $table->string('reservation_instructions', 500)->nullable();
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
            $table->index(['title', 'latitude', 'longitude']); // dedupe lookups during import
        });

        Schema::create('tags', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // null = global
            $table->boolean('is_starred')->default(false);
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
            $table->unique(['title', 'group_id']);
        });

        // LiveWhale "events_categories"; dimension distinguishes Event Type vs Audience vs Campus…
        Schema::create('event_types', function (Blueprint $table): void {
            $table->id();
            $table->string('dimension', 30)->default('type'); // type|audience|campus
            $table->string('title', 100);
            $table->boolean('is_starred')->default(false);
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
            $table->unique(['dimension', 'title']);
        });

        Schema::create('images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('filename')->nullable();
            $table->string('extension', 16)->nullable();
            $table->string('alt', 255)->nullable();
            $table->string('caption', 1000)->nullable();
            $table->string('credit', 1000)->nullable();
            $table->boolean('is_decorative')->default(false);
            $table->string('hash', 32)->nullable();
            $table->string('disk_path')->nullable(); // local copy once harvested
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
        Schema::dropIfExists('event_types');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('places');
    }
};
