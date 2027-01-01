<?php

namespace Creopse\Creopse\Models;

use Illuminate\Database\Eloquent\Model;

class AppSetting extends Model
{
    /** A comment waits for a moderator before the site shows it */
    public const APPROVE_COMMENTS = 'approveComments';

    /** An address gets no campaign before the link sent to it is used */
    public const CONFIRM_NEWSLETTER = 'confirmNewsletterEmails';

    /** Each language of the site has its own addresses */
    public const LANGUAGE_ADDRESSES = 'languageAddresses';

    /** The one whose addresses do not name the language */
    public const DEFAULT_LANGUAGE = 'defaultLanguage';

    protected $guarded = [];

    /**
     * Whether a setting of yes or no is on.
     */
    public static function isOn(string $key, bool $default): bool
    {
        $value = self::where('key', $key)->value('value');

        return $value === null ? $default : in_array($value, ['1', 'true'], true);
    }
}
