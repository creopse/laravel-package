<?php

namespace Creopse\Creopse\Jobs;

use Creopse\Creopse\Services\Webhooks\Webhooks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The first attempt. The next ones are made by `creopse:send-webhooks`.
 */
class SendWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(Webhooks $webhooks): void
    {
        $webhooks->attempt($this->deliveryId);
    }
}
