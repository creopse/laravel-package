<?php

namespace Creopse\Creopse\Enums;

enum LoginLogEvent: string
{
    case LOGIN = 'login';
    case LOGIN_FAILED = 'login-failed';
    case LOGIN_REFUSED = 'login-refused';
    case LOGOUT = 'logout';
    case CODE_SENT = 'code-sent';
    case CODE_NOT_SENT = 'code-not-sent';
    case CODE_FAILED = 'code-failed';
    case DEVICE_TRUSTED = 'device-trusted';
    case DEVICE_FORGOTTEN = 'device-forgotten';
    case PASSKEY_ADDED = 'passkey-added';
    case PASSKEY_REMOVED = 'passkey-removed';
    case AUTHENTICATOR_ADDED = 'authenticator-added';
    case AUTHENTICATOR_REMOVED = 'authenticator-removed';
    case RECOVERY_CODE_USED = 'recovery-code-used';
    case RECOVERY_CODES_RENEWED = 'recovery-codes-renewed';
    case PASSWORD_CHANGED = 'password-changed';
    case PASSWORD_RESET = 'password-reset';
    case EMAIL_CHANGED = 'email-changed';
    case TWO_FACTOR_ENABLED = 'two-factor-enabled';
    case TWO_FACTOR_DISABLED = 'two-factor-disabled';
}
