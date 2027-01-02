<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Models\User;
use Creopse\Creopse\Services\Authenticators;

class RemoveAuthenticator extends CreopseCommand
{
    protected $signature = 'creopse:remove-authenticator {account : the e-mail address or the username}';

    protected $description = 'Remove the authenticator app of an account, when its owner lost it with the recovery codes';

    public function handle(): int
    {
        $account = (string) $this->argument('account');
        $user = User::where('email', $account)->first() ?? User::where('username', $account)->first();

        if (! $user) {
            $this->error('No account has this e-mail address or username.');

            return self::FAILURE;
        }

        if (! Authenticators::remove($user)) {
            $this->info('This account has no authenticator app.');

            return self::SUCCESS;
        }

        $this->info('The app is removed. The account signs in with its password again'.($user->email ? ', and its owner is told by e-mail.' : '.'));

        return self::SUCCESS;
    }
}
