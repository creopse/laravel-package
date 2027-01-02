<?php

namespace Creopse\Creopse\Enums;

enum ResponseErrorCode: string
{
    case FORM_INVALID_DATA = 'form/invalid_data';

    // Content
    case CONTENT_CHANGED = 'content/changed';

    case DRAFT_CHANGED = 'content/draft_changed';

    // Redirects
    case REDIRECT_SOURCE_REFUSED = 'redirect/source_refused';
    case REDIRECT_ALREADY_EXISTS = 'redirect/already_exists';
    case REDIRECT_LOOP = 'redirect/loop';

    // Newsletter
    case NEWSLETTER_ALREADY_SENDING = 'newsletter/already_sending';
    case NEWSLETTER_NO_RECIPIENT = 'newsletter/no_recipient';
    case REQUEST_PARAMS_MISSING = 'request/params_missing';
    case REQUEST_DATA_RETRIEVAL_FAILED = 'request/data_retrieval_failed';
    case REQUEST_DATA_ALREADY_EXISTS = 'request/data_already_exists';

    // INSTALLATION ERROR CODES
    case INSTALLATION_ALREADY_COMPLETED = 'installation/already_completed';
    case INSTALLATION_NO_ACCOUNT = 'installation/no_account';

    // DATABASE ERROR CODES
    case DATABASE_ACCESS_DENIED = 'database/access_denied';
    case DATABASE_UNREACHABLE = 'database/unreachable';
    case DATABASE_NOT_ALLOWED = 'database/not_allowed';
    case DATABASE_NOT_EMPTY = 'database/not_empty';

    // MAIL ERROR CODES
    case MAIL_ACCESS_DENIED = 'mail/access_denied';
    case MAIL_UNREACHABLE = 'mail/unreachable';
    case MAIL_REFUSED = 'mail/refused';
    case MAIL_NOT_CONFIGURED = 'mail/not_configured';

    // Translation of the texts
    case TRANSLATION_NOT_CONFIGURED = 'translation/not_configured';
    case TRANSLATION_KEY_REFUSED = 'translation/key_refused';
    case TRANSLATION_TOO_LONG = 'translation/too_long';
    case TRANSLATION_QUOTA = 'translation/quota';
    case TRANSLATION_UNREACHABLE = 'translation/unreachable';
    case TRANSLATION_FAILED = 'translation/failed';

    // Texts proposed by the assistant
    case ASSISTANT_NOT_CONFIGURED = 'assistant/not_configured';
    case ASSISTANT_KEY_REFUSED = 'assistant/key_refused';
    case ASSISTANT_MODEL_REFUSED = 'assistant/model_refused';
    case ASSISTANT_NO_CREDIT = 'assistant/no_credit';
    case ASSISTANT_LIMIT_REACHED = 'assistant/limit_reached';
    case ASSISTANT_BUSY = 'assistant/busy';
    case ASSISTANT_UNREACHABLE = 'assistant/unreachable';
    case ASSISTANT_FAILED = 'assistant/failed';
    case ASSISTANT_REFUSED = 'assistant/refused';
    case ASSISTANT_IMAGE_NOT_READ = 'assistant/image_not_read';
    case ASSISTANT_NO_TEXT = 'assistant/no_text';

    // AUTH ERROR CODES
    case AUTH_LOGIN_FAILED = 'auth/login_failed';
    case AUTH_REGISTRATION_FAILED = 'auth/registration_failed';
    case AUTH_REGISTRATION_DISABLED = 'auth/registration_disabled';
    case AUTH_METHOD_DISABLED = 'auth/method_disabled';
    case AUTH_MISSING_DATA = 'auth/missing_data';
    case AUTH_WRONG_PASSWORD = 'auth/wrong_password';
    case AUTH_INVALID_CREDENTIALS = 'auth/invalid_credentials';
    case AUTH_NO_ADMIN_ACCESS = 'auth/no_admin_access';
    case AUTH_USER_DISABLED = 'auth/user_disabled';
    case AUTH_USER_NOT_FOUND = 'auth/user_not_found';
    case AUTH_PROFILE_TYPE_NOT_FOUND = 'auth/profile_type_not_found';
    case AUTH_EMAIL_ALREADY_USED = 'auth/email_already_used';
    case AUTH_EMAIL_ALREADY_VERIFIED = 'auth/email_already_verified';
    case AUTH_PROFILE_ALREADY_EXISTS = 'auth/profile_already_exists';
    case AUTH_PROFILE_NOT_FOUND = 'auth/profile_not_found';
    case AUTH_INVALID_TOKEN = 'auth/invalid_token';
    case AUTH_CODE_SENDING_FAILED = 'auth/code_sending_failed';
    case AUTH_CODE_VERIFICATION_FAILED = 'auth/code_verification_failed';
    case AUTH_CODE_EXPIRED = 'auth/code_expired';
    case AUTH_CODE_REQUIRED = 'auth/code_required';
    case AUTH_TOO_MANY_CODES = 'auth/too_many_codes';
    case AUTH_PASSKEY_REFUSED = 'auth/passkey_refused';
    case AUTH_PASSKEY_EXPIRED = 'auth/passkey_expired';
    case AUTH_PASSKEY_UNKNOWN = 'auth/passkey_unknown';
    case AUTH_TOO_MANY_PASSKEYS = 'auth/too_many_passkeys';

    // An address that belongs to a deleted account
    case USER_DELETED_ACCOUNT = 'user/deleted_account';

    // ACCESS ERROR CODES
    case ACCESS_NOT_ENOUGH_RIGHTS = 'access/not_enough_rights';
    case ACCESS_PROTECTED = 'access/protected';
    case ACCESS_OWN_ACCOUNT = 'access/own_account';
    case ACCESS_LAST_SUPER_ADMIN = 'access/last_super_admin';

    // Plugins
    case PLUGIN_INVALID = 'plugin/invalid';
    case PLUGIN_OTHER = 'plugin/other';
    case PLUGIN_BROKEN = 'plugin/broken';
    case PLUGIN_MIGRATION_FAILED = 'plugin/migration_failed';
    case PLUGIN_NEEDS_CORE = 'plugin/needs_core';
    case PLUGIN_NEEDS = 'plugin/needs';
    case PLUGIN_NEEDED_BY = 'plugin/needed_by';
}
