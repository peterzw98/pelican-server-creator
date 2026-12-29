<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sc_games', function (Blueprint $table) {
            $table->increments('id');
            // Entries of the same group are shown as variants of one game.
            $table->string('group');
            $table->string('name');
            $table->string('description')->default('');
            // Without an egg the entry offers modpacks, whose software decides about the egg.
            $table->unsignedInteger('egg_id')->nullable();
            $table->foreign('egg_id')->references('id')->on('eggs')->cascadeOnDelete();
            $table->unsignedInteger('memory');
            $table->json('asks');
            $table->json('preset');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
        Schema::create('sc_packages', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
            $table->unsignedInteger('memory');
            $table->unsignedInteger('disk');
            $table->unsignedInteger('cpu');
            $table->unsignedInteger('backup_limit')->default(0);
            $table->unsignedInteger('database_limit')->default(0);
            $table->unsignedInteger('allocation_limit')->default(0);
            $table->boolean('enabled')->default(true);
            $table->timestamps();
        });
        Schema::create('sc_limits', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id')->unique();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('servers');
            $table->unsignedInteger('memory');
            $table->timestamps();
        });
        // Only these servers may be changed and deleted by their owners.
        Schema::create('sc_creations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('server_id')->unique();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
            $table->unsignedInteger('package_id')->nullable();
            $table->foreign('package_id')->references('id')->on('sc_packages')->nullOnDelete();
            $table->string('pack')->nullable();
            $table->string('state')->nullable();
            $table->text('problem')->nullable();
            $table->timestamps();
        });
        // The files of a server that was put away are in a backup of the panel. With a server the entry is being packed or restored.
        Schema::create('sc_archives', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $table->unsignedInteger('server_id')->nullable();
            $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
            $table->unsignedBigInteger('backup_id')->nullable();
            $table->foreign('backup_id')->references('id')->on('backups')->nullOnDelete();
            $table->unsignedInteger('egg_id')->nullable();
            $table->foreign('egg_id')->references('id')->on('eggs')->nullOnDelete();
            $table->unsignedInteger('package_id')->nullable();
            $table->foreign('package_id')->references('id')->on('sc_packages')->nullOnDelete();
            $table->string('name');
            $table->unsignedInteger('disk');
            $table->text('settings');
            $table->boolean('restoring')->default(false);
            $table->text('problem')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['sc_archives', 'sc_creations', 'sc_limits', 'sc_packages', 'sc_games'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
