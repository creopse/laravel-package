<?php

$guard = ['guard?' => 'enum(web|admin)'];
$device = ['deviceName?' => 'string', 'deviceId?' => 'string'];
$signedIn = ['user' => '@User', 'token?' => 'string # For the mobile applications only'];
$code = ['token' => 'string', 'email' => 'string # Where the code was sent, masked'];
$signInErrors = [
    403 => '`auth/code_required`, `auth/invalid_credentials`, `auth/user_disabled` or `auth/no_admin_access`. With `auth/code_required`, `data` holds the `token` and the `method` (`app` or `email`) for `POST /auth/login/code`',
    503 => '`auth/code_sending_failed`',
];
$provider = [200 => 'Signed in', 201 => 'Account created'];
$account = [
    'firstname' => 'string',
    'lastname' => 'string',
    'email' => 'string',
    'password' => 'string',
    'username?' => 'string?',
    'accountStatus?' => 'int # 0 disabled, 1 enabled',
    'avatar?' => 'string?',
    'preferences?' => 'any',
    'roles?' => '[string]? # Names of roles. One can only give the rights one has',
    'sendCredentialsEmail?' => 'bool # Sends the password to the person',
];
$rights = [403 => '`access/not_enough_rights`, `access/own_account`, `access/last_super_admin` or `access/protected`'];
$place = [
    'country?' => 'string?',
    'position?' => 'string?',
    'locality?' => 'string?',
    'administrativeArea?' => 'string?',
    'postalCode?' => 'string?',
    'name?' => 'string?',
    'subAdministrativeArea?' => 'string?',
    'isoCountryCode?' => 'string?',
    'subLocality?' => 'string?',
    'subThoroughfare?' => 'string?',
    'thoroughfare?' => 'string?',
    'street?' => 'string?',
];
$right = ['name' => 'string', 'displayName' => 'string', 'guardName' => 'enum(web|api|mobile|admin)', 'description?' => 'string?'];
$own = 'Its own account, or any with `view-users`.';

