# Creopse - A Hybrid Content Management System (CMS)

Welcome to **Creopse**, a powerful and hybrid Content Management System (CMS) built to empower your Laravel web applications. Follow this detailed guide to install and set up Creopse seamlessly.

---

## 🚀 Features

- **Hybrid CMS**: Combines simplicity and flexibility for managing content.
- **Built on Laravel**: Fully leverages Laravel's modern features.
- **Developer-Friendly**: Easy installation and configuration process.

---

## 📋 Requirements

Before starting, ensure your environment meets the following prerequisites:

- **Laravel**: Version 11, 12, or 13 is required.
- **PHP**:
  - Laravel 11 & 12: minimum version 8.2
  - Laravel 13: minimum version 8.3
- **Composer**: To manage dependencies.
- **pnpm**: Required to manage and build frontend assets.

> **Running on Laravel 11.x?** Every current Laravel 11.x release is affected by
> [CVE-2026-48019](https://github.com/advisories/GHSA-5vg9-5847-vvmq) (CRLF injection
> via the `email` validation rule) and a signed-URL path confusion issue
> ([GHSA-crmm-hgp2-wgrp](https://github.com/advisories/GHSA-crmm-hgp2-wgrp)), neither of
> which Laravel has backported a fix for to the 11.x line (fixed starting at 12.60.0 /
> 13.10.0 only). Creopse's own email-accepting endpoints are mitigated against the CRLF
> issue regardless of your Laravel version. Composer 2.9+ blocks resolving to an affected
> version by default, so `composer require`/`composer update` on Laravel 11.x may fail
> with a security-advisory error. If you intend to stay on 11.x, add the same
> `config.policy.advisories.ignore-id` entries this package uses (see its `composer.json`)
> to your own project's `composer.json`, or set `config.policy.advisories.block` to
> `false`. Upgrading to Laravel 12.60+/13.10+ resolves it without any config changes.

> **Media library uploads.** The media library intentionally accepts any file type and
> size (up to `CREOPSE_UPLOAD_MAX_SIZE_KB`, default 500 MB — a disk-exhaustion guard,
> not a content restriction). Because uploads are served straight from the public
> storage disk, `creopse:install` publishes a `storage/app/public/.htaccess` that
> disables script execution in that directory on **Apache** hosts. On **Nginx**, add
> the equivalent yourself in the server block covering your storage path:
> ```nginx
> location ^~ /storage/ {
>     location ~ \.(php|phtml|pht|phar|cgi|pl|py|asp|aspx|sh|exe|jsp)$ {
>         deny all;
>     }
> }
> ```
> Already installed and upgrading? Re-run `php artisan vendor:publish --tag=creopse-storage-hardening`
> to add the `.htaccess` to an existing install.

---

## 🛠️ Installation Guide

### 1. Install Laravel

Start by creating a fresh project using Laravel 11, 12, or 13. Run one of the following commands:

**For Laravel 11:**

```bash
composer create-project laravel/laravel:^11.0 project-name
```

**For Laravel 12:**

```bash
composer create-project laravel/laravel:^12.0 project-name
```

**For Laravel 13:**

```bash
composer create-project laravel/laravel:^13.0 project-name
```

> Replace `project-name` with your desired directory name for the project.

---

### 2. Add Creopse to your project

Add the Creopse package via Composer:

```bash
composer require creopse/creopse -W
```

`-W` lets Composer move Guzzle back to version 7: new Laravel projects come with
version 8, which some dependencies of Creopse do not support yet.

---

### 3. Install Creopse files

Run the install command to publish the configuration files and initialize the frontend
structure of your project.

#### If [Creopse CLI](https://github.com/creopse/cli) is installed globally

```bash
creopse install
```

#### Otherwise, via Artisan

For a **Vue** frontend:

```bash
php artisan creopse:install -t vue
```

For a **React** frontend:

```bash
php artisan creopse:install -t react
```

> [!NOTE]
> This command also generates an `install.lock` file in `public/creopse`,
> which activates the configuration wizard on first access to `/creopse/`.

---

### 4. Start the development server

Regardless of the configuration approach chosen (automatic or manual below),
this step is required to compile assets and start rendering the site:

```bash
pnpm dev
```

---

### 5. Configuration

Two approaches are available. **Choose one or the other**, not both.

#### Option A — Automatic configuration (recommended)

Navigate to the administration interface:

```text
http://your-domain/creopse/
```

The wizard will guide you through configuring:

- The server URL.
- The database connection.
- The administrator account.

Once configuration is complete, the `install.lock` file is deleted automatically.

> [!WARNING]
Clear your browser cache if the wizard persists after installation.

#### Option B — Manual configuration

**5.1. Configure the database**

Update your `.env` file:

```bash
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_username
DB_PASSWORD=your_password
```

Then run the migrations and seeders:

```bash
php artisan migrate --seed
```

**5.2. Delete the `install.lock` file**

Delete `public/creopse/install.lock` to unlock access to the administration interface.
As long as this file is present, any visit to `/creopse/` is redirected to the
installation wizard.

```bash
rm public/creopse/install.lock
```

**5.3. Update `public/creopse/config.jsonc`**

Set the `apiBaseUrl` value to match your backend URL:

```jsonc
{
  "apiBaseUrl": "https://your-domain"
}
```

**5.4. Access the administration interface**

```text
http://your-domain/creopse/
```

Log in with the default credentials:

- **Username**: `admin`
- **Password**: `admin`

> [!WARNING]
> Change these credentials immediately after your first login.

## 🎉 You're Ready to Go

Creopse is now fully installed and ready for development. Explore its hybrid CMS capabilities and build amazing applications effortlessly.

---

## 📖 Additional Resources

For detailed documentation and advanced configurations, check out:

- [Official Documentation](https://creopse.github.io/docs/)
- [Laravel Documentation](https://laravel.com/docs)
- [Inertia Documentation](https://inertiajs.com/)

For support, feel free to contact us or open an issue in the repository.

## Licence

Creopse is proprietary software of [edPage](https://edpage.net). Its code is visible, but using it for a site requires a licence: see [LICENSE.md](LICENSE.md) (in French: [LICENCE.fr.md](LICENCE.fr.md)). Trying it on your computer is free.
