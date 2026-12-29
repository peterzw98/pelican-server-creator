<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A name belongs to a server or is kept for one that was put away. With neither, its records are removed and then the entry.
        Schema::create('sc_addresses', function (Blueprint $table) {
            $table->increments('id');
            $table->string('host')->unique();
            $table->unsignedInteger('server_id')->nullable()->unique();
            $table->foreign('server_id')->references('id')->on('servers')->nullOnDelete();
            $table->unsignedInteger('archive_id')->nullable()->unique();
            $table->foreign('archive_id')->references('id')->on('sc_archives')->nullOnDelete();
            // Records this plugin created at the provider. Without an id it is not known yet whether the provider has it.
            $table->json('records');
            $table->string('state')->default('pending');
            $table->text('problem')->nullable();
            // The alias this plugin set, and what was there before.
            $table->unsignedInteger('allocation_id')->nullable();
            $table->string('alias')->nullable();
            $table->string('previous')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sc_addresses');
    }
};
