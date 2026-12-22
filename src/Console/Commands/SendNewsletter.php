<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Services\NewsletterSender;

class SendNewsletter extends CreopseCommand
{
    protected $signature = 'creopse:send-newsletter {--seconds=50 : How long to work at most}';

    protected $description = 'Send the messages of the launched newsletter campaigns (run every minute by the scheduler)';

    public function handle(NewsletterSender $sender): int
    {
        $sender->run((int) $this->option('seconds'));

        return self::SUCCESS;
    }
}
