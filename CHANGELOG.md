# Changelog

## Unreleased

**Before you update**, fill in each form of the site once: the server now refuses a form that leaves empty a field that its content model marks as required. If a form lets it empty, make the field optional in the model, or set `CREOPSE_FORMS_CHECK_REQUIRED=false`.

### Added

- **The server checks the forms of the site.** What a visitor sends to a user-editable content model has to follow its data structure: the required fields, the numbers, and the addresses of the `email` fields. An empty form, or one over 256 KB, is refused. The answer is a `422` with the errors of each field, in the language of the browser. The fields that the model does not declare are still accepted.
- **A visitor can send 10 forms per minute and 60 per hour**, comments of the news included. Behind a proxy such as Cloudflare, declare it as trusted in Laravel: without that, all the visitors share the same limit. `CREOPSE_FORMS_PER_MINUTE` and `CREOPSE_FORMS_PER_HOUR` change these limits.
- **The forms can hold a trap for robots**, the `SpamTrap` component of `@creopse/vue` and `@creopse/react`. A form sent with this hidden field filled is not saved, and nobody is notified.
- **Redirects**, in Content management. An old address leads to the new one, with a permanent (301) or temporary (302) redirect. `/blog/*` stands for all the addresses under `/blog/`, and `/news/*` as a destination keeps what follows. A page that exists always comes first: a redirect never hides it.
- **The missing pages**, on the same screen: the addresses that visitors ask for and that lead to nothing, how many times, and the page that led there. One click makes a redirect of it. What the robots try at random is left out, and an address that nobody has asked for in 90 days is forgotten. The parameters of the addresses are not kept.
- **The title, the description and the sharing image of each page**, with the **Search engines** button of the page. The screen shows how the page looks in Google and on the social networks. What is left empty keeps its automatic value: the title of the menu and the name of the site, the description and the icon of the site. An article or a content item keeps its own title, and takes the description and the image of its page when it has none. These texts follow the history of the page.
- **Where a file of the media library is used**: the pages, sections, articles, content items, menus, settings and others that show it, in its details, with a link to each one. The contents that you cannot read are only counted, and the data that the plugins keep in tables of their own are not searched.
- **The alternative text of the images**, in their details in the media library, one per language. It says what an image shows to those who do not see it, and to the search engines. It is written once: the sites show it with the image wherever it is used, in the contents of the articles too. The `Image` component of `@creopse/vue` and `@creopse/react` does it alone, unless the template gives a text of its own; an `<img>` of a template asks `imageAlt()` of `useHelper`.
- **One address per language**, off by default, in the general settings. The default language keeps the addresses of the site (`/about`), the other one puts its code first (`/en/about`): the search engines can then find the site in each language. The pages name each other with `hreflang`, in their head and in the sitemap, and the menus and the permalinks lead to the language being read. The address says the language, whatever the browser or an earlier choice. Needs the next version of `@creopse/vue` or `@creopse/react`, for the choice of the language.
- **Forms.** They are made in the panel: fields, required, optional or hidden, choices, file, consent, in each language. A page shows one with the new `SiteForm` section, or with the `SiteForm` component of `@creopse/vue` and `@creopse/react`. Their messages are in an inbox, with their status and a note, can be searched and exported for a spreadsheet, and can be deleted after a number of days. The addresses set in the form get each message by e-mail, and answering it answers the visitor, who can also get an automatic answer. The joined files stay out of the public folder. Reading the messages needs the new `manage-form-messages` permission, given to the admins. The content models that visitors can fill keep working.
- **Webhooks**, in the settings. The site tells another tool (a CRM, a spreadsheet, Zapier, Make…) when a form message arrives, when an article, a page or a content item is created, changed, published or deleted, when a comment is written or when a user registers. Each message is signed the way of [Standard Webhooks](https://www.standardwebhooks.com), tried 6 times over about 15 hours, and kept 15 days (`creopse.webhooks.keep_days`). The addresses have to be in HTTPS and public; `CREOPSE_WEBHOOKS_ALLOW_PRIVATE=true` lifts that on a development site. The next attempts need the scheduler of Laravel.
- **Passkeys.** An account can sign in to the panel with the fingerprint, the face or the code of its device, in addition to its password. Each person adds theirs in their account information, after giving their password, and an e-mail tells them of each new one. No code is asked for after a passkey. It needs HTTPS and a domain name. `CREOPSE_PASSKEYS_DOMAIN` lets the same passkeys work on several subdomains. This adds the `user_passkeys` table and the `web-auth/webauthn-lib` library.
- **Authenticator app.** An account can ask for a code from an app (Google Authenticator, 1Password...) at each sign-in, in place of the code by e-mail, even when the latter is off. Each person turns it on in their account information and keeps 8 recovery codes. `creopse:remove-authenticator` helps someone who lost both. The answer `auth/code_required` has a new `method`, `app` or `email`. This adds the `user_authenticators` table.
- **A page can be hidden from the search engines**, in its **Search engines** settings. Visitors still open it, but the site answers with `X-Robots-Tag: noindex` and leaves it out of the sitemap. Hiding the page that shows articles or content items hides them all. The templates have nothing to change.
- **The images without an alternative text** can be listed alone in the media library.
- **An OpenAPI description of the API**, in `openapi/openapi.json`: the addresses, what they take, what they answer, their errors and the permissions they need. Import it in Postman, Insomnia or Bruno, or make a typed client from it. The tests compare it with each answer of the API.
- **Translation by the AI assistant**, beside Google and DeepL. The **Translation** settings now let you choose the service. The assistant follows the instructions of the site, such as the tone to take and the words to keep. It is paid within its monthly limit. A site that has chosen nothing keeps the service it had.
- **Help with writing** from the AI assistant: correct, rephrase, shorten or change the tone of a text, or of some of its paragraphs, in the fields and the editor. The version is read, and corrected if needed, before it replaces the text.
- **An AI assistant**, off until a key is set in the **Assistant** settings: one of the Claude API (Anthropic), or of OpenAI. It proposes the alternative text of the images, one by one or for all those that have none, and the title and the description of a page for the search engines, in each language. Nothing is saved before someone has read it. The settings hold the model and a monthly limit ($10 by default), and show what was spent; the price of a batch of images is estimated before it starts. It has its own permission, given to the admins. Only the image or the texts of the page are sent, never the messages of the forms nor the accounts.

### Fixed

- **A busy site no longer gives a broken answer from time to time.** Each request wrote a temporary file in the folder of the package, then deleted it: two requests at the same time could delete it twice, and the text of an error was then added to the page or to the data. Only the commands write it now, in the temporary folder of the server.
- **The admins are notified of the forms.** The listener that does it was registered nowhere, so nobody knew that a message had arrived. They get a notification in the panel, and an e-mail when they have turned it on in their preferences. Nothing to do in the files of the site.
- **Replacing a file of the media library no longer breaks the contents that show it.** The new file had another address and the old one was deleted, so an image cropped in the library disappeared from the site. The contents, their drafts and their history now follow the new file, which stays in the folder of the old one.
- **An image of the media library can be edited again.** The server refused to give the file to the editor, and the button did nothing.
- **A newsletter campaign keeps a proper list of recipients.** Since version 0.3, a campaign saved from the panel held its list twice, and the panel could not read it again. The campaigns already saved are read correctly too.
- **`/api/user/devices`, `/api/user/sessions` and `/api/user/place` give their content.** They always answered with an empty list.
- **`/api/news-articles/categories`, `/api/news-categories/articles`, `/api/news-tags/articles` and `/api/video-categories/items` answer.** They were taken for the address of a single content, and not found.

### Removed

- **The routes that write `/api/data-changes`** (`POST`, `PUT`, `PATCH` and `DELETE`). Nothing used them: the site keeps this table itself. Any account could change or delete its lines, those of visitors included, and so mislead the caches that rely on it. Reading it does not change.

## 0.6.3

The guided tour of the panel changes library, and the dependencies of the panel are up to date.

```bash
composer require "creopse/creopse:^0.6.3" -W
php artisan creopse:update
```

Only the panel changes: no migration, and nothing to do in the files of the site.

### Changed

- The guided tour is shown by driver.js, under MIT, instead of shepherd.js, whose current versions are under AGPL. Its steps, texts and buttons are the same.

### Fixed

- The guided tour follows what the screen shows when it starts. The contents and the media library set its steps one second after they opened, even if they were still loading.
- In the dark theme, the arrow of the bubbles was white. It has the color of the bubble.
- The last bubble of the media library no longer covers the top bar, and the tour closes when its screen is left.
- The panel no longer holds the versions of its dependencies that have known security issues.

## 0.6.2

The page of an unknown address shows again, and a React site finds its translations.

```bash
composer require "creopse/creopse:^0.6.2" -W
php artisan creopse:update
```

No migration, and the panel does not change.

### Check after upgrading

- **The four texts of the 404 page** may be missing from the `lang` folder of the site, which then shows them in English. Add them to `lang/fr.json`, then build the site again:

  ```json
  "BACK TO HOME": "RETOUR À L'ACCUEIL",
  "Error 404": "Erreur 404",
  "Oops! The page you are looking for does not exist. It might have been moved or deleted.": "Oups ! La page que vous cherchez n'existe pas. Elle a peut-être été déplacée ou supprimée.",
  "Page Not Found!": "Page introuvable !"
  ```

- **A React site already created** has to replace its `resources/js/i18n.ts` with [that of the package](resources_react/js/i18n.ts), then be built again. Without it, its texts stay as they are written in the code.
- Code that reads `GET /api/translations/{locale}` finds the keys as they are written in the files of the site. See "Changed".

### Changed

- `GET /api/translations/{locale}` no longer rewrites the keys: `Page Not Found!` was given as `pageNotFound!`, and `my_key` as `myKey`.

### Fixed

- **An unknown address showed a blank page**, on the Vue and the React sites. It shows the 404 page of the site.
- **The translations of a React site were never shown.** The site looked for them in the wrong place of the answer, and the API had changed their keys.
- A new site starts with up-to-date development tools, without the versions that have known security issues.

## 0.6.1

The panel is easier to read, and no longer asks an outside service for its icons.

```bash
composer require "creopse/creopse:^0.6.1" -W
php artisan creopse:update
```

Only the panel changes: no migration, and nothing to do in the files of the site.

### Fixed

- **The main color of the panel was too light to be read**, as a text and on the buttons. A shade of it, worked out from the color chosen in the settings, is now used there. The logo and the switches keep the color itself.
- The orange, green, blue and red buttons had the same defect in the light theme, and so did small grey texts in the dark theme.
- **The icons of the panel are part of it.** The browser asked `api.iconify.design` for them, so they were missing without access to it. The icons picked for a content, and those of the plugins and of the site, still come from there.

## 0.6.0

The comments and the newsletter checked before they count, and many repairs of the panel.

```bash
composer require "creopse/creopse:^0.6" -W
php artisan creopse:update
```

Two migrations are added, and `creopse:update` runs them. The files and the components of the site do not change.

### Check after upgrading

- A site already in use goes on as before: the approval of the comments and the confirmation of the newsletter addresses are off. Turn them on in the settings of the panel, under "Comments and newsletter".
- The panel no longer reads the old `.xls` files. See "Changed".

### Added

- **The comments can wait for an approval before the site shows them.** The dashboard lists those that wait, and the list of comments can show them alone. It is on for a new site. A site already in use goes on as before: turn it on in the settings of the panel. A comment written by someone who manages the news is shown at once.
- **The newsletter asks for a confirmation.** Whoever types an address in the form of the site receives a message with a link, and gets no campaign before using it. An address that nobody confirms in 7 days is deleted. It is on for a new site, and to turn on in the settings for a site already in use. It needs a mail server: without one, the addresses are added at once, as before.
- The answer of `POST /api/newsletter/emails` tells whether a confirmation is needed, in `needsConfirmation`. That of `POST /api/news-comments` tells whether the comment waits, in `isAwaitingApproval`. The form of the site can say so to the visitor.

### Changed

- The import of users and subscribers in the panel reads `.xlsx` and `.csv` files. The old `.xls` format is no longer read: save the file as `.xlsx` first. The library that read it had two security alerts, and no version on npm fixes them.

### Fixed

- **The search of the articles no longer reads the code behind the texts.** A word such as "strong" or "fr" found nearly all of them. Capitals and accents no longer matter, and several words may be anywhere in the article.
- A new tag typed in an article may hold quotes: it was saved in a form that the panel could not read. A tag made only of digits, such as a year, can be created too.
- On MySQL, the content of an article was limited to 64 KB for all its languages. A migration widens it.
- In the settings of the panel, the button that saves did nothing once the page was scrolled a little: an invisible block covered it.
- From the dashboard, "View all" shows the articles that wait. The tab was the right one, but it listed them all.
- The import of a `.csv` file keeps the + of a phone number and the accents of a file saved by Excel. A file that cannot be read says so.
- A plugin that cannot start wrote the same error in the log at every request. It is written once a day, or at once when the plugin changes. A disabled plugin no longer writes any.
- The list of plugins of the panel shows a plugin whose `plugin.json` cannot be read, with the reason. It was left out.

- **The raw data editor of the panel shows again.** Since 0.5.0, it was empty everywhere: in the visual editor, the items, the data structures and the settings of a section.
- The "Parameters" of an ad identifier show even when it has none yet.
- The main menu of the panel no longer stays open over the page on a phone or a tablet.
- In the text editor in dark theme, a text on a background of its own is readable.
- The layout of a page warns before the changes are lost.
- A signed-out visitor who opens the page of a plugin goes to the login page, not to an error.
- On a phone, a window is never wider than the screen, the name of a chosen video, audio or document shows, and the visual editor names the page, changes it from its menu and opens its panels in full width.

## 0.5.0

A text editor of our own in the panel, and a licence.

```bash
composer require "creopse/creopse:^0.5" -W
php artisan creopse:update
```

No migration is added, and the files and the components of the site do not change.

### Check after upgrading

- **Creopse is now under a licence of edPage**, in place of MIT. Its code stays visible, and it is free to try on a computer; a site needs a licence, bought once, with one year of updates. See [LICENSE.md](LICENSE.md), or [LICENCE.fr.md](LICENCE.fr.md) in French, the binding text. The versions up to 0.4.0 stay under MIT.
- **The text editor of the panel is a new one**, in place of CKEditor. The texts already written open as they are, and are saved in the same HTML. If a text holds something that the editor does not know, a message says what above it.
- A plugin that uses the text editor has to be built again, with the new `@creopse/bridge`.
- New sites get `resources/css/editor-content.css` in place of `ckeditor5-content.css`. An existing site keeps its file, which still works. To replace it, copy the new one from `vendor/creopse/creopse/resources/css`, and change the `@import` of `app.css`.
- A video added in a text now shows on the site without any script. Those already written do too, once their text is saved again.

### Added

- `creopse/THIRD-PARTY-NOTICES.txt` lists the libraries that the panel contains, with their licences.
- New sites come with the CLI 0.0.20, whose `creopse plugin create` starts a plugin.

### Fixed

- **A new site no longer goes back to 0.3.** The files given to a new site still asked for Creopse `^0.3`, so that installing 0.4.0 ended on 0.3.1. On a site installed so, `composer require "creopse/creopse:^0.5" -W` then `php artisan creopse:update` put it right.

## 0.4.0

The plugins, from end to end: how to write one, what it can do, and how to manage it.

```bash
composer require "creopse/creopse:^0.4" -W
php artisan creopse:update
```

No migration is added, and the files and the components of the site do not change.

### Check after upgrading

- **Plugins made for an earlier version have to be rebuilt.** Their screens no longer load: the panel now takes native JavaScript modules instead of Module Federation, and a plugin has a single `plugin.json` for its server and its screens. Start from `creopse plugin create`, and see the [guide](https://creopse.github.io/docs/developers/plugins-development/basics).
- `GET /api/plugins` and `/api/plugins/active` give `framework`, `modules`, `styles` and `needs` instead of `entry`, and keep the names of the plugins as they are written.
- `extra.min-core-version` of `plugin.json` is now checked. It was ignored.
- The routes of the plugins get the request limit of Creopse, and refuse a disabled account.
- Backups are larger: they hold the files of the plugins.

### Added

- **`Creopse\Creopse\Plugin`**, a class to extend: the routes, the public pages, the tables, the views, the texts and the configuration of a plugin are found in their folders.
- **Events** when an article, a page, an item or a media is created, updated, published, unpublished, deleted or restored. An article with a future date is told when that date comes.
- **Settings of a plugin**, declared in `plugin.json`: Creopse draws the form, checks the values and stores them. A secret is encrypted, and never sent back to the browser.
- Artisan commands, scheduled tasks, and results in the search of the panel.
- A permission for each page of a plugin, for its block of the dashboard and for its settings.
- `plugin:list`, `plugin:install`, `plugin:update`, `plugin:enable`, `plugin:disable`, `plugin:uninstall` and `plugin:link`, which links a plugin being written to a site.
- Uninstalling a plugin can keep its data.
- `creopse:restore --no-plugins` leaves the plugins as they are.
- `dependencies` of `plugin.json`: the plugins that another one needs, with their versions. They start first, and cannot be removed while it needs them.

### Changed

- **A plugin that breaks no longer stops the site.** It is left out of the request, and disabled after an error that PHP cannot recover from. The panel shows the reason.
- A plugin whose code has a syntax error is refused before anything is replaced. A failed update puts the former version back, with its tables.
- An update no longer enables a disabled plugin, and removes the files that the new version does not have.
- Mistakes in `plugin.json` are told one by one, with their place.
- Uninstalling a plugin removes the permissions it brought, not those that were there before.

### Fixed

- `creopse:restore` stopped half-way on SQLite, and left the site in maintenance.
- A request with an access token could end with an error 500 on a route without a session.
- Uninstalling or updating a plugin linked from another folder deleted its sources. Only the link is removed.
- A plugin with permissions emptied the permission cache on each request.

## 0.3.1

Update as soon as possible: this version closes security holes of the management of the users.

```bash
composer update creopse/creopse -W
php artisan creopse:update
```

One migration adds an index to the visits table. The files and the components of the site do not change. Plugins that use the multilingual field can be rebuilt with `@creopse/bridge` 0.3.3.

### Security

- **Managing users or roles no longer gives more rights than one has.** Anyone who could edit users, such as an administrator, could give themselves the role of the super administrators, change the e-mail address and the password of one, or delete them. An account, a role or a permission that has rights the caller does not have is now refused with 403 (`access/not_enough_rights`).
- Nobody deletes or disables their own account from the management of the users, and the last super administrator keeps the role. The roles and permissions of Creopse cannot be renamed or deleted.
- A member of the site can no longer give themselves the profile of an administrator.
- The translation API keys only go to those who manage the settings. The others read `translation.available`, and the server translates.

### Added

- **Mail server.** The installer has an optional step to set the mail server (SMTP), and **Settings → E-mails** the same form for those who manage the settings. A test message must leave before anything is saved, and changing it asks for the password of the account. The dashboard reminds it while no e-mail can leave.
- `GET /api/plugins/active` gives the active plugins to those who manage the content. Before, only those who manage the plugins saw the screens of the plugins in their menu.
- `GET /api/media-files/upload/limits` gives the largest file the server accepts and the extensions it refuses. The panel says it before a file is sent.
- `ADMIN_URL` in `.env`, when the panel has its own domain: the links of the e-mails use it.
- `POST /api/translate` translates a text with the service set in the panel. DeepL never worked: it refuses the calls of a browser.
- `GET` and `POST /api/bug-reports` send a report from the "About" page to `CREOPSE_BUG_REPORT_EMAIL`, for whoever sees that page. It answers `mail/not_configured` while no e-mail can leave.

### Check after upgrading

- **Translation in the plugins.** The multilingual field of `@creopse/bridge` before 0.3.3 calls Google with the key: its button now only shows to those who manage the settings. Rebuild the plugin with the new version to get it back.
- `PUT /api/app-settings` checks the values, and answers 422 with the errors by setting. The address of the panel cannot be one that the site already uses. A setting that Creopse does not know is still accepted, if it is a text.
- **Plugins that are active start running their server side** when their identifier is `vendor/name`. Until now only their screens were loaded.
- **Visits.** `GET /api/visits` now gives figures (total, last 30 days, the 30 days before, each day, countries) instead of every visit with the address of the visitor. `GET /api/visitors` gives a number instead of the addresses. The visits of those who manage the site no longer count.
- **Media files.** `DELETE /api/media-files/force/{id}` answers 409 for a file that is not in the trash. Before, a file selected in the library, then hidden by opening the trash, was deleted for good.
- **Members of the site.** An account that has a profile of the site, or only the role of a member, is refused by the sign-in of the panel before any session is opened.
- **Usernames** can no longer contain `@`: someone could take the address of another person as a username. Existing ones keep working.
- **Changing an e-mail address** now sends a link to verify the new address, instead of a link to reset the password.
- `POST /api/auth/reset-password` answers 422 with `auth/invalid_token` for an expired link, instead of 500.
- The e-mails to reset a password and to verify an address are now `ResetPasswordLink` and `VerifyEmailLink`. They extend those of Laravel: `ResetPassword::createUrlUsing()` and `toMailUsing()` still apply.

### Fixed

- **Plugins.** An active plugin whose identifier is `vendor/name` loads its server side: its routes answered 404. A plugin can be updated from the panel with PHP 8.2 and 8.3. The archive of another plugin is refused (`plugin/other`), and one that is not a plugin gives 422 (`plugin/invalid`) instead of 500. Removing a plugin removes its tables, whatever was installed after it. A plugin that fails to start no longer stops the site.
- **Files sent to the API work with Laravel 12.78 and 13.49.** They were copied among the plain values of the request, which these versions refuse: installing a plugin answered that the file failed to upload. Read a file with `$request->file()`: `$request->input()` no longer gives it.
- `PUT /api/users/self/{id}` gives 422 for a phone number already used or an empty name, instead of 500.
- The message sent to an imported user has their password. It was empty before.
- `PUT /api/users/{id}` with an empty list of `roles` takes every role away, and answers 422 for an e-mail address already used, instead of 500.
- Creating a user with the address of a deleted account answers 409 with `user/deleted_account`, and `POST /api/users/{id}/restore` brings the account back.
- A role or a permission with a name already used, without a description or without permissions no longer ends with an error 500.
- `GET /api/users` finds a full name, and takes `profileTypes[]` and `roles[]`. `GET /api/roles` says how many users have each role.
- The videos are searched in their texts, whatever the accents, and no longer in the codes of the languages. A video of YouTube with quotes in its title is saved correctly.
- `PUT /api/app-information` refuses an e-mail address of the site that is not one, instead of saving it.
- The months to filter articles and media files no longer end with an error 500 on SQLite.
- The dashboard no longer loads every visit of the site: it slowed down as the site grew. One migration adds an index to the visits table.
- The links of the e-mails sent to those who manage the site open the panel, not the site. The site shows a simple page to reset a password or verify an address when it has none of its own.
- Wrong passwords no longer block "forgot password" from the same address, and guessing the password of one account from many addresses is slowed down.
- An unreachable mail server no longer tells whether an address has an account.
- The installer recognises what the database holds: empty, unfinished, a Creopse site (left as it is), or another application (refused). It says why a database cannot be reached, and does not end without an account.
- Values with `$`, quotes or spaces, such as passwords, are written correctly in `.env`.
- `creopse:install` no longer ends with an error when the cache is in a database that was never migrated. Everything was already installed at that point.

## 0.3.0

From this version, one command updates the admin panel and the database, and keeps the settings of the panel and the files of the site:

```bash
composer require "creopse/creopse:^0.3" -W
php artisan creopse:update
```

One migration adds an index to the visits table, another the tables of the sign-in codes and log, a third those of the newsletter sends, a fourth that of the content versions, a fifth that of the drafts, a sixth the permission of the backups.

Then update the components of the site and build it: `pnpm update @creopse/utils@^0.3.1 @creopse/vue@^0.0.82`, or `@creopse/react@^0.0.53` with React. Without this step the site keeps working, without the lighter images. Plugins with their own screens can be rebuilt with `@creopse/bridge` 0.3.2.

### Check after upgrading

- **Items of content models.** The API now gives inactive items only to content editors and, when signed in, to the user who submitted them. A site that showed inactive items to visitors no longer receives them: activate them.
- **Items submitted by visitors.** `PUT` and `DELETE` on `/api/content-model/user-items/{id}` now answer 403 unless the caller submitted the item while signed in, or can manage content. An item sent without an account can only be changed from the admin panel. `created_by` is no longer read from the request: it is the signed-in user, if any.
- **Authors of content items and menu contents.** Their e-mail, phone and other account data are no longer sent. The name and the avatar remain.
- **User profiles.** `/api/user-profile` lets a user write only their own profile, unless they can create or edit users. This controller is copied into each site: in an existing site, apply the change to `app/Http/Controllers/UserProfileController.php`.
- **Order and filters on `index.<key>`.** Numbers are now sorted and compared as numbers. A site that worked around the previous order (9 after 100), for example with leading zeros, keeps working.

### Signing in to the admin panel

- The settings of the panel can ask for a code received by e-mail after the password. It is off by default, and turning it on requires a code that has arrived: a site whose e-mails do not work cannot lock everyone out. If they stop working later, `php artisan creopse:admin-two-factor off` on the server turns it off.
- It applies to every account that manages the site, on the panel, on the site and on a mobile application, whatever the sign-in method. The accounts of visitors are not concerned.
- The code is valid for 15 minutes, once, with 5 attempts. A browser can be remembered for 30 days. The account page lists these browsers, and a new password forgets them all.
- `POST /api/auth/login`, and the sign-ins with Google, Apple and a phone, then answer 403 with `auth/code_required` and a token to send with the code to `/api/auth/login/code`. A site or an application where these accounts sign in has to handle it before the setting is turned on.
- A log shows the sign-ins of these accounts, the refused ones, the codes, and the changes of password and e-mail address. It is kept for a year. Expired codes and devices and old log entries are deleted by the Laravel scheduler.

### Search in the admin panel

- Ctrl+K (Cmd+K on a Mac), or the button at the top, opens a search for the whole panel: screens, pages, articles, items, models, menus, files and users. Each user finds only what they can open.
- `GET /api/search?query=…` gives the contents found by name, five of each at most. Capitals and accents do not matter, and every language is searched. The body of the articles and the long texts are not.

### Content history

- Each change of an article, of a content model item, of a page section and of the sections of a page keeps a version, with its author and date. The admin panel lists them, shows what changed and puts one back.
- Putting a version back creates a new one: it can be undone. The address, the status and the author of the content do not change. A section removed from a page comes back with its content.
- What a content was before its first change is kept too, as is what a command or a plugin changed since the last version.
- The last 30 versions of each content are kept. `CREOPSE_CONTENT_VERSIONS` changes this number, and 0 turns the history off.
- Two people editing the same content no longer erase each other's work unseen: the second one is told who saved it and when, and chooses.
- An application can use the same protection: send the `updated_at` it started from as `base_updated_at`. The API answers 409 with `content/changed` when the content has changed since. Without it, nothing changes.
- Moving pages or items no longer changes their `updated_at`.

### Drafts

- The changes of a published article, of an active content model item, of a page section and of the order and visibility of a page's sections can be saved as a draft. The site keeps showing the published version until **Publish**.
- A content has one draft, on the server: it is found again from another device, and shared by those who can edit the content. Someone who would replace a draft they have not seen is told so first.
- The lists show the contents with unpublished changes. The visual editor previews the drafts of the whole page and publishes them together.
- A draft is not part of the history: deleting it or replacing it loses it.
- Adding a section to a page or removing one still applies at once, as do the menus and the settings.

### Backups

- A new screen of the admin panel makes, downloads and deletes backups of the database and the media, and can make them every night, week or month. The automatic ones need the scheduler (`schedule:run`).
- `php artisan creopse:backup` makes one from the server, and `php artisan creopse:restore` puts one back. It first backs up the current database, and updates a database that comes from an older version.
- They are made in PHP: `mysqldump` is not needed, the `zip` extension of PHP is.
- A backup holds all the data of the site. The files are kept out of the public folder, and only the super admin has the new `manage-backups` permission. A download link works for 2 minutes.
- They stay on the server by default. `CREOPSE_BACKUPS_DISK` sends them to another disk of `config/filesystems.php`, such as `s3`.
- A backup does not hold the code of the site, its `.env` file, or media kept on another server.

### Newsletter

- Campaigns arrive with their layout. They used to show their HTML tags.
- A campaign is sent in the background, one recipient at a time: nobody receives it twice, and a send that was cut goes on. The scheduler (`schedule:run`) must run on the server for long lists.
- A campaign with e-mail addresses only no longer ends with an error.
- Each e-mail has an unsubscribe link, and the headers that mail services ask for. `APP_URL` must be the real address of the site.
- A campaign can be tested, stopped, and sent again only to those it did not reach.
- Imports take the whole file at once and leave out the lines that are wrong, already there or unsubscribed. One wrong line used to block them.
- The sender of the SMS can be set with `TWILIO_FROM`.
- Public subscription no longer tells whether an address is already subscribed, and is limited to 20 requests per minute.

### Search engines

- `/sitemap.xml` lists the pages of the menus and the published contents that have a permalink. `/robots.txt` gives its address. A file of the same name in `public/` replaces either of them. `creopse:update` removes a `robots.txt` that holds no rule, like the one of a new Laravel project.
- Articles are presented as articles to the search engines and the social networks, with their author and dates, and the home page as the site.
- An article without a summary is described by the start of its text, and an empty description by the one of the site.
- Each page of a category or a tag has its own canonical address. They all gave the one of the first page, which hid the others.
- The RSS feed links to the permalink of the articles instead of always `/article/<slug>`. An article whose author was deleted no longer breaks it.

These tags are now in a view of the package. In an existing site, replace the `<!-- Meta -->` block of `resources/views/app.blade.php`, from `@if(isset(...))` to `@endif`, with `@include('creopse::head')`. Keep the `<title>` further down.

### Dashboard

- The dashboard lists the pending articles, the contents with unpublished changes and the comments of the last 7 days, with a link to each. The article that has waited the longest comes first. Everyone sees what they can manage.
- `GET /api/pending-content` gives the same to those who can see the dashboard.

### Admin panel

- Every screen can be used with the keyboard: menu, tabs, tables, dialogs. Buttons and fields have a name for screen readers.
- Forms with translated fields have one choice of language instead of one for each field.
- Each section of the content and of the news, each content model and each menu has its own address: it can be reloaded, shared, and left with the back button.

### Images

- Each JPEG, PNG or WebP image gets lighter WebP copies, one per size. The images themselves are not changed. The `Image` component of the sites shows these copies, and the image itself when one is missing.
- `php artisan creopse:update` creates the copies of the images already there. It can take a while the first time on a site with many of them: `--no-images` skips it, and `php artisan creopse:generate-thumbnails` does it later. The copies take some disk space.
- `CREOPSE_IMAGES_WEBP=false` turns the WebP copies off. `CREOPSE_IMAGES_WEBP_QUALITY` and `CREOPSE_IMAGES_MAX_WIDTH` set their quality and their maximum width.
- An image replaced from the admin panel gets new copies: the former ones used to stay.
- The media library loads small copies instead of the full images, and shows the thumbnails of the videos again.

### Faster sites

- A new visitor no longer waits for the geolocation services, up to several seconds: they are asked once the page is sent, and not again for 30 days for the same address.
- A page needs the same number of database queries whatever its number of sections and menu items. Each section, and each menu item leading to a content, had its own.
- The answers of the API and the navigation inside a site are compressed, like the pages already were.

### Security

- Inactive items of content models, which include what visitors typed in the forms of the site, could be read, and those of user-editable models changed or deleted, by anyone.
- A menu item leading to an unpublished article or an inactive item sent its whole content with every page of the site. Only its id is sent now.
- The page of an unpublished article gave its title and summary. It now answers 404.
- Any signed-in user could create or change the profile of another one.

### Fixed

- **Sorting the tables of the admin panel.** The headings of the columns now sort. Users and comments are sorted over all their pages: `GET /api/users` accepts `sortBy=name` or `accountStatus`, `GET /api/news-comments` accepts `sortBy=content` or `isActive`, both with `sortDirection=asc` or `desc`.
- Items of content models, on MySQL and MariaDB:
  - `sortBy=index.<key>` and the `>`, `>=`, `<` and `<=` filters treated numbers as texts, and texts were sorted with capitals first.
  - The `like` filter depended on the case.
  - `json_contains` missed decimal numbers, and ids stored as texts.
  - On MariaDB, a search with an accent found nothing in the data of the items.
- Searching the media library ignored its type, size and month filters.
- The first visit from a private or local address no longer waits for the geolocation services.

## 0.2.3

### Upgrading from 0.2.2

There is no migration. Running `creopse:install` again is not needed: update the package and the admin panel, then put back the configuration of the panel, which publishing replaces.

```bash
composer update creopse/creopse
cp public/creopse/config.jsonc public/creopse/.htaccess /tmp/
php artisan vendor:publish --tag=creopse-admin --force
cp /tmp/config.jsonc public/creopse/
```

This time, keep the new `public/creopse/.htaccess`: on Apache, it holds the fix below. If yours redirected to HTTPS or had rules of your own, add them again from the copy in `/tmp`. The file `public/creopse/htaccess-https` has the new rules with the redirection to HTTPS: to use it, copy it over `.htaccess`.

Plugins that use the editor or the media picker should be rebuilt with `@creopse/bridge` 0.3.1.

### Fixed

- On Apache, the plugins page of the admin panel no longer answers with an error once a plugin is installed, and the address of any page of the panel can be opened directly.

## 0.2.2

### Upgrading from 0.2.1

There is no migration. Running `creopse:install` again is not needed: update the package and the admin panel, then put back the settings of the panel, which publishing replaces.

```bash
composer update creopse/creopse
cp public/creopse/config.jsonc public/creopse/.htaccess /tmp/
php artisan vendor:publish --tag=creopse-admin --force
cp /tmp/config.jsonc /tmp/.htaccess public/creopse/
```

### Changed

- The admin panel now shares `@ckeditor/ckeditor5-vue` 9 with plugins. Plugins that use the editor should be rebuilt with `@creopse/bridge` 0.3 and CKEditor 49.

### Fixed

- A rich text editor that crashes is still rebuilt with its content, now that CKEditor no longer restarts it itself.

## 0.2.1

### Upgrading from 0.2.0

There is no migration. Running `creopse:install` again is not needed: update the package and the admin panel, then put back the settings of the panel, which publishing replaces.

```bash
composer update creopse/creopse
cp public/creopse/config.jsonc public/creopse/.htaccess /tmp/
php artisan vendor:publish --tag=creopse-admin --force
cp /tmp/config.jsonc /tmp/.htaccess public/creopse/
```

Then update the icon picker of the site and build it: `pnpm update vue3-icon-picker@^1.0.2`, or `pnpm update @arkn/react-icon-picker@^1.0.2` with React.

### Fixed

- Outline icons given as raw SVG (`fill="none"`) are no longer painted solid black, in the admin panel and on sites.

## 0.2.0

This release mostly closes security holes. Several fixes change what sites and API clients receive, so it is not installed by a plain `composer update` on a site that requires `^0.1`: read the steps below, then change the version yourself.

### Upgrading from 0.1

1. Commit or back up the site and its database. `creopse:install` deletes and replaces `resources/`, `routes/api.php`, `routes/web.php`, `database/migrations` and `database/seeders`, and overwrites the other files the package provides, such as `config/`, `app/Models` and `package.json`.
2. Update the package, its files and the database:

   ```bash
   composer require "creopse/creopse:^0.2" -W
   php artisan creopse:install -t vue   # or -t react
   php artisan migrate
   ```

3. Compare with your last commit, put back your own changes, then build the site. With `--no-force`, no existing file is replaced: the admin panel is then not updated either, and has to be published separately with `php artisan vendor:publish --tag=creopse-admin --force`, which resets `public/creopse/config.jsonc`.
4. Check the points of the next section.

### Check after upgrading

- **Application key.** Earlier versions installed the same public `APP_KEY` on every site. If `creopse:install` reports it, run `php artisan key:generate --force`, then `php artisan config:cache` if the configuration is cached. Users are signed out, and data encrypted with the old key becomes unreadable.
- **Sign-up on the site is off by default.** If visitors create accounts (form, Google, Apple or phone), turn on sign-up for sites in the settings of the admin panel. The public setting `allowRegistration` is now `allowAdminRegistration`.
- **CORS.** Without `SANCTUM_STATEFUL_DOMAINS`, only `APP_URL` and `ADMIN_URL` may call the API from a browser. Set it if another domain does.
- **Google, Apple and phone sign-in** only answer once configured: `GOOGLE_CLIENT_ID`, `APPLE_CLIENT_ID`, or the Twilio credentials. Wassa SMS is no longer supported.
- **Section data.** Instances attached with the wrong data source by earlier versions are not corrected: use `creopse page set-section-source`.

### Changes for API clients

- Writing content, news, media, newsletters, settings and plugins, sending e-mail and SMS, and reading statistics or other users' data now require the matching permission. Being signed in is no longer enough.
- A disabled or pending account is refused on every authenticated route (`403 auth/user_disabled`).
- Query parameters now work on plain GET requests. A call that sends `pageSize` receives the paginated response (`items` and `meta`) instead of the full list, and filters apply.
- Public news endpoints no longer return drafts or scheduled articles, nor inactive comments.
- Comment e-mails are no longer public, and authors and publishers only expose their id, username, names and avatar.
- Failed sign-ins all answer `auth/invalid_credentials`. A request for a reset link or a phone code answers the same way whether the account exists or not.
- `/auth/edit-email` requires `current_password`. A password change signs out the other sessions, and a reset signs out all of them.
- `PUT /users/self/{id}` only changes profile fields.
- Unknown pages answer 404 instead of 200.
- Uploads of PHP, CGI scripts, `.htaccess` and HTML files are refused.
- API errors no longer contain exception details, even with `APP_DEBUG=true`.

### Security

- Any signed-in account could install a plugin, and so run code on the server.
- Any account could make itself super administrator, or give permissions to its own role.
- Any account could read all users, manage the site's files and settings, and send messages from the site.
- The installer could be reopened on an installed site, including the routes that rewrite `.env`.
- Visitors could publish a comment under someone else's name, and edit submitted content without moderation.
- E-mail verification links were not checked.
- Google and Apple sign-in matched existing accounts by unverified e-mail addresses.
- Phone accounts are created only once the code is checked.
- Sign-in, sign-up and password routes have their own rate limit.

### Added

- The main content of a page is grouped in a `<main>` element, with `@creopse/vue` 0.0.81 and `@creopse/react` 0.0.52.
- Content pages have their own title.
- `php artisan permissions:sync`, and permissions declared by plugins.
- Separate settings for sign-up from the admin panel and from sites.

### Fixed

- Two content models sharing a slug no longer show each other's content.
- A newly attached section shows its own data instead of the default instance's.
- Section and content model commands refuse a structure the admin panel cannot display.
- The package no longer overwrites a cached configuration with default values.
- `creopse:install` keeps `.env`, `.npmrc`, `composer.json` and `README.md` on an existing project, and the API address of the admin panel (`public/creopse/config.jsonc`) when updating. It asks before replacing files, and `--no-force` no longer deletes anything.
- Comment notifications are sent, and describe the right comment.
- Creating, editing and deleting users works again for accounts with those permissions.

### Admin panel

- The visual editor keeps the edits when publishing fails, and only reports required fields that are really empty.
- A notice tells when a page block is shared between pages.
- When the server cannot be reached, the panel says so instead of opening the installer.
- The current structure of a content model is shown.

Laravel 11, 12 and 13 stay supported. Every Laravel 11 release now has a security advisory, so recent versions of Composer may refuse to install it.
