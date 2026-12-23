<?php

namespace Creopse\Creopse\Helpers;

class UsernameRule
{
    /**
     * No "@": the sign-in takes an e-mail address or a username, and the
     * address of someone else as a username would get in the way of their
     * sign-in.
     *
     * @return array<int, string>
     */
    public static function rules(): array
    {
        return ['string', 'max:255', 'not_regex:/@/', 'unique:users'];
    }
}
