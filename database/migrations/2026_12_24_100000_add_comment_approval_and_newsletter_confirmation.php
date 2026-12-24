<?php

use Creopse\Creopse\Models\AppSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tells a comment that waits from one that a moderator has hidden
        Schema::table('news_comments', function (Blueprint $table) {
            $table->timestamp('reviewed_at')->nullable()->after('is_active');
            $table->index(['is_active', 'reviewed_at']);
        });

        DB::table('news_comments')->where('is_active', false)->update(['reviewed_at' => DB::raw('coalesce(updated_at, created_at)')]);

        // An address waits as long as the link sent to it was not used
        Schema::table('newsletter_emails', function (Blueprint $table) {
            $table->timestamp('confirmation_sent_at')->nullable()->after('email');
            $table->timestamp('confirmed_at')->nullable()->after('confirmation_sent_at');
        });

        // Both are on unless told otherwise. A site already in use goes on as
        // before until its owner turns them on.
        if (DB::table('users')->exists()) {
            DB::table('app_settings')->insertOrIgnore(array_map(fn (string $key) => [
                'key' => $key,
                'value' => '0',
                'created_at' => now(),
                'updated_at' => now(),
            ], [AppSetting::APPROVE_COMMENTS, AppSetting::CONFIRM_NEWSLETTER]));
        }
    }

    public function down(): void
    {
        Schema::table('news_comments', function (Blueprint $table) {
            $table->dropIndex(['is_active', 'reviewed_at']);
            $table->dropColumn('reviewed_at');
        });

        // Without these columns every address that has not left counts as
        // subscribed: those that never confirmed must not start to receive
        DB::table('newsletter_emails')
            ->whereNotNull('confirmation_sent_at')
            ->whereNull('unsubscribed_at')
            ->update(['unsubscribed_at' => now()]);

        Schema::table('newsletter_emails', function (Blueprint $table) {
            $table->dropColumn(['confirmation_sent_at', 'confirmed_at']);
        });

        DB::table('app_settings')->whereIn('key', [AppSetting::APPROVE_COMMENTS, AppSetting::CONFIRM_NEWSLETTER])->delete();
    }
};
