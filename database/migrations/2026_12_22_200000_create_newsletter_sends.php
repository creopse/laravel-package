<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The address stays when someone unsubscribes: otherwise the next
        // import would subscribe them again
        Schema::table('newsletter_emails', function (Blueprint $table) {
            $table->timestamp('unsubscribed_at')->nullable()->after('email');
        });

        // A long article with its layout does not fit in a text column
        Schema::table('newsletter_campaigns', function (Blueprint $table) {
            $table->longText('content')->change();
        });

        // Each time a campaign is launched
        Schema::create('newsletter_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_campaign_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
        });

        // What became of the message for each recipient
        Schema::create('newsletter_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('newsletter_send_id')->constrained()->cascadeOnDelete();
            $table->string('type', 10);
            $table->string('recipient');
            $table->string('status', 10)->default('pending');
            $table->timestamps();
            $table->index(['newsletter_send_id', 'status']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_deliveries');
        Schema::dropIfExists('newsletter_sends');
        Schema::table('newsletter_emails', function (Blueprint $table) {
            $table->dropColumn('unsubscribed_at');
        });
    }
};
