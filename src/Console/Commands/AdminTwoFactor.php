<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Services\LoginCodes;

class AdminTwoFactor extends CreopseCommand
{
    protected $signature = 'creopse:admin-two-factor {state : off, to sign in again without a code}';

    protected $description = 'Stop asking for a code by e-mail, when the e-mails of the site no longer arrive';

    /**
     * Turning it on goes through the admin panel, which checks that the
     * e-mails arrive.
     */
    public function handle(): int
    {
        if ($this->argument('state') !== 'off') {
            $this->error('Only "off" is accepted. Turn the code on from the settings of the admin panel.');

            return self::FAILURE;
        }

        LoginCodes::setEnabled(false);
        $this->info('The admin panel no longer asks for a code. Turn it on again from its settings.');

        return self::SUCCESS;
    }
}
