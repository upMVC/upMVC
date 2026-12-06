# Deploying upMVC on Shared Hosting (cPanel / DirectAdmin / `public_html`)

upMVC's only HTTP entry point is `public/index.php`. **Never** expose `src/Etc/.env`, `vendor/`, `storage/`, or `src/` directly under the web root.

On a VPS or modern hosting panel, simply point the domain's **Document Root** to `public/`.  
When a shared host locks the primary domain to `/home/USER/public_html`, use one of the methods below — in order of preference.

---

## Method 1: Change Document Root in Control Panel (Simplest — when host allows it)

If your hosting panel (**cPanel → Domains → Manage**, DirectAdmin, or Plesk) allows editing the domain's **Document Root**:

1. Upload the full project into `/home/USER/public_html/` as usual (or into `/home/USER/myapp/` if your panel allows paths outside `public_html`).
2. In your panel, change the domain's **Document Root** from `/public_html` to **`/public_html/public`** (or `/home/USER/myapp/public`).
3. Set `SITE_PATH=` (empty) in `src/Etc/.env`.

**Why this works and stays secure:** the web server now serves **only** `public/`. Everything one level up (`src/Etc/.env`, `vendor/`, `storage/`, `src/`) is above the Document Root and is no longer reachable via HTTP — with zero edits to `public/index.php`.

*(Notes: if you upload under `/public_html`, make sure no other domain or subdomain on the same account still points to `/public_html` directly. Also, many shared cPanel hosts allow this for addon/subdomains, but lock the primary domain to `/public_html` — in that case use **Method 2** below.)*

---

## Method 2: Split `public_html` + `UPMVC_APP_ROOT` (When `public_html` is locked)

This works on **all** shared hosting accounts (cPanel, DirectAdmin, Plesk) where you have access to `/home/USER/` above `public_html`, even when the primary domain's Document Root cannot be changed.

### Directory layout

```text
/home/USER/
├── myapp/                  ← ABOVE web root (inaccessible via HTTP)
│   ├── composer.json
│   ├── src/
│   │   ├── Etc/.env        ← secrets safely outside public_html
│   │   ├── Etc/custom-routes.php
│   │   ├── Etc/packages.php
│   │   └── Modules/
│   ├── storage/
│   └── vendor/
└── public_html/            ← ONLY the contents of public/
    ├── index.php
    ├── .htaccess
    └── (css/, js/, img/, ...)
```

### Update 2 lines in `/home/USER/public_html/index.php`

```php
<?php

if (!defined('UPMVC_APP_ROOT')) {
    define('UPMVC_APP_ROOT', dirname(__DIR__) . '/myapp');
}

require_once UPMVC_APP_ROOT . '/vendor/autoload.php';

use App\Etc\Start;

$fireUpMVC = new Start();
$fireUpMVC->upMVC();
```

### `.env` setting

In `/home/USER/myapp/src/Etc/.env`:

```ini
DOMAIN_NAME=https://yourdomain.com
SITE_PATH=
```

**Why this is equally safe:**
- `src/Etc/.env`, `vendor/`, `storage/`, and `src/` are **physically outside `public_html`** — impossible to leak via HTTP even if `.htaccess` is deleted or misconfigured.
- No `.htaccess` rewrite tricks or `RewriteBase` conflicts.
- Works identically with **Library Mode** (`composer require bitshost/upmvc`) and **Standalone Mode**.

---

## Method 3: `.htaccess` Rewrite Inside `public_html` (Last Resort Only)

Use this **only** if your hosting account gives you zero access above `public_html`.

> [!WARNING]
> Because `src/Etc/.env`, `vendor/`, and `storage/` live physically inside `public_html/` in this setup, you **must** explicitly deny direct HTTP access to them. Always verify by requesting `https://yourdomain.com/src/Etc/.env` — it must return `403` or `404`, never the file contents.

1. Place the project in `/home/USER/public_html/` (so `public/` is at `/home/USER/public_html/public/`).
2. Add `/home/USER/public_html/.htaccess`:

```apache
RewriteEngine On

# Block direct access to sensitive directories and dotfiles
RewriteRule ^(\.env|\.git|src|vendor|storage|database|tests|vault)(/|$) - [F,L,NC]

# Internally route all requests into public/
RewriteCond %{REQUEST_URI} !^/public/
RewriteRule ^(.*)$ public/$1 [L]
```

3. Set `SITE_PATH=` in `src/Etc/.env` and verify in a browser that `/src/Etc/.env`, `/composer.json`, and `/vendor/autoload.php` are blocked (`403`/`404`).

---

## Shared-Hosting Checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `ROUTE_DEBUG_OUTPUT=false` in `src/Etc/.env`
- [ ] `SESSION_SECURE=true` (on HTTPS)
- [ ] Verify `https://yourdomain.com/src/Etc/.env` is **not** downloadable
- [ ] On Apache/CGI where `HTTP_AUTHORIZATION` is stripped, ensure `public/.htaccess` passes the header (`RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]`)
