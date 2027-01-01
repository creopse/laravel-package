<?php

namespace Creopse\Creopse\Helpers;

class PlainText
{
    /**
     * A text for a mail, whose Markdown would otherwise turn what a visitor
     * wrote into links or titles.
     */
    public static function toMail(string $text): string
    {
        $text = preg_replace_callback(
            '/[^\p{L}\p{N}\s.,;:?\'"@]/u',
            fn (array $sign) => '&#'.mb_ord($sign[0]).';',
            trim($text),
        );

        return str_replace(["\r\n", "\r", "\n"], '<br>', str_replace('"', '&quot;', (string) $text));
    }
}
