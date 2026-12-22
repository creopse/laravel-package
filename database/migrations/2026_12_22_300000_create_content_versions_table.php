<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            // See ContentHistory: the section of a page has no id of its own
            $table->string('type', 20);
            $table->string('key');
            $table->longText('state');
            // Null for the content found before the history started
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // Date of the version that was put back
            $table->timestamp('restored_from')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['type', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_versions');
    }
};
