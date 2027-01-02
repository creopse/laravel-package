<?php

namespace Creopse\Creopse\Console\Commands;

use Creopse\Creopse\Services\Webhooks\Webhooks;

class SendWebhooks extends CreopseCommand
{
    protected $signature = 'creopse:send-webhooks {--seconds=50 : How long to work at most}';

    protected $description = 'Send again the webhook messages that were not received (run every minute by the scheduler)';

    public function handle(Webhooks $webhooks): int
    {
        $webhooks->sendDue((int) $this->option('seconds'));

        return self::SUCCESS;
    }
}
