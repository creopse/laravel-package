<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The message of a campaign for one recipient.
 *
 * @property int $id
 * @property int $newsletter_send_id
 * @property string $type
 * @property string $recipient
 * @property string $status
 * @property-read NewsletterSend|null $send
 */
class NewsletterDelivery extends Model
{
    public const EMAIL = 'email';

    public const PHONE = 'phone';

    public const PENDING = 'pending';

    // Taken by a process, which has not answered yet
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    // Not sent, because of the user or because the person has unsubscribed
    public const STOPPED = 'stopped';

    public const SKIPPED = 'skipped';

    public const UNFINISHED = [self::PENDING, self::SENDING];

    protected $guarded = [];

    /**
     * @return BelongsTo<NewsletterSend, $this>
     */
    public function send(): BelongsTo
    {
        return $this->belongsTo(NewsletterSend::class, 'newsletter_send_id');
    }
}
