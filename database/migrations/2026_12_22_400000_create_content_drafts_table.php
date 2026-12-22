<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_drafts', function (Blueprint $table) {
            $table->id();
            // Same types and keys as the versions: see ContentHistory
            $table->string('type', 20);
            $table->string('key');
            // What the form held, as it was sent
            $table->longText('state');
            // Date of the published content the draft started from, as it was sent
            $table->string('base_updated_at')->nullable();
            // Goes up at each save, to notice that someone else saved meanwhile
            $table->unsignedInteger('revision')->default(1);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            // One draft per content, shared by those who can edit it
            $table->unique(['type', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_drafts');
    }
};
