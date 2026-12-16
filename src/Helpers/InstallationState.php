<?php

namespace Creopse\Creopse\Helpers;

use Creopse\Creopse\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Throwable;

class InstallationState
{
    public static function lockPath(): string
    {
        return public_path(config('installer.lock_file_path'));
    }

    /**
     * Marker written by InstallController::finalize().
     */
    public static function completionMarkerPath(): string
    {
        return storage_path('installed.lock');
    }

    public static function lockExists(): bool
    {
        return File::exists(self::lockPath());
    }

    /**
     * The lock file alone proves nothing: it lives in a public directory and
     * can come back with a deployment. A site that was finalized, or that
     * already has an account, is installed whatever the lock says.
     */
    public static function isCompleted(): bool
    {
        return File::exists(self::completionMarkerPath()) || self::hasAccount();
    }

    public static function isPending(): bool
    {
        return self::lockExists() && ! self::isCompleted();
    }

    private static function hasAccount(): bool
    {
        try {
            $user = new User;

            return Schema::connection($user->getConnectionName())->hasTable($user->getTable())
                && User::withTrashed()->exists();
        } catch (Throwable) {
            // No usable database yet: expected during the first wizard steps.
            return false;
        }
    }
}
