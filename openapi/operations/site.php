<?php

use Creopse\Creopse\Tests\Support\OpenApi\Crud;

$form = ['title' => 'text', 'fields' => '[@FormField]', 'settings?' => 'json # `submitLabel`, `successMessage`, `recipients`', 'name?' => 'string # The former one still works after a change', 'isActive?' => 'bool'];
$filters = ['formId' => 'int', 'status' => 'enum(new|read|done|spam) # All but the spam without it', 'query' => 'string', 'from' => 'date', 'to' => 'date'];
$campaign = ['title' => 'string', 'subject' => 'text', 'content' => 'text', 'rawContent' => 'string', 'recipients' => '[string]'];
$mail = ['host' => 'string', 'port' => 'int', 'username?' => 'string?', 'password?' => 'string? # The saved one is kept without it', 'fromAddress' => 'string', 'fromName' => 'string'];
$mailErrors = [503 => '`mail/access_denied`, `mail/unreachable` or `mail/refused`'];
$webhook = ['name' => 'string', 'url' => 'string # Starts with `https://`', 'events' => '[string] # `form.message`, `comment.created`, `user.registered`, and `created`, `updated`, `deleted` after `article.`, `page.` or `item.`, with also `published` and `unpublished` for the articles and the items', 'isActive?' => 'bool'];
$plugin = ['status' => 'string', 'id' => 'string', 'version?' => 'string'];
$pluginErrors = [422 => '`plugin/invalid`, `plugin/other`, `plugin/broken`, `plugin/needs_core`, `plugin/needs` or `plugin/needed_by`'];

$assistantErrors = fn (string $about) => [
    422 => $about.'. `assistant/refused`: the assistant declined to write it',
    503 => '`assistant/not_configured`, `assistant/key_refused`, `assistant/model_refused` (the key does not give access to the model), `assistant/no_credit`, `assistant/limit_reached` (the monthly limit of the settings), `assistant/busy`, `assistant/unreachable` or `assistant/failed`',
];

