<?php

namespace Creopse\Creopse\Services;

use ParagonIE\ConstantTime\Base32;

/**
 * The six digits of an authenticator app, which change every 30 seconds
 * (RFC 6238, with what every app knows: SHA-1, six digits, 30 seconds).
 */
class Totp
{
    public const PERIOD = 30;

    public static function secret(): string
    {
        return Base32::encodeUpperUnpadded(random_bytes(20));
    }

    /**
     * What the QR code says to the app.
     */
    public static function uri(string $secret, string $site, string $account): string
    {
        // The colon separates the site from the account
        $site = trim(str_replace(':', ' ', $site));

        return 'otpauth://totp/'.rawurlencode($site).':'.rawurlencode($account)
            .'?secret='.$secret.'&issuer='.rawurlencode($site);
    }

    /**
     * The moment the code belongs to, or null for a wrong one. The clock of a
     * phone may be a little early or late.
     */
    public static function stepOf(string $secret, string $code): ?int
    {
        $now = intdiv(now()->getTimestamp(), self::PERIOD);
        $found = null;

        foreach ([$now - 1, $now, $now + 1] as $step) {
            if (hash_equals(self::at($secret, $step), $code)) {
                $found = $step;
            }
        }

        return $found;
    }

    public static function at(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), Base32::decodeUpper($secret), true);
        $number = unpack('N', $hash, ord($hash[19]) & 0xF)[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }
}
