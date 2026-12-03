<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('public_name', 100)->nullable();
            $table->string('slug')->unique(); // LiveWhale "directory"
            $table->string('timezone', 64)->default('America/Chicago');
            $table->boolean('is_excluded')->default(false); // excluded from main calendar
            $table->unsignedInteger('lw_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable()->unique()->after('name');
            $table->boolean('is_admin')->default(false)->after('password');
            $table->unsignedInteger('lw_id')->nullable()->unique();
        });

        Schema::create('group_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 20)->default('editor'); // editor|publisher|curator|admin
            $table->unique(['group_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_user');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['username', 'is_admin', 'lw_id']);
        });
        Schema::dropIfExists('groups');
    }
};