return [
    'Forms' => [
        'GET /site-forms/{name}' => ['A form to show on the site', 'Only if it is active. `name` can be a former one.', 'returns' => '@SiteForm'],
        'POST /site-forms/{name}/messages' => [
            'Send a form from the site',
            'In `multipart/form-data` when the form has files: `values[cv]`.',
            'body' => [
                'values' => 'json # The answers, by `key` of field',
                'locale?' => 'string # Language of the error messages, `fr` or `en`',
                'page?' => 'string # Where the form was',
                'trap?' => 'string? # The hidden field that only robots fill. Leave it empty',
            ],
            'status' => 201,
            'errors' => [422 => '`form/invalid_data`, with the errors by field'],
        ],
        'GET /forms' => ['The forms', 'returns' => '[@Form]'],
        'POST /forms' => ['Create a form', 'body' => $form, 'status' => 201, 'returns' => '@Form'],
        'PUT /forms/{form}' => ['Change a form', 'body' => $form, 'returns' => '@Form'],
        'DELETE /forms/{form}' => ['Delete a form and its messages'],
        'GET /forms/{form}/export' => ['Export the messages of a form, in CSV', 'query' => ['language' => 'string', ...$filters], 'returns' => 'file'],
        'GET /form-messages' => [
            'The messages, the newest first',
            'query' => [...$filters, 'pageSize' => 'int', 'page' => 'int'],
            'returns' => ['items' => '[@FormMessage]', 'meta' => ['currentPage' => 'int', 'lastPage' => 'int', 'perPage' => 'int', 'total' => 'int']],
        ],
        'GET /form-messages/{formMessage}' => ['A message', 'returns' => '@FormMessage'],
        'PUT /form-messages/{formMessage}' => ['Change the status or the note of a message', 'body' => ['status?' => 'enum(new|read|done|spam)', 'note?' => 'string?'], 'returns' => '@FormMessage'],
        'PUT /form-messages' => ['Change the status of several messages', 'body' => ['ids' => '[int]', 'status' => 'enum(new|read|done|spam)']],
        'POST /form-messages/delete' => ['Delete several messages', 'body' => Crud::IDS],
        'GET /form-messages/{formMessage}/files/{key}' => ['Download a file sent with a message', 'returns' => 'file'],
    ],

    'Newsletter' => [
        'POST /newsletter/emails' => [
            'Subscribe an e-mail address',
            'The answer is the same when the address is already there. Who manages the content gets the whole subscriber, and 422 when it already exists.',
            'body' => ['email' => 'string'],
            'status' => 201,
            'returns' => '@NewsletterEmail|{email:string,needsConfirmation:bool}',
        ],
        'POST /newsletter/phones' => ['Subscribe a phone number', 'body' => ['phone' => 'string'], 'status' => 201, 'returns' => '@NewsletterPhone|{phone:string}'],
        ...Crud::subscribers('/newsletter/emails/{email}', 'e-mail address', 'email', 'NewsletterEmail'),
        ...Crud::subscribers('/newsletter/phones/{phone}', 'phone number', 'phone', 'NewsletterPhone'),
        ...Crud::of('/newsletter/campaigns/{campaign}', 'campaign', 'NewsletterCampaign', $campaign, isPaged: false),
        'PUT /newsletter/campaigns/{campaign}' => [
            'Change a campaign',
            'body' => Crud::optional($campaign),
            'returns' => '@NewsletterCampaign',
            'errors' => [409 => '`newsletter/already_sending`'],
        ],
        'POST /newsletter/campaigns/{campaign}/send' => [
            'Send a campaign',
            'body?' => ['onlyMissing?' => 'bool # Only to those the last sending did not reach'],
            'returns' => '@NewsletterCampaign',
            'errors' => [409 => '`newsletter/already_sending`', 422 => '`newsletter/no_recipient`'],
        ],
        'POST /newsletter/campaigns/{campaign}/stop' => ['Stop a sending', 'returns' => '@NewsletterCampaign'],
        'POST /newsletter/campaigns/{campaign}/test' => ['Send the campaign to its own address', 'returns' => ['email' => 'string'], 'errors' => [503 => 'The message could not be sent']],
    ],

    'Notifications' => [
        'GET /notifications' => ['Its notifications', 'query' => ['pageSize' => 'int', 'page' => 'int'], 'returns' => 'list(notifications:@Notification)'],
        'GET /notifications/unread' => ['Its unread notifications', 'returns' => '[@Notification]'],
        'GET /notifications/read' => ['Its read notifications', 'returns' => '[@Notification]'],
        'PUT /notifications/mark/{notification}' => ['Mark a notification as read'],
        'PUT /notifications/mark-all' => ['Mark all its notifications as read'],
        'DELETE /notifications/{notification}' => ['Delete a notification'],
    ],

    'Statistics' => [
        'GET /visits' => [
            'The visits of the last 30 days',
            'returns' => ['total' => 'int', 'period' => 'int', 'previousPeriod' => 'int', 'days' => [['date' => 'date', 'count' => 'int']], 'countries' => [['iso' => 'string?', 'count' => 'int']]],
        ],
        'GET /visitors' => ['The number of visitors', 'returns' => 'int'],
        'GET /pending-content' => ['The articles, drafts and comments that wait', 'A list is null when the account cannot open it.', 'returns' => ['articles' => 'json?', 'drafts' => 'json?', 'comments' => 'json?']],
        'GET /count/users' => ['The number of accounts', 'returns' => 'int'],
        'GET /count/administrators' => ['The number of accounts with an administrator profile', 'returns' => 'int'],
        'GET /count/others' => ['The number of other accounts', 'returns' => 'int'],
        'GET /count/news-articles' => ['The number of articles', 'returns' => 'int'],
        'GET /count/news-articles/status/{status}' => ['The number of articles with a status', 'returns' => 'int'],
        'GET /count/news-articles/author/{id}' => ['The number of articles of an author', 'returns' => 'int'],
        'GET /count/news-categories' => ['The number of news categories', 'returns' => 'int'],
        'GET /count/news-comments' => ['The number of comments', 'returns' => 'int'],
        'GET /count/news-tags' => ['The number of news tags', 'returns' => 'int'],
        'GET /count/media-files' => ['The number of media files', 'returns' => 'int'],
        'GET /count/media-files/type/{type}' => ['The number of media files of a type', 'returns' => 'int'],
        'GET /count/media-files/trashed' => ['The number of media files in the trash', 'returns' => 'int'],
    ],

    'Site settings' => [
        'GET /app-information' => ['The identity of the site: name, logo, contact details', 'returns' => '[@Setting]'],
        'PUT /app-information' => ['Change the identity of the site', 'body' => 'json # Values by key'],
        'GET /app-settings/public' => ['The settings that the pages need before the sign-in', 'returns' => '[@Setting]'],
        'GET /app-settings' => ['The settings', 'The keys of the translation services are only for who manages the settings.', 'returns' => '[@Setting]'],
        'PUT /app-settings' => ['Change the settings', 'All the values are checked before any is saved.', 'body' => 'json # Values by key'],
        'GET /mail-settings' => ['How the site sends its e-mails', 'returns' => ['configured' => 'bool', 'mailer' => 'string?', 'host' => 'string?', 'port' => 'int?', 'username' => 'string?', 'hasPassword' => 'bool', 'fromAddress' => 'string?', 'fromName' => 'string?']],
        'PUT /mail-settings' => ['Change how the site sends its e-mails', 'body' => [...$mail, 'currentPassword' => 'string'], 'errors' => [403 => '`auth/wrong_password`']],
        'POST /mail-settings/test' => ['Try mail settings without saving them', 'body' => [...$mail, 'to' => 'string', 'locale?' => 'enum(fr|en)?'], 'errors' => $mailErrors],
        'GET /login-logs' => [
            'The sign-in log',
            'query' => ['events' => '[string] # `login`, `login-failed`, `password-changed`…', 'pageSize' => 'int # 100 at most', 'page' => 'int'],
            'returns' => ['items' => [['id' => 'int', 'event' => 'string', 'userName' => 'string?', 'identifier' => 'string?', 'ipAddress' => 'string?', 'device' => 'string?', 'createdAt' => 'datetime?']], 'total' => 'int'],
        ],
    ],

    'Webhooks' => [
        'GET /webhooks' => ['The webhooks with their last delivery', 'returns' => '[@Webhook]'],
        'POST /webhooks' => ['Create a webhook', 'body' => $webhook, 'status' => 201, 'returns' => '@Webhook'],
        'PUT /webhooks/{webhook}' => ['Change a webhook', 'body' => $webhook, 'returns' => '@Webhook'],
        'DELETE /webhooks/{webhook}' => ['Delete a webhook'],
        'GET /webhooks/{webhook}/secret' => ['The secret that signs the deliveries', 'returns' => ['secret' => 'string']],
        'POST /webhooks/{webhook}/secret' => ['Renew the secret', 'returns' => ['secret' => 'string']],
        'GET /webhooks/{webhook}/deliveries' => ['The deliveries of a webhook, 20 at a time', 'query' => ['page' => 'int'], 'returns' => ['items' => '[@WebhookDelivery]', 'meta' => ['total' => 'int', 'lastPage' => 'int']]],
        'GET /webhook-deliveries/{delivery}' => ['A delivery', 'returns' => '@WebhookDelivery'],
        'POST /webhooks/{webhook}/test' => ['Send a test delivery', 'returns' => '@WebhookDelivery'],
        'POST /webhook-deliveries/{delivery}/resend' => ['Send a delivery again', 'returns' => '@WebhookDelivery', 'errors' => [409 => 'The delivery is under way, or the webhook is not active']],
    ],

    'Plugins' => [
        'GET /plugins' => ['The installed plugins', 'returns' => '[@PluginManifest]'],
        'GET /plugins/{id}' => ['A plugin', 'returns' => '@PluginManifest'],
        'GET /plugins/active' => ['The pages of the active plugins that the account can open', 'returns' => '[@PluginManifest]'],
        'POST /plugins/install' => ['Install a plugin', 'body' => ['plugin' => 'file # The archive of the plugin'], 'returns' => $plugin, 'errors' => [409 => 'The plugin is already installed'] + $pluginErrors],
        'POST /plugins/{id}/update' => ['Update a plugin', 'body' => ['plugin' => 'file # The archive of the plugin'], 'returns' => $plugin, 'errors' => $pluginErrors],
        'PUT /plugins/{id}/enable' => ['Enable a plugin', 'returns' => $plugin, 'errors' => [409 => 'The plugin is already enabled'] + $pluginErrors],
        'PUT /plugins/{id}/disable' => ['Disable a plugin', 'returns' => $plugin, 'errors' => [409 => 'The plugin is already disabled'] + $pluginErrors],
        'DELETE /plugins/{id}/uninstall' => ['Uninstall a plugin', 'query' => ['keep_data' => 'bool # Leaves its data in the database'], 'returns' => $plugin, 'errors' => $pluginErrors],
        'GET /plugins/{id}/settings' => ['The settings of a plugin', 'With `manage-app-settings`, or the permission that the plugin asks for.', 'returns' => '[@PluginSetting]'],
        'PUT /plugins/{id}/settings' => ['Change the settings of a plugin', 'With `manage-app-settings`, or the permission that the plugin asks for.', 'body' => ['values' => [['key' => 'string', 'value' => 'any']]], 'returns' => '[@PluginSetting]'],
    ],

    'Backups' => [
        'GET /backups' => [
            'The backups',
            'returns' => [
                'items' => [['name' => 'string', 'createdAt' => 'datetime', 'size' => 'int', 'media' => 'bool', 'origin' => 'string']],
                'state' => '@BackupState?',
                'settings' => '@BackupSettings',
                'schedulerRuns' => 'bool # Whether the scheduler of the site works',
                'hasMedia' => 'bool',
                'onThisServer' => 'bool',
                'freeSpace' => 'int?',
            ],
        ],
        'POST /backups' => ['Make a backup', 'It goes on after the answer: follow `state` with `GET /backups`.', 'body?' => ['media?' => 'bool # With the files of the site'], 'status' => 202, 'returns' => '@BackupState', 'errors' => [409 => 'A backup is already being made']],
        'PUT /backups/settings' => ['Change the automatic backups', 'body' => '@BackupSettings', 'returns' => '@BackupSettings'],
        'POST /backups/{name}/link' => ['Get a download link, valid for 2 minutes', 'returns' => ['path' => 'string']],
        'GET /backups/{name}/download' => ['Download a backup', 'With the link of `POST /backups/{name}/link`.', 'query' => ['expires' => 'int', 'signature' => 'string'], 'returns' => 'file', 'errors' => [403 => 'The link is no longer valid']],
        'DELETE /backups/{name}' => ['Delete a backup'],
    ],

    'Tools' => [
        'GET /search' => [
            'Find contents by name, among those the account can open',
            'A kind of content that it cannot open is left out.',
            'query' => ['query' => 'string'],
            'returns' => 'json # Lists by kind: `pages`, `articles`, `contentModels`, `items`, `menus`, `media`, `users`, `plugins`',
        ],
        'GET /translations/{locale}' => ['The translated texts of the site', 'returns' => 'json'],
        'POST /translate' => [
            'Translate a text with the service of the settings',
            'body' => ['text' => 'string # 10000 characters at most with the AI assistant', 'target' => 'string # Language, such as `fr`'],
            'returns' => ['text' => 'string'],
            'errors' => [503 => '`translation/not_configured`, `translation/key_refused`, `translation/quota`, `translation/too_long`, `translation/unreachable` or `translation/failed`. With the AI assistant, its own: `assistant/not_configured`, `assistant/key_refused`, `assistant/model_refused`, `assistant/no_credit`, `assistant/limit_reached`, `assistant/busy`, `assistant/unreachable`, `assistant/refused` or `assistant/failed`'],
        ],
        'GET /assistant/settings' => ['The settings of the AI assistant', 'The key is never given.', 'returns' => '@AssistantSettings'],
        'PUT /assistant/settings' => [
            'Change the settings of the AI assistant',
            'A new key is tried before it is saved.',
            'body' => [
                'apiKey?' => 'string? # Key of the provider. Missing, the one already there stays; empty, it is removed',
                'provider?' => 'enum(anthropic|openai) # That of the key. Missing, that of the model',
                'model' => 'enum(claude-opus-5-6|claude-sonnet-5-6|claude-haiku-5-5|gpt-6.2-sol|gpt-6.3-astra|gpt-6-luna) # It tells which provider is used',
                'monthlyLimit' => 'int # In dollars, 1 to 1000',
            ],
            'returns' => '@AssistantSettings',
            'errors' => [503 => 'The key could not be used: `assistant/key_refused`, `assistant/model_refused`, `assistant/busy`, `assistant/unreachable` or `assistant/failed`'],
        ],
        'GET /assistant/alt-estimate' => [
            'About what the alternative text of an image costs',
            'The average of the last ones with the model of the settings, or a usual price before the first.',
            'returns' => ['perImage' => 'number # In dollars', 'remaining' => 'number # Before the monthly limit, in dollars'],
        ],
        'POST /assistant/media-files/{mediaFile}/alt' => [
            'Propose the alternative text of an image',
            'Nothing is saved: send the text that suits you with `PUT /media-files/{mediaFile}`. Each request is paid by the site.',
            'returns' => ['alt' => '@AssistantTexts'],
            'errors' => $assistantErrors('`assistant/image_not_read`: not an image, or one that the server cannot read, such as an SVG'),
        ],
        'POST /assistant/pages/{page}/seo' => [
            'Propose the title and the description of a page for the search engines',
            'From the texts of the page as it is published. Nothing is saved: send the texts that suit you with `PUT /pages/{page}`. Each request is paid by the site.',
            'returns' => ['title' => '@AssistantTexts', 'description' => '@AssistantTexts'],
            'errors' => $assistantErrors('`assistant/no_text`: the page has no text'),
        ],
        'POST /assistant/write' => [
            'Propose another version of a text',
            'In the language of the text. Nothing is saved. Each request is paid by the site.',
            'body' => [
                'text' => 'string # 10000 characters at most',
                'action' => 'enum(correct|rephrase|shorten|simple|professional|warm)',
                'html?' => 'bool # Whether the text is HTML: the version is too',
                'previous?' => 'string? # A version that did not suit, to get another one',
            ],
            'returns' => ['text' => 'string'],
            'errors' => $assistantErrors('The data is not valid'),
        ],
        'POST /email' => [
            'Send an e-mail',
            'body' => [
                'subject' => 'string',
                'title' => 'string',
                'content' => 'string',
                'recipients' => '[string]',
                'from?' => 'string',
                'fromName?' => 'string',
                'replyTo?' => 'string',
                'replyToName?' => 'string',
                'queue?' => 'bool',
                'attachments?' => '[file]',
                'folder?' => 'string # Where the attachments are kept',
                'metadata?' => 'any',
                'tags?' => '[string]',
            ],
        ],
        'POST /sms' => ['Send a text message with Twilio', 'body' => ['content' => 'string', 'recipients' => '[string]', 'from?' => 'string', 'fromName?' => 'string'], 'returns' => '[string] # The ids of the messages'],
        'GET /bug-reports' => ['Whether a bug report can be sent', 'returns' => ['available' => 'bool']],
        'POST /bug-reports' => ['Report a bug to the maker of Creopse', 'body' => ['content' => 'string', 'version?' => 'string?'], 'errors' => [503 => '`mail/not_configured`, or why the message could not be sent']],
        'GET /data-changes' => ['When the contents last changed', 'To know whether a cached list is still good.', 'query' => Crud::SEARCH, 'returns' => 'list(items:@DataChange)'],
        'GET /data-changes/{data_change}' => ['A last change', 'returns' => '@DataChange'],
        'GET /data-changes/table/{tableName}' => ['The last change of a table', 'returns' => '@DataChange'],
    ],
];