return [
    'Sign-in' => [
        'POST /auth/login' => [
            'Sign in with a password',
            'A browser gets a session, a mobile application gets a `token`.',
            'body' => ['id' => 'string # E-mail address or username', 'password' => 'string', 'remember?' => 'bool', ...$guard, ...$device],
            'returns' => $signedIn,
            'errors' => $signInErrors,
        ],
        'POST /auth/login/code' => [
            'Finish a sign-in with a code',
            'The code sent by e-mail, or the one of the authenticator app, or a recovery code.',
            'body' => ['token' => 'string', 'code' => 'string', 'rememberDevice?' => 'bool # No code on this browser for 30 days', ...$device],
            'returns' => $signedIn,
            'errors' => [403 => '`auth/code_verification_failed` or `auth/code_expired`', 429 => '`auth/too_many_codes`'],
        ],
        'POST /auth/login/code/resend' => ['Send the code by e-mail once more', 'body' => ['token' => 'string'], 'errors' => [403 => '`auth/code_expired`', 429 => '`auth/too_many_codes`: at most one a minute', 503 => '`auth/code_sending_failed`']],
        'POST /auth/passkeys/login/options' => ['Start a sign-in with a passkey', 'returns' => ['token' => 'string', 'options' => 'string # JSON for `navigator.credentials.get()`']],
        'POST /auth/passkeys/login' => [
            'Sign in with a passkey',
            'body' => ['token' => 'string', 'credential' => 'string # The answer of the browser, as JSON', 'remember?' => 'bool', ...$guard, ...$device],
            'returns' => $signedIn,
            'errors' => [403 => '`auth/passkey_refused`, `auth/passkey_expired`, `auth/passkey_unknown`, `auth/user_disabled` or `auth/no_admin_access`'],
        ],
        'POST /auth/register' => [
            'Create an account',
            'When the site is open to registrations.',
            'body' => [
                'firstname' => 'string',
                'lastname' => 'string',
                'email' => 'string',
                'password' => 'string',
                'passwordConfirmation' => 'string',
                'username?' => 'string',
                'avatar?' => 'string?',
                'preferences?' => 'any',
                'isUser?' => 'bool # Gives the role `user`',
                ...$guard,
                ...$device,
            ],
            'status' => $provider,
            'returns' => $signedIn,
            'errors' => [403 => '`auth/registration_disabled`'],
        ],
        'POST /auth/google' => ['Sign in or register with Google', 'body' => ['credential' => 'string # The identity token of Google', 'preferences?' => 'any', ...$guard, ...$device], 'status' => $provider, 'returns' => $signedIn, 'errors' => $signInErrors],
        'POST /auth/apple' => ['Sign in or register with Apple', 'body' => ['identityToken' => 'string', 'firstname?' => 'string', 'lastname?' => 'string', 'preferences?' => 'any', ...$guard, ...$device], 'status' => $provider, 'returns' => $signedIn, 'errors' => $signInErrors],
        'POST /auth/phone' => [
            'Send a code to a phone',
            'The answer is the same when no account has this number.',
            'body' => ['phone' => 'string', 'allowRegistration?' => 'bool', 'firstname?' => 'string', 'lastname?' => 'string', 'preferences?' => 'any', ...$guard],
            'errors' => [403 => '`auth/method_disabled`'],
        ],
        'POST /auth/phone/verify' => ['Sign in or register with the code sent to a phone', 'body' => ['phone' => 'string', 'code' => 'string', ...$guard, ...$device], 'status' => $provider, 'returns' => $signedIn, 'errors' => $signInErrors],
        'POST /auth/send-password-link' => ['Send a link to choose a new password', 'The answer is the same when no account has this address.', 'body' => ['email' => 'string']],
        'POST /auth/reset-password' => [
            'Choose a new password with the link',
            'body' => ['token' => 'string', 'email' => 'string', 'password' => 'string', 'passwordConfirmation' => 'string'],
            'errors' => [422 => '`form/invalid_data` or `auth/invalid_token`'],
        ],
        'GET /auth/logout/{guard?}' => ['Sign out', '`guard` is the one of the sign-in, `web` without it.'],
    ],

    'Own account' => [
        'POST /auth/edit-password' => ['Change the password', 'Signs out the other devices.', 'body' => ['currentPassword' => 'string', 'newPassword' => 'string', 'newPasswordConfirmation' => 'string'], 'errors' => [403 => '`auth/wrong_password`']],
        'POST /auth/edit-email' => ['Change the e-mail address', 'body' => ['email' => 'string', 'currentPassword' => 'string'], 'errors' => [403 => '`auth/wrong_password`']],
        'POST /auth/edit-username' => ['Change the username', 'body' => ['username' => 'string']],
        'PUT /users/self/{user}' => [
            'Change its own profile',
            'body' => ['firstname?' => 'string', 'lastname?' => 'string', 'phone?' => 'string?', 'address?' => 'string?', 'avatar?' => 'string?', 'location?' => 'any', 'preferences?' => 'any'],
            'returns' => '@User',
            'errors' => [403 => 'The account of someone else'],
        ],
        'GET /auth/send-verification-email' => ['Send the link that confirms the e-mail address', 'errors' => [422 => '`auth/email_already_verified`']],
        'GET /auth/verify-email/{id}/{hash}' => [
            'Confirm the e-mail address',
            'query' => ['expires' => 'int', 'signature' => 'string'],
            'returns' => ['user' => '@User'],
            'errors' => [403 => '`auth/invalid_token`', 422 => '`auth/email_already_verified`'],
        ],
        'GET /auth/disable-account' => ['Disable its own account', 'Signs out everywhere. Only someone who manages the users can enable it again.'],
        'POST /auth/profile' => ['Add a profile to an account', 'body' => ['id' => 'int # The account', 'type' => 'string # Class of the profile', 'profileData' => 'any'], 'returns' => '@User', 'errors' => [404 => '`auth/profile_type_not_found`, `auth/profile_not_found` or `auth/user_not_found`', 409 => '`auth/profile_already_exists`']],
        'PUT /auth/profile/{id}' => ['Change a profile', 'body' => ['type' => 'string # Class of the profile', 'profileData' => 'any'], 'returns' => 'json', 'errors' => [404 => '`auth/profile_type_not_found` or `auth/profile_not_found`']],

        'GET /auth/tokens/{name}' => ['Its access tokens of this name', 'returns' => [['id' => 'int', 'tokenableType' => 'string', 'tokenableId' => 'int', 'name' => 'string', 'abilities' => '[string]', 'lastUsedAt' => 'datetime?', 'expiresAt' => 'datetime?', 'createdAt' => 'datetime?', 'updatedAt' => 'datetime?']]],
        'GET /auth/tokens/create/{name}' => ['Create an access token', 'The token is only shown once.', 'returns' => ['token' => 'string']],
        'POST /auth/tokens/revoke/{id}' => ['Revoke an access token'],

        'GET /sessions' => [
            'Where the account is signed in',
            'returns' => [['id' => 'any', 'type' => 'enum(web|mobile)', 'deviceName' => 'string', 'ipAddress' => 'string?', 'lastActive' => 'string', 'lastActivity' => 'int? # Unix time', 'isCurrent' => 'bool']],
        ],
        'DELETE /sessions/{type}/{id}' => ['Sign out a device', '`type` is `web` or `mobile`.', 'errors' => [400 => 'The current session, or an unknown type']],
        'DELETE /sessions/revoke-all' => ['Sign out all the other devices'],
    ],

    'Two-factor authentication' => [
        'GET /auth/passkeys' => ['Its passkeys', 'returns' => '[@Passkey]'],
        'POST /auth/passkeys/options' => ['Start adding a passkey', 'body' => ['currentPassword' => 'string'], 'returns' => ['token' => 'string', 'options' => 'string # JSON for `navigator.credentials.create()`'], 'errors' => [403 => '`auth/wrong_password` or `auth/too_many_passkeys`']],
        'POST /auth/passkeys' => ['Add a passkey', 'body' => ['token' => 'string', 'credential' => 'string # The answer of the browser, as JSON', 'name?' => 'string?'], 'status' => 201, 'returns' => '@Passkey', 'errors' => [403 => '`auth/passkey_refused` or `auth/passkey_expired`']],
        'PUT /auth/passkeys/{id}' => ['Rename a passkey', 'body' => ['name' => 'string']],
        'DELETE /auth/passkeys/{id}' => ['Remove a passkey'],
        'GET /auth/authenticator' => ['Whether an authenticator app is on', 'returns' => ['enabled' => 'bool', 'recoveryCodesLeft' => 'int', 'lastUsedAt' => 'datetime?', 'createdAt' => 'datetime?']],
        'POST /auth/authenticator/start' => ['Start adding an authenticator app', 'Valid for 15 minutes.', 'body' => ['currentPassword' => 'string'], 'returns' => ['secret' => 'string', 'uri' => 'string # To show as a QR code'], 'errors' => [403 => '`auth/wrong_password`', 409 => 'An app is already on']],
        'POST /auth/authenticator' => ['Turn the app on with a first code', 'The recovery codes are only shown once.', 'body' => ['code' => 'string'], 'status' => 201, 'returns' => ['recoveryCodes' => '[string]'], 'errors' => [403 => '`auth/code_verification_failed` or `auth/code_expired`']],
        'POST /auth/authenticator/recovery-codes' => ['Replace the recovery codes', 'body' => ['currentPassword' => 'string'], 'returns' => ['recoveryCodes' => '[string]'], 'errors' => [403 => '`auth/wrong_password`']],
        'POST /auth/authenticator/remove' => ['Remove the app', 'body' => ['currentPassword' => 'string'], 'errors' => [403 => '`auth/wrong_password`']],
        'GET /auth/trusted-devices' => ['The browsers that no longer ask for a code', 'returns' => [['id' => 'int', 'name' => 'string', 'ipAddress' => 'string?', 'lastUsedAt' => 'datetime?', 'expiresAt' => 'datetime?', 'isCurrent' => 'bool']]],
        'DELETE /auth/trusted-devices/{id}' => ['Ask this browser for a code again'],
        'POST /auth/two-factor/send-code' => ['Start turning on the codes by e-mail, for the whole admin interface', 'returns' => $code, 'errors' => [429 => '`auth/too_many_codes`', 503 => '`auth/code_sending_failed`']],
        'POST /auth/two-factor/enable' => ['Turn on the codes by e-mail', 'body' => ['token' => 'string', 'code' => 'string'], 'errors' => [403 => '`auth/code_verification_failed` or `auth/code_expired`']],
        'POST /auth/two-factor/disable' => ['Turn off the codes by e-mail', 'body' => ['currentPassword' => 'string'], 'errors' => [403 => '`auth/wrong_password`']],
    ],

    'Users' => [
        'GET /users' => [
            'The accounts',
            'The filters need `pageSize`.',
            'query' => ['profileTypes' => '[string]', 'roles' => '[string]', 'sortBy' => 'enum(name|accountStatus)', 'sortDirection' => 'enum(asc|desc)', 'pageSize' => 'int', 'page' => 'int', 'query' => 'string'],
            'returns' => 'list(users:@User)',
        ],
        'GET /users/{user}' => ['An account', $own, 'returns' => '@User'],
        'POST /users' => ['Create an account', 'body' => $account, 'status' => 201, 'returns' => '@User', 'errors' => $rights + [409 => '`user/deleted_account`: a deleted account has this address. `data` holds its `id`, to restore it']],
        'PUT /users/{user}' => [
            'Change an account',
            '`password` only counts with `sendCredentialsEmail`.',
            'body' => [...array_combine(array_map(fn ($key) => rtrim($key, '?').'?', array_keys($account)), $account), 'phone?' => 'string?', 'address?' => 'string?'],
            'returns' => '@User',
            'errors' => $rights,
        ],
        'DELETE /users/{user}' => ['Delete an account', 'errors' => $rights],
        'POST /users/{user}/restore' => ['Restore a deleted account', 'returns' => '@User', 'errors' => $rights],
        'POST /users/import' => [
            'Create several accounts',
            'Skips the addresses that already have an account.',
            'body' => [
                'users' => [['firstname' => 'string', 'lastname' => 'string', 'email' => 'string', 'username?' => 'string?']],
                'profileType?' => 'string',
                'preferences?' => 'any',
                'sendCredentialsEmail?' => 'bool',
            ],
            'status' => 201,
            'returns' => '[@User]',
        ],
        'POST /users/list' => ['Several accounts, by id', 'body' => ['ids' => '[int]'], 'returns' => '[@User]'],
        'GET /users/search/{query?}' => ['Find accounts by name, username or e-mail address', 'returns' => '[@User]'],
        'GET /users/type/administrators' => ['The accounts that have an administrator profile', 'returns' => '[@User]'],
        'GET /user/email/{email}' => ['An account by its e-mail address', $own, 'returns' => '@User'],
        'GET /user/phone/{phone}' => ['An account by its phone number', $own, 'returns' => '@User'],
        'GET /user/username/{username}' => ['An account by its username', $own, 'returns' => '@User'],

        'GET /user/devices/{user?}' => ['The devices of an account', $own, 'returns' => '[@UserDevice]'],
        'GET /user-devices' => ['All the devices', 'returns' => '[@UserDevice]'],
        'GET /user-devices/{user_device}' => ['A device', $own, 'returns' => '@UserDevice'],
        'POST /user-devices' => ['Record a device', $own, 'body' => ['userId' => 'int', 'deviceId' => 'string', 'isActive' => 'bool', 'data?' => 'any'], 'status' => 201, 'returns' => '@UserDevice'],
        'PUT /user-devices/{user_device}' => ['Change a device', $own, 'body' => ['deviceId?' => 'string', 'isActive?' => 'bool', 'data?' => 'any'], 'returns' => '@UserDevice'],
        'DELETE /user-devices/{user_device}' => ['Delete a device', $own],

        'GET /user/sessions/{user?}' => ['The sign-ins of an account', $own, 'returns' => '[@UserSession]'],
        'GET /user-sessions' => ['All the sign-ins', 'returns' => '[@UserSession]'],
        'GET /user-sessions/{user_session}' => ['A sign-in', $own, 'returns' => '@UserSession'],
        'DELETE /user-sessions/{user_session}' => ['Delete a sign-in', $own],

        'GET /user/place/{user?}' => ['Where the person of an account is', $own, 'The answer has no `data` when it is not known.', 'returns?' => '@UserPlace'],
        'GET /user-place' => ['All the places', 'returns' => '[@UserPlace]'],
        'GET /user-place/{user_place}' => ['A place', $own, 'returns' => '@UserPlace'],
        'POST /user-place' => ['Record the place of an account', $own, 'body' => ['userId' => 'int', ...$place], 'status' => 201, 'returns' => '@UserPlace'],
        'PUT /user-place/{user_place}' => ['Change a place', $own, 'body' => $place, 'returns' => '@UserPlace'],
        'DELETE /user-place/{user_place}' => ['Delete a place', $own],
    ],

    'Roles and permissions' => [
        'GET /roles' => ['The roles with their permissions', 'returns' => '[@Role]'],
        'GET /roles/{role}' => ['A role', 'returns' => '@Role'],
        'POST /roles' => ['Create a role', 'body' => [...$right, 'permissions?' => [['name' => 'string']]], 'status' => 201, 'returns' => '@Role', 'errors' => $rights],
        'PUT /roles/{role}' => ['Change a role', 'body' => [...$right, 'permissions?' => [['name' => 'string']]], 'returns' => '@Role', 'errors' => $rights],
        'DELETE /roles/{role}' => ['Delete a role', 'errors' => $rights],
        'GET /permissions' => ['The permissions', 'returns' => '[@Permission]'],
        'GET /permissions/{permission}' => ['A permission', 'returns' => '@Permission'],
        'POST /permissions' => ['Create a permission', 'body' => $right, 'status' => 201, 'returns' => '@Permission'],
        'PUT /permissions/{permission}' => ['Change a permission', 'body' => $right, 'returns' => '@Permission', 'errors' => $rights],
        'DELETE /permissions/{permission}' => ['Delete a permission', 'errors' => $rights],
        'GET /roles/user/{user?}' => ['The roles of an account', $own, 'returns' => '[@Role]'],
        'GET /user/roles/{user?}' => ['The roles of an account, without their permissions', $own, 'returns' => '[@Role]'],
        'GET /permissions/user/{user?}' => ['The permissions given directly to an account', $own, 'returns' => '[@Permission]'],
        'GET /user/permissions/{user?}' => ['The permissions given directly to an account', 'Same as `/permissions/user`.', 'returns' => '[@Permission]'],
    ],
];
