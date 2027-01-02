<?php

use Creopse\Creopse\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Creopse Configuration
    |--------------------------------------------------------------------------
    |
    | This file contains the configuration options for the Creopse package.
    | You can customize these settings to suit your application's needs.
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Admin Panel Address
    |--------------------------------------------------------------------------
    |
    | Where the links of the e-mails sent to those who manage the site lead. On
    | the domain of the site, the base path of the panel is added to it.
    |
    | Default: null (the panel is on the domain of the site)
    |
    */
    'admin_url' => env('ADMIN_URL'),

    /*
    |--------------------------------------------------------------------------
    | User Model
    |--------------------------------------------------------------------------
    |
    | Specifies the user model class that the package should use.
    | This is typically used for authentication, relationships, or other
    | user-related functionality.
    |
    | Default: \Creopse\Creopse\Models\User::class
    |
    */
    'user_model' => User::class,

    /*
    |--------------------------------------------------------------------------
    | Seed Default Data
    |--------------------------------------------------------------------------
    |
    | Determines whether the package should seed default data into the database
    | when running migrations or seeders.
    |
    | Set this to `true` to enable seeding of default data, or `false` to
    | disable it.
    |
    | Default: true
    |
    */
    'seed_default_data' => true,

    /*
    |--------------------------------------------------------------------------
    | Rate Limit
    |--------------------------------------------------------------------------
    |
    | Specifies the maximum number of requests allowed per minute for routes
    | or features protected by rate limiting.
    |
    | This value can be overridden by the `CREOPSE_RATE_LIMIT` environment
    | variable.
    |
    | Default: 600 (requests per minute)
    |
    */
    'rate_limit' => env('CREOPSE_RATE_LIMIT', 600),

    /*
    |--------------------------------------------------------------------------
    | Rate Limit By
    |--------------------------------------------------------------------------
    |
    | Specifies the criteria for applying rate limits. This can be either:
    | - 'ip': Rate limit by the client's IP address.
    | - 'user': Rate limit by the authenticated user.
    |
    | Default: 'ip'
    |
    */
    'rate_limit_by' => 'ip', // or 'user'

    /*
    |--------------------------------------------------------------------------
    | Forms of the Site
    |--------------------------------------------------------------------------
    |
    | What the visitors can send to the user-editable content models. The
    | limits also count the comments of the news.
    |
    | - per_minute, per_hour: how many forms one visitor can send, counted by
    |   account, or by IP address for a guest. 0 removes the limit. Behind a
    |   proxy that is not declared as trusted in Laravel, all the visitors have
    |   the same address, and share the same limit.
    | - max_size_kb: the largest content of a form, in kilobytes. 0 removes it.
    | - check_required: refuses a form that leaves a required field empty.
    | - disk: the disk of config/filesystems.php that keeps the files joined to
    |   the messages. It must not be public.
    | - file_types: the accepted extensions, null for the usual documents and
    |   images.
    | - max_file_size_kb: the largest file, in kilobytes.
    |
    */
    'forms' => [
        'per_minute' => env('CREOPSE_FORMS_PER_MINUTE', 10),
        'per_hour' => env('CREOPSE_FORMS_PER_HOUR', 60),
        'max_size_kb' => env('CREOPSE_FORMS_MAX_SIZE_KB', 256),
        'check_required' => env('CREOPSE_FORMS_CHECK_REQUIRED', true),
        'disk' => env('CREOPSE_FORMS_DISK', 'local'),
        'file_types' => null,
        'max_file_size_kb' => env('CREOPSE_FORMS_MAX_FILE_SIZE_KB', 10240),
    ],

    /*
    |--------------------------------------------------------------------------
    | Passkeys
    |--------------------------------------------------------------------------
    |
    | The domain the passkeys are made for. By default, the one of the page:
    | a passkey made on www.example.com does not work on example.com. Set
    | "example.com" here for both. Changing it makes the existing ones useless.
    |
    */
    'passkeys' => [
        'domain' => env('CREOPSE_PASSKEYS_DOMAIN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | The messages sent to other tools when something happens on the site.
    |
    | - allow_private: also calls plain HTTP addresses and the servers of the
    |   inside network, this one included. Only for a development site: whoever
    |   manages the settings could otherwise reach them.
    | - keep_days: how long what was sent is kept, to look into a problem.
    |
    */
    'webhooks' => [
        'allow_private' => env('CREOPSE_WEBHOOKS_ALLOW_PRIVATE', false),
        'keep_days' => env('CREOPSE_WEBHOOKS_KEEP_DAYS', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Response Compression
    |--------------------------------------------------------------------------
    |
    | Controls automatic HTTP response compression. When enabled, the middleware
    | negotiates the best available algorithm (Brotli > Gzip > Deflate) based
    | on the client's Accept-Encoding header.
    |
    | Brotli requires the ext-brotli PECL extension and HTTPS.
    | Gzip and Deflate require ext-zlib (bundled with PHP by default).
    |
    */
    'compression' => [

        /*
        | Enable or disable response compression entirely.
        | Set to false if compression is already handled upstream (Nginx, Caddy, CloudFront...).
        */
        'enabled' => env('CREOPSE_COMPRESSION', true),

        /*
        | Compression level applied to all algorithms.
        |
        | Gzip / Deflate : 0 (no compression) → 9 (maximum)
        | Brotli         : 0 (no compression) → 11 (maximum)
        |
        | Level 5 is the recommended sweet spot for real-time PHP responses.
        | Higher levels yield diminishing returns and increase CPU overhead.
        */
        'level' => env('CREOPSE_COMPRESSION_LEVEL', 5),

        /*
        | Minimum response size in bytes required to trigger compression.
        |
        | Compressing small payloads is counterproductive — the compression
        | headers alone can outweigh the size reduction.
        | Default: 1024 bytes (1 KB).
        */
        'min_length' => env('CREOPSE_COMPRESSION_MIN_LENGTH', 1024),

    ],

    /*
    |--------------------------------------------------------------------------
    | Media Library Uploads
    |--------------------------------------------------------------------------
    |
    | The media library intentionally accepts any file type - it's a general
    | purpose asset store, not an image-only uploader. `max_size` is a
    | disk-exhaustion guard, not a content restriction: it caps how large a
    | single upload can be, in kilobytes (same unit as Laravel's `max:`
    | validation rule). The default is generous enough for typical video
    | assets; raise or lower it via `CREOPSE_UPLOAD_MAX_SIZE_KB` to match
    | your own hosting limits (php.ini's `upload_max_filesize`/`post_max_size`
    | still apply on top of this and may need adjusting too).
    |
    | Default: 512000 (500 MB)
    |
    */
    'uploads' => [
        'max_size' => env('CREOPSE_UPLOAD_MAX_SIZE_KB', 512000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | The disk of config/filesystems.php that keeps the backups. It must not
    | be the public one: a backup holds the whole database. With a disk on
    | another server (`s3`...), the backups survive the loss of this one.
    |
    | Default: 'local' (the `storage/app` folder of the site)
    |
    */
    'backups' => [
        'disk' => env('CREOPSE_BACKUPS_DISK', 'local'),
    ],

    /*
    |--------------------------------------------------------------------------
    | WebP Copies of the Images
    |--------------------------------------------------------------------------
    |
    | Each JPEG, PNG or WebP image sent to the site gets lighter WebP copies: one
    | in the original size, up to max_width pixels wide, and one in each size of
    | config/thumbnail_sizes.php. The image itself is kept as it is.
    |
    | After changing these values, run:
    | php artisan creopse:generate-thumbnails --force
    |
    */
    'images' => [
        'webp' => env('CREOPSE_IMAGES_WEBP', true),
        'webp_quality' => env('CREOPSE_IMAGES_WEBP_QUALITY', 82),
        'max_width' => env('CREOPSE_IMAGES_MAX_WIDTH', 1920),
    ],

    /*
    |--------------------------------------------------------------------------
    | Phone Authentication Provider
    |--------------------------------------------------------------------------
    |
    | The SMS provider used by /auth/phone, among those PhoneVerifierResolver
    | knows - currently 'twilio', whose credentials live in
    | config/services.php. When left empty, the first configured one is
    | used. Phone authentication answers only once a provider is configured
    | - like Google and Apple sign-in, which need GOOGLE_CLIENT_ID and
    | APPLE_CLIENT_ID.
    |
    | Default: null (first configured provider)
    |
    */
    'phone_auth_provider' => env('CREOPSE_PHONE_AUTH_PROVIDER'),

    /*
    |--------------------------------------------------------------------------
    | Content Versions
    |--------------------------------------------------------------------------
    |
    | How many versions of each article, content model item, page and page
    | section are kept. The oldest ones are deleted. 0 turns the history off.
    |
    | Default: 30
    |
    */
    'content_versions' => env('CREOPSE_CONTENT_VERSIONS', 30),

    /*
    |--------------------------------------------------------------------------
    | Bug Reports
    |--------------------------------------------------------------------------
    |
    | Who receives the reports sent from the "About" page of the panel. When
    | left empty, no report can be sent.
    |
    */
    'bug_report_email' => env('CREOPSE_BUG_REPORT_EMAIL', 'noegnanih@gmail.com'),

];
