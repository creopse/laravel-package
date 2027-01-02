<?php

namespace Creopse\Creopse\Enums;

enum WebhookStatus: string
{
    /** Waits for its first attempt, or for the next one */
    case PENDING = 'pending';

    case DELIVERED = 'delivered';

    /** Given up after the last attempt */
    case FAILED = 'failed';
}
