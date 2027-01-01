<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The addresses are found by their hash: they are too long for an index,
        // and MySQL would take "/été" and "/ete" for the same one
        Schema::create('redirects', function (Blueprint $table) {
            $table->id();
            $table->string('source', 500);
            $table->char('source_hash', 40)->unique();
            $table->string('target', 2000);
            $table->boolean('is_permanent')->default(true);
            $table->unsignedBigInteger('hits')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('missing_pages', function (Blueprint $table) {
            $table->id();
            $table->string('path', 500);
            $table->char('path_hash', 40)->unique();
            $table->string('referer', 500)->nullable();
            $table->unsignedBigInteger('hits')->default(0);
            $table->boolean('is_ignored')->default(false);
            $table->timestamp('last_seen_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('missing_pages');
        Schema::dropIfExists('redirects');
    }
};
