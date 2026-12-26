# 📚 upMVC noFramework v2.8 – Complete Documentation

> **Modern, lightweight PHP NoFramework with Islands Architecture for real-world PHP + JS systems**

**Status: ✅ Production Ready (v2.8.4)** | **PHP 8.3+** | **PSR-4 Compliant** | **MIT License**

**v2.8.4:** Atomic fail-closed rate limiting (`flock(LOCK_EX)`, scoped GC), opt-in `X-Real-IP` (`TRUST_X_REAL_IP`), proxy-aware `LoggingMiddleware`/`ErrorHandler` + `REQUEST_LOGGING` opt-out, aligned CORS/session/debug defaults, `FileCache::has()` `null` fix. **v2.8.3:** Proxy-aware `rate_limit` (`TrustedProxies::clientIp()` + `TRUSTED_PROXIES`), JSON 429, `RATE_LIMIT_WINDOW`, `RateLimiter::consume()`. **v2.8.2:** Security upgrade `phpmailer/phpmailer ^7.4` (8 advisories fixed, `composer audit` clean), `SECURITY.md` + `ExampleTest` (`8.3+`) + docs sync. **v2.8.1:** Agent Pack `v1.2.0`, official Universal Packs docs (`jobs`/`files`/`psr-bridge`), `SECURITY.md`, updated v2.8 diagrams & Packagist SEO metadata. **v2.8.0:** Micro `Events::listen`/`emit` + dumb `Validator::validate` (frozen pack/host contract). **v2.7.1:** Security hardening Phase 1–2b + regression fixes (TrustedProxies/CIDR, custom-routes after packs, SITE_PATH segment boundary, Auth `/api/` JSON, view extract isolation). **v2.7.0:** Empty protected-route defaults; PHPStan 2 + `composer check`; agent product shapes. **v2.6.x:** PHP **8.3+** floor; session Secure on HTTPS. **v2.5:** Thin Core Welcome + optional demos. Kernel lives in `src/Etc/`; modules are optional.

## 🤖 AI Agent — built-in context for Cursor, Claude, and local LLMs

upMVC ships an **AI-native knowledge pack** — not a chatbot inside PHP, but portable rules and facts any coding assistant can load so you **start in the middle of the house**: say what you want to build; the agent already knows paths, bootstrap, modules, and constraints.

**You do not need to explain upMVC from scratch in every chat.**

**How to structure a lean app** (server pages vs API + shells): **[docs/PRODUCT_SHAPES.md](docs/PRODUCT_SHAPES.md)** — differences, when to pick each, and how to ask an agent.

### How it works

**Direct in Cursor / Claude Code:** open the repo and chat — root [`AGENTS.md`](AGENTS.md) loads the pack. Say what you want (“add a Contact module”, “propose API-first vs server-render”).

**Optional prompt builder** (any LLM — pasteable brief):

1. Run **`php src/Tools/upmvc-next.php`** (or pass `--goal "…"`).
2. The CLI scans your project (modules, `.env`, SaaS pack if present).
3. It writes **`docs/agent/generated/last-prompt.md`** — paste into Cursor, Windsurf, Claude, or any agent.
4. The agent follows **`upmvc-rules.json`** (must/never) and outputs a **plan before** multi-file edits.

### What ships in the repo

| File | Role | Loaded by default? |
|------|------|-------------------|
| [`AGENTS.md`](AGENTS.md) | Entry point for cloud agents / Cursor | Yes (when supported) |
| `docs/agent/upmvc-knowledge.json` | Framework facts: paths, config, routing, packages | Yes |
| `docs/agent/upmvc-rules.json` | Hard must/never rules | Yes |
| `docs/agent/upmvc-workflows.json` | Intent → recipes (config audit, API, auth, …) | Yes |
| `docs/agent/upmvc-scaffolds.json` | Module types, CRUD field schema, route patterns | **No** — opt-in (`--scaffold`) |
| `docs/agent/upmvc-saas-pack.json` | SaaS pack architecture | **No** — when SaaS project detected |

**General mode by default.** Module scaffolds and SaaS context are optional extensions — different users use agents differently; we do not force builder mode on every session.

### Quick commands

```bash
# Interactive — one question, then paste last-prompt.md into your agent
php src/Tools/upmvc-next.php

# Non-interactive
php src/Tools/upmvc-next.php --goal "Fix JWT on /api/auth" --stdout

# Opt-in module builder pack (replaces removed PHP generators)
php src/Tools/upmvc-next.php --scaffold --goal "Create a Blog CRUD module"
```

**Full guide:** [docs/AGENT_PACK.md](docs/AGENT_PACK.md) · **App layouts:** [docs/PRODUCT_SHAPES.md](docs/PRODUCT_SHAPES.md) · **Tests:** `vendor\bin\phpunit tests\Unit\Tools`

> **Note:** Legacy PHP module generators were removed. New modules are created by your AI assistant using the knowledge pack (and optional scaffolds), not `php tools/createmodule/…`.

## 🧩 Compose your stack (optional layers)

upMVC is the **kernel** — not a SaaS-only fork. Thin Core is enough for many apps. When you need multi-tenant SaaS, you **compose** packages; nothing is mandatory:

```text
bitshost/upmvc                 → kernel (this repo — v2.8.4)
bitshost/upmvc-jobs-pack       → universal pack: DB background jobs & cron worker (zero Redis)
bitshost/upmvc-files-pack      → universal pack: private storage, MIME validation & HMAC signed downloads
bitshost/upmvc-psr-bridge      → universal pack: optional PSR-7 / PSR-15 / PSR-17 HTTP & middleware bridge
bitshost/upmvc-saas-pack       → SaaS pack: tenancy + Harvest ops (mail, notify, audit, MFA, …)
bitshost/upmvc-payments-pack   → SaaS pack: payments floor (Stripe / bank transfer / cash / manual)
your app                       → domain modules only (e.g. CMMS, rentals, catalog, workshop)
```

Universal packs (`jobs-pack`, `files-pack`) depend **only on `bitshost/upmvc ^2.8`** and work on both **standalone** and **SaaS** apps. SaaS packs (`saas-pack`, `payments-pack`) compose multi-tenancy and billing; payments are a required floor on the [upMVC-SaaS](https://github.com/upMVC/upMVC-SaaS) starter (`^0.2.2`).

| Layer | Package | Scope | Job |
|-------|---------|-------|-----|
| Kernel | **[upMVC](https://github.com/upMVC/upMVC)** (`bitshost/upmvc`) | Core | Boot, routes, middleware, `Events`, `Validator`, modules — PHP first, no forced ORM |
| Jobs | **[upMVC-Jobs-Pack](https://github.com/upMVC/upMVC-Jobs-Pack)** (`bitshost/upmvc-jobs-pack`) | **Universal** | DB-backed background queue & cron-safe CLI worker — zero Redis required |
| Files | **[upMVC-Files-Pack](https://github.com/upMVC/upMVC-Files-Pack)** (`bitshost/upmvc-files-pack`) | **Universal** | Private `storage/` uploads, real `finfo` MIME policy, HMAC-SHA256 signed downloads |
| PSR Bridge | **[upMVC-PSR-Bridge](https://github.com/upMVC/upMVC-PSR-Bridge)** (`bitshost/upmvc-psr-bridge`) | **Universal** | Opt-in PSR-7 / PSR-15 / PSR-17 bridge (run external PSR-15 middleware without kernel bloat) |
| SaaS floor | **[upMVC-SaaS-Pack](https://github.com/upMVC/upMVC-SaaS-Pack)** (`bitshost/upmvc-saas-pack`) | **SaaS** | Tenants, plans, JWT, platform admin, shared Harvest ops |
| Payments | **[upMVC-Payments-Pack](https://github.com/upMVC/upMVC-Payments-Pack)** (`bitshost/upmvc-payments-pack`) | **SaaS** | Gateway contracts + tenant-scoped payment intents (Stripe / bank / cash / manual) |
| Starter | **[upMVC-SaaS](https://github.com/upMVC/upMVC-SaaS)** (`bitshost/upmvc-saas`) | **SaaS Starter** | Thin composed starter (`upmvc` + `saas-pack` + `payments-pack`) |
| API plane | **[PHP CRUD API Generator](https://github.com/BitsHost/PHP-CRUD-API-Generator)** | Optional | Full REST plane — auth, RBAC, filters, OpenAPI |
| UI | Modules / islands | Any | Plain PHP/HTML, React islands, React/Vite SPA, Vue, or Svelte |

**Wire packs in `src/Etc/packages.php`:**

```php
// src/Etc/packages.php
return [
    \BitsHost\UpmvcJobs\JobsServiceProvider::class,       // optional universal pack
    \BitsHost\UpmvcFiles\FilesServiceProvider::class,     // optional universal pack
    \BitsHost\UpmvcSaas\SaasServiceProvider::class,       // optional SaaS floor
    \BitsHost\UpmvcPayments\PaymentsServiceProvider::class, // optional payments floor
];
```

```bash
# Universal packs (standalone or SaaS):
composer require bitshost/upmvc-jobs-pack bitshost/upmvc-files-pack

# Multi-tenant SaaS packs:
composer require bitshost/upmvc-saas-pack bitshost/upmvc-payments-pack
```

**Starter shell:** [upMVC-SaaS](https://github.com/upMVC/upMVC-SaaS) is a thin composed app that requires the kernel + saas-pack + payments-pack — **not** a fork that copies kernel code.

**How to build one (N steps):** folder layout, providers, modules — without dumping product domain code → **[docs/BUILD_SAAS_APP.md](docs/BUILD_SAAS_APP.md)**  
**Architecture & patterns overview:** why a thin, audited foundation beats “AI from scratch”, the universal `Api/Modules/*` → `/api/...` shape (standalone & SaaS), frontend freedom (plain PHP, React islands, or SPA), real code patterns, and honest trade-offs → **[docs/ECOSYSTEM_ARCHITECTURE.md](docs/ECOSYSTEM_ARCHITECTURE.md)**  

Each layer stays in its lane: you don’t rebuild queues, private file storage, tenancy, mail/ops, or payments inside every product.

→ Pack repos: [jobs-pack](https://github.com/upMVC/upMVC-Jobs-Pack) · [files-pack](https://github.com/upMVC/upMVC-Files-Pack) · [psr-bridge](https://github.com/upMVC/upMVC-PSR-Bridge) · [saas-pack](https://github.com/upMVC/upMVC-SaaS-Pack) · [payments-pack](https://github.com/upMVC/upMVC-Payments-Pack) · [Harvest ops](https://github.com/upMVC/upMVC-SaaS-Pack/blob/master/docs/09-harvest-ops.md) · **[upMVC + PHP CRUD API](docs/INTEGRATION_PHP_CRUD_API.md)**

---

## 🎨 **NEW: Modern UI System**

upMVC v1.0.3 introduces a **contemporary design system** while maintaining complete backward compatibility:

- **🌟 Modern BaseView**: Contemporary CSS Grid/Flexbox layouts with dark mode
- **📱 Responsive Design**: Mobile-first approach with modern navigation
- **⚡ Alpine.js Integration**: Lightweight interactivity (~40KB vs 87KB jQuery)
- **🎯 Zero Breaking Changes**: Drop-in replacement for existing BaseView

**Quick Demo** (with optional demos installed): `/test` (original) vs `/test/modern` (new design)
**Documentation:** [Modern BaseView Guide](docs/MODERN_BASEVIEW_GUIDE.md) | [Demo Instructions](docs/MODERN_DEMO.md)

## 🌟 **What is upMVC?**

A lightweight, modern PHP 8.3+ noFramework built on Modular MVC (MMVC) architecture. Designed for developers who want flexibility without noFramework bloat. Features true modularity, "PHP Islands" for frontend integration (React/Vue), dependency injection, middleware pipeline, and clean routing. No forced conventions - use pure PHP or integrate modern JS noFrameworks as needed. Perfect for rapid development while maintaining performance and flexibility.

✨ **Key Features:** Modular architecture • PHP 8.3+ • PSR-4 compliant • Dependency injection • Middleware support • Frontend noFramework integration • Minimal learning curve

### 🚀 **Deploy Any JavaScript Framework**

upMVC excels at integrating **pre-built JavaScript applications** from any framework:

- **⚛️ React** - `npm run build` → deploy to module/public ([Guide](docs/REACT_BUILD_INTEGRATION.md))
- **💚 Vue** - Production builds with Vite/Webpack ([Guide](docs/VUE_BUILD_INTEGRATION.md))
- **🔥 Svelte** - SvelteKit or standalone builds  
- **⚡ Any Framework** - Angular, Solid, Qwik, etc.

**Your PHP module serves the built app** - no complex webpack configs, no dev servers in production. Just build your JS app locally and deploy the static files. Your Controller exposes data via API endpoints that your JS app consumes.

📖 **Complete Guides:** 
- [React Integration](docs/REACT_BUILD_INTEGRATION.md) - React 18, Vite, Webpack, CRA
- [Vue Integration](docs/VUE_BUILD_INTEGRATION.md) - Vue 2/3, Vite, Webpack, Nuxt
- Coming soon: Svelte, Angular guides

> **🤔 Why Mix PHP with JavaScript Frameworks?**  
> upMVC is a **system architecture**, not just a single app. **Layer 1 (Main upMVC)** handles security, auth, sessions. **Layer 2 (Modules)** are independent apps using any tech—PHP, React, Vue, Svelte. Split large monoliths into micro-frontends. Each team works independently. Deploy modules separately. One breach can't compromise the entire system. **Best of both worlds:** Server-side security + client-side reactivity. Read: [Why Mix?](docs/REACT_BUILD_INTEGRATION.md#-why-mix-php-with-javascript-frameworks)

> **🆚 How is upMVC Different?**  
> Unlike Laravel, Symfony, or other PHP frameworks, upMVC is a **system, not a framework**. No forced conventions, no ORM requirements, no framework rules. **"Direct PHP First"** principle means complete freedom. Want React in one module and Vue in another? ✅ Want to delete core modules? ✅ Want to split your app into multiple independent instances? ✅ True micro-frontends architecture that nobody else offers. Read: [Comparison with Other PHP Projects](docs/COMPARISON_PHP_FRAMEWORKS.md)

> **📌 Note:** Stock upMVC ships a thin **Welcome** homepage only (no database). Optional demos are a separate download — not a Composer package. See [Module Philosophy](docs/MODULE_PHILOSOPHY.md).
>
> **Homepage:** `/` is owned by `src/Etc/custom-routes.php` → `Welcome\Controller`. Change or remove that entry anytime and point `/` at your own module.

### Optional demo modules (Auth, Test, Admin, React, …)

Download **`upmvc-demos.zip`** from [GitHub Releases](https://github.com/upMVC/upMVC/releases).

1. Paste `Modules/*` into `src/Modules/` (next to `Welcome`)
2. Import demo SQL if needed (`demo-modules.sql` is in the zip, or `database/demo-modules.sql` in the repo)
3. `composer dump-autoload` — optional; `App\` → `src/` usually already covers new folders
4. Done — routes appear (`/test`, `/auth`, `/admin`, …)

Take / try / drop: delete any demo folder under `src/Modules/` anytime.

## 🚀 **Quick Navigation**

### **🎯 New to upMVC? Start Here:**
- **[📋 First Steps Guide](docs/FIRST-STEPS-GUIDE.md)** - Get running in 5 minutes
- **[📘 How-To Guide](docs/HOW-TO-GUIDE.md)** - Complete development guide
- **[❓ FAQ](docs/FAQ.md)** - Common questions and solutions
- **[📚 Documentation Index](docs/DOCUMENTATION-INDEX.md)** - Complete documentation map

### **🗺️ Routing System (Complete Guide):**
- **[🌟 THE COMPLETE PICTURE](docs/routing/THE_COMPLETE_PICTURE.md)** - ⭐⭐⭐ **START HERE!** Everything from .htaccess to controller - Why each piece exists, when to use each strategy
- **[📖 Routing Documentation](docs/routing/README.md)** - Complete routing documentation hub
- **[📋 Routing Guide](docs/routing/ROUTING_GUIDE.md)** - All 5 routing types with decision tree
- **[🚀 Router V2 Examples](docs/routing/ROUTER_V2_EXAMPLES.md)** - Type casting, validation, named routes

### **🔐 Security & Authentication:**
- **[JWT Authentication Guide](docs/JWT_AUTHENTICATION.md)** — Opt-in JWT support: issue tokens with `JwtService`, protect API routes with `['jwt']` middleware, refresh token flow. Sessions are unaffected — JWT is an additional option for APIs and SPAs.

### **🗄 Database & Migrations:**
- **[Database Guide](database/README.md)** — Two ways in: import `database/schema.sql` + `database/seed.sql` for an instant working install, or run `php src/Tools/migrate.php` for tracked, repeatable migrations. Packages register their own migration paths and are picked up automatically. `schema.sql` is generated on every run, so it never drifts.

### **🤖 AI Agent:**
- **[Agent Pack Guide](docs/AGENT_PACK.md)** — Full guide: core JSON pack, `upmvc-next.php`, optional scaffolds, Cursor/`AGENTS.md`
- **[Product shapes (how-to)](docs/PRODUCT_SHAPES.md)** — Web thin modules vs API-first + shells; how to use each with an agent
- **[AGENTS.md](AGENTS.md)** — Root entry for cloud agents

### **🏗 Architecture & Philosophy:**
- **[🧱 Kernel](docs/KERNEL.md)** - What `src/Etc/` actually is (boot, config, router, packages)
- **[Product shapes](docs/PRODUCT_SHAPES.md)** - Two lean host layouts (server pages vs API + shells)
- **[Kernel · Common · BMVC](docs/KERNEL_COMMON_BMVC.md)** - **Simple / non-SaaS:** kernel vs shared skeleton vs modules; standalone vs library; `AppModel` / `AppView` examples
- **[🎨 Pure PHP Philosophy](docs/PHILOSOPHY_PURE_PHP.md)** - The upMVC NoFramework approach
- **[🧩 Module Philosophy](docs/MODULE_PHILOSOPHY.md)** - Modules as reference implementations (demos zip ≠ Common)
- **[🔄 Configuration Fallbacks](docs/CONFIGURATION_FALLBACKS.md)** - **NEW!** Three-level fallback system explained
- **[🏝️ Islands Architecture](docs/ISLANDS_ARCHITECTURE_INDEX.md)** - **NEW!** Complete guide to PHP + React Islands
- **[⚛️ React Integration Patterns](docs/REACT_INTEGRATION_PATTERNS.md)** - Five ways to integrate React/Vue/Preact
- **[🔥 ReactHMR - Hot Module Reload](https://github.com/upMVC/upMVC/releases)** - Demo module in the optional Releases zip (see Reacthmr README inside the pack)
- **[🏢 Build a SaaS app (N steps)](docs/BUILD_SAAS_APP.md)** - Compose kernel + saas-pack + host: folders, providers, modules
- **[📦 Integration: upMVC + PHP CRUD API Generator](docs/INTEGRATION_PHP_CRUD_API.md)** - Optional API plane with the compose stack
- **[🎯 JavaScript Framework Integration](docs/REACT_BUILD_INTEGRATION.md)** - **NEW!** Deploy React, Vue, Svelte, or any JS framework build
- **[⚛️ React Build Integration](docs/REACT_BUILD_INTEGRATION.md)** - Complete React deployment guide (Vite/Webpack/CRA)
- **[💚 Vue Build Integration](docs/VUE_BUILD_INTEGRATION.md)** - **NEW!** Vue 2/3 deployment guide (Vite/Webpack/Nuxt)
- **[🆚 Comparison with Other PHP Frameworks](docs/COMPARISON_PHP_FRAMEWORKS.md)** - **NEW!** Why upMVC is unique
- **[💪 Architectural Strengths](docs/ARCHITECTURAL_STRENGTHS.md)** - What makes upMVC powerful
- **[🛣 Routing Capabilities](docs/ROUTING_CAPABILITIES.md)** - Understanding the routing system
- **[�️ Routing & .htaccess System](docs/ROUTING_HTACCESS.md)** - **NEW!** Complete guide with module examples (test, moda, userorm, admin)
- **[�🔧 URL Handling Explained](docs/URL_HANDLING_EXPLAINED.md)** - Request flow and middleware

### **� Bug Fixes & Improvements:**
- **[🔐 Authentication Redirect Fix](docs/BUG_FIX_AUTH_REDIRECT.md)** - Session intended_url handling
- **[⚙️ Assignment Operator Fix](docs/BUG_FIX_AUTH_ASSIGNMENT.md)** - Comparison vs assignment
- **[🚪 Missing Exit Statements](docs/BUG_FIX_MISSING_EXIT.md)** - Proper redirect handling
- **[📤 Output Before Header Fix](docs/BUG_FIX_OUTPUT_BEFORE_HEADER.md)** - Header redirect timing
- **[🔗 Trailing Slash Fix](docs/BUG_FIX_TRAILING_SLASH.md)** - URL normalization
- **[🧹 Debug Code Cleanup](docs/CLEANUP_DEBUG_CODE.md)** - Production-ready code

### **✅ Verification & Release:**
- **[🔍 Pre-Release Verification](docs/PRE_RELEASE_VERIFICATION.md)** - Complete verification report
- **[🚀 Ready for Main](docs/READY_FOR_MAIN.md)** - Production readiness checklist
- **[📋 Verification Checklist](docs/VERIFICATION_CHECKLIST.md)** - Step-by-step validation
- **[✨ Enhancements](docs/ENHANCEMENTS.md)** - Latest improvements

### **🛠 Development:**
- **[🐛 /zbug Folder](zbug/README.md)** - Debug files and development utilities (excluded from Git)

### **🚀 Router v2.0 - Enhanced Routing:**
- **[🌟 THE COMPLETE PICTURE](docs/routing/THE_COMPLETE_PICTURE.md)** - ⭐⭐⭐ **Everything explained** - .htaccess, Router, all 5 strategies, when to use each
- **[Complete Routing Guide](docs/routing/ROUTING_GUIDE.md)** - Unified guide covering all 5 routing types, decision tree, when to use each
- **[Router v2.0 Examples](docs/routing/ROUTER_V2_EXAMPLES.md)** - Complete Router V2 usage guide (type casting, validation, named routes, grouping)
- **[Router v2.0 Changelog](docs/routing/ROUTER_V2_CHANGELOG.md)** - What's new in v2.0
- **[Implementation Report](docs/routing/ROUTER_V2_IMPLEMENTATION_COMPLETE.md)** - Technical implementation details
- **[Parameterized Routing Guide](docs/routing/PARAMETERIZED_ROUTING.md)** - Full parameterized routing documentation
- **[Evaluation Report](docs/routing/PARAMETERIZED_ROUTING_EVALUATION.md)** - Grade: A+ (90/100)
- **[Future Recommendations](docs/routing/PARAMETERIZED_ROUTING_RECOMMENDATIONS.md)** - v2.1+ roadmap
- **[Helpers Class Usage](docs/routing/HELPERS_CLASS_USAGE.md)** - OOP helper methods guide
- **[Helper Functions Guide](docs/routing/HELPER_FUNCTIONS_GUIDE.md)** - `HelperFacade` reference: routes, URLs, CSRF, config, responses

### **🏗️ PSR-4 Helper Architecture:**
upMVC now features a modern PSR-4 compliant modular helper system:
- **Modular Structure:** Each helper in its own class (RouteHelper, UrlHelper, FormHelper, etc.)
- **Facade Pattern:** Unified access via `HelperFacade`
- **Auto-loaded:** No manual `require_once` needed
- **Type-Safe:** Router V2 integration for named routes
- **Scalable:** Easy to add new helpers
- **[View Helper Classes](src/Etc/Helpers/)** - PSR-4 helper architecture

### **🎯 Routing Features:**

upMVC provides **5 routing strategies** for different scenarios:

1. **Simple Static Routes** - Fixed URLs (`/about`, `/contact`)
2. **Parameterized Routes** - URL placeholders (`/users/{id}`)
3. **Router V2 Enhanced** - Type casting + validation + named routes ⭐ **NEW!**
4. **Database-Driven Routes** - Dynamic routes from DB
5. **Cached Database Routes** - DB routes with file caching

**Router V2 Enhanced Features:**
- ✅ **Type Casting:** `{id:int}`, `{price:float}`, `{active:bool}` - automatic type conversion
- ✅ **Validation:** Regex constraints at router level (`['id' => '\d+']`)
- ✅ **Named Routes:** `addParamRoute(...)->name('user.edit')`, then `$router->route('user.edit', ['id' => 5])`
- ✅ **Prefix Grouping:** routes are bucketed by first segment internally to speed up matching — an optimisation, not a `group()` API

> Only `addParamRoute()` is chainable (it returns `$this`). `addRoute()` returns
> nothing, so `addRoute(...)->name(...)` is a fatal error — attach middleware and
> methods through its 4th and 5th arguments instead.

**Quick Example:**
```php
// Router V2 - Type-safe with validation
$router->addParamRoute('/users/{id:int}', User\Controller::class, 'show', [], [
    'id' => '\d+'
])->name('user.show');

// Controller - no manual casting needed!
public function show() {
    $id = $_GET['id']; // Already an integer!
    $user = $this->model->getUserById($id);
    // ...
}

// Generate URLs with named routes
$url = HelperFacade::route('user.show', ['id' => 123]); // /users/123
```

**See:** [Complete Routing Guide](docs/routing/ROUTING_GUIDE.md) for decision tree and when to use each type

Demo: https://upmvc.com/demo/
	

Rasmus Lerdorf: PHP NoFrameworks all suck!	


<a href = "https://www.youtube.com/watch?v=DuB6UjEsY_Y&ab_channel=matperino" target="_blank">Rasmus Lerdorf: PHP NoFrameworks all suck!</a>


# Use cases:
#### You can use the system as a standalone, as a library, as a library in the standalone version where it can be a module, you can also use it as a standalone in the standalone version /shop /blog /app /anything else - in this way, you split your app into multiple apps(shop, blog, app, anything else as separate instances of upMVC) each with their modules connected to the same or different endpoints.

# 📦 Installation

> **Entry Point**  
> The only HTTP entry point is `public/index.php`. There is no `index.php` at
> the project root. Point your web server's document root at `public/` — never
> at the project root, which would expose `src/Etc/.env`.  
> **On shared hosting (`public_html` locked)?** See **[docs/SHARED_HOSTING.md](docs/SHARED_HOSTING.md)** for the safe split layout using `UPMVC_APP_ROOT` above `public_html`.

## Option 1: Install as a Library (Recommended for New & Production Apps)

**Why Library Mode is our default recommendation:** you own **only** your `public/`, `src/Etc/.env`, `src/Etc/custom-routes.php`, `src/Etc/packages.php`, and your own `src/Modules/` — while the kernel stays cleanly inside `vendor/bitshost/upmvc`. Every future kernel improvement and security patch arrives automatically with a single `composer update bitshost/upmvc` (true portable, painless upgrades forever).

```bash
# Step 1: Install via Composer
composer require bitshost/upmvc:^2.8
# Alternative versions:
# composer require bitshost/upmvc          (latest stable)
# composer require bitshost/upmvc:dev-main (bleeding edge - risky!)

# Step 2: Copy the entry point into your own public directory
mkdir -p public
cp vendor/bitshost/upmvc/public/index.php public/
cp vendor/bitshost/upmvc/public/.htaccess public/

# Step 3: Create your host app's .env (outside vendor/ and public/)
mkdir -p src/Etc
cp vendor/bitshost/upmvc/src/Etc/.env.example src/Etc/.env
# Edit src/Etc/.env with the required settings:
# - SITE_PATH=/your-folder-name (or empty if at domain root / PHP built-in server)
# - DOMAIN_NAME=http://localhost (or your domain)
#
# Database configuration is optional (configure only when your modules need DB access)
```

> **Note on `.env` location & `UPMVC_APP_ROOT`.** Define `UPMVC_APP_ROOT` in `public/index.php`
> before `vendor/autoload.php` (already present in the shipped `public/index.php`). `Environment::load()`
> resolves `src/Etc/.env` relative to your **host application root** (`Application::getInstance()->path('src/Etc/.env')`),
> keeping secrets safely outside `vendor/` and `public/`. See
> [docs/install-as-library/](docs/install-as-library/) and [docs/KERNEL_COMMON_BMVC.md](docs/KERNEL_COMMON_BMVC.md) for details.

**Run it with:**
```bash
php -S localhost:8080 -t public
```

**Visit:** `http://localhost:8080` — Welcome homepage loads with no database. Optional demos (if installed) are discovered automatically.

## Option 2: Install as a Standalone Project (Quick Start, Learning & Intentional Kernel Fork)

Use standalone mode when you want to explore the full kernel source immediately, build a quick prototype/demo, or intentionally fork and own `src/Etc/` yourself. **Trade-off:** kernel upgrades and security patches in `src/Etc/` must be synced manually instead of via `composer update`.

Create a complete standalone upMVC project in **4 simple steps:**

```bash
# Step 1: Create project
composer create-project bitshost/upmvc yourProjectName
# Or in current directory:
# composer create-project bitshost/upmvc .

# Step 2: Navigate to project
cd yourProjectName

# Step 3: Configure .env — note the destination: src/Etc/.env, not the root
# cp src/Etc/.env.example src/Etc/.env
# Edit these 2 required settings:
# - SITE_PATH=/yourProjectName/public   # document root should point at public/
#   or SITE_PATH=                       # if the app is at domain root
# - DOMAIN_NAME=http://localhost

# Step 4: Open the site
# Welcome (`/`) needs no database. You can browse immediately after
# configuring DOMAIN_NAME / SITE_PATH.
#
# When you add your own modules (or the optional demo pack) that use PDO,
# point .env at a database — an EMPTY database is enough to avoid
# SQLSTATE[HY000] [1049] Unknown database:
#
#   CREATE DATABASE upmvc CHARACTER SET utf8mb4;
#
# - DB_NAME=upmvc
# - DB_HOST=127.0.0.1
# - DB_USER=root
# - DB_PASS=
#
# Kernel tables and demo logins: see database/README.md
#   mysql -u root -p upmvc < database/schema.sql
#   mysql -u root -p upmvc < database/seed.sql
#
# Optional demo modules (Auth, Test, Admin, React, …):
#   1. Download upmvc-demos.zip from GitHub Releases
#   2. Paste Modules/* into src/Modules/ (next to Welcome)
#   3. mysql -u root -p upmvc < database/demo-modules.sql   # or the copy inside the zip
#   4. composer dump-autoload   # optional
#   Userorm also needs: composer require gabordemooij/redbean
#
# Database settings are optional because upMVC has smart fallbacks:
# - If .env database settings are missing, it uses src/Etc/ConfigDatabase.php
# - Framework will work even without database (for static/API projects)
# - Configure database only when you need it for your modules
```

**That's it!** 🎉 Run with:
```bash
php -S localhost:8081 -t public
```

`-t public` is required — `public/index.php` is the only entry point, so serving
the project root returns 404 for every URL, including `/`.

**Visit:** `http://localhost:8081` (or adjust for `SITE_PATH`)

**Note:** Stock install is **Welcome + kernel** only. Demo modules are the optional Releases zip (steps above) — not bundled in `create-project`.

**Optional - Keep dependencies updated:**
```bash
# Update autoloader when adding new modules
composer dump-autoload

# Update dependencies
composer update
```

## � Lightweight Parameterized Routing (Optional)

You can now declare routes with simple placeholders instead of only exact paths or .htaccess rewrites.

Examples:

```php
// Exact route (unchanged)
$router->addRoute('/users', User\Controller::class, 'index');

// New: parameterized routes
$router->addParamRoute('/users/{id}', User\Controller::class, 'show');
$router->addParamRoute('/orders/{orderId}/items/{itemId}', OrderItem\Controller::class, 'detail');
```

How it works:
- Exact routes are checked first (fast hash lookup).
- If no exact match, parameterized routes are evaluated (segment by segment).
- Extracted parameters are injected into `$_GET` (e.g., `$_GET['id'] = '123'`) and also available to middleware via `$request['params']`.
- Controllers keep their simple signature: `action($route, $method)` and read params from `$_GET`.

Benefits:
- Cleaner route declarations for resource-like URLs.
- Fewer .htaccess patterns; less boilerplate loops.
- Backward compatible; you can mix exact and param routes.

Notes:
- Placeholder syntax: `{name}` (letters/digits/underscore, must start with a letter/underscore).
- Exact routes always win over parameterized routes (e.g., `/users/profile`).
- Type validation remains in your controller (e.g., `ctype_digit($_GET['id'])`).

## �🧹 Maintenance: Cache CLI

Use the cache maintenance utility to inspect and clear caches (module discovery, admin dynamic route cache, and configured cache stores).

```bash
# List available commands
php src/Tools/cache-cli.php list

# Show cache statistics
php src/Tools/cache-cli.php stats

# Clear only module discovery caches
php src/Tools/cache-cli.php clear:modules

# Clear Admin module dynamic route cache
php src/Tools/cache-cli.php clear:admin

# Clear everything (modules + admin + cache stores)
php src/Tools/cache-cli.php clear:all
```

Windows PowerShell example:

```powershell
php .\src\Tools\cache-cli.php clear:all
```

Affected components:
- Module discovery cache used by `src/Etc/InitModsImproved.php` in production mode.
- Admin dynamic route cache file: `src/Etc/storage/cache/admin_routes.php`.
- All instantiated cache stores via `App\Etc\Cache\CacheManager::clearAll()`.

Exit codes: `0` success, `1` failure, `2` unknown command.


## 🤖 AI Agent Pack (tools)

See **[AI Agent — built-in context](#-ai-agent--built-in-context-for-cursor-claude-and-local-llms)** above for the full picture. From `src/Tools/`:

```bash
php src/Tools/upmvc-next.php
php src/Tools/upmvc-next.php --goal "Audit my .env wiring" --stdout
php src/Tools/upmvc-next.php --scaffold --goal "Add Api/Bookings module"
```

Output: `docs/agent/generated/last-prompt.md` (gitignored). Details: **[docs/AGENT_PACK.md](docs/AGENT_PACK.md)**.

## ⚙️ Configuration

upMVC uses a smart **layered configuration system** with automatic fallbacks:

### Primary Configuration: `.env` file
Edit `.env` (at project root) for environment-specific settings:
- **Required:** `SITE_PATH`, `DOMAIN_NAME`, `APP_ENV`
- **Optional:** Database, mail, cache, session settings

### 🔄 Five-Level Fallback System

upMVC has intelligent fallbacks that let the system work immediately without complete configuration:

1. **Path & Domain** → `.env` or `Config.php` fallbacks
2. **Protected Routes** → `.env` or `start.php` defaults  
3. **Database** → `.env` or `ConfigDatabase.php` fallbacks
4. **Session Configuration** → Config array or hardcoded defaults (lifetime, secure, httponly)
5. **Security/Middleware** → `.env` ConfigManager or defaults (CORS, CSRF, rate limiting)

**Why?** Start coding immediately, configure gradually as you need features!

📖 **[Complete Fallback Documentation](docs/CONFIGURATION_FALLBACKS.md)** - Detailed guide with examples and troubleshooting

### 🔍 Quick Troubleshooting

If something doesn't work as expected, check:
1. `.env` file (highest priority)
2. `Config.php` fallbacks (path/domain + session)
3. `start.php` defaults (protected routes + security)
4. `ConfigDatabase.php` (database credentials)
5. `ConfigManager.php` (all .env-based defaults)

💡 **Pro Tip:** Start with just `SITE_PATH` and `DOMAIN_NAME`, add database later when needed!

#
		
## 🛣️ Routing System

upMVC v2 uses a **Router v2.0 + auto-discovery** model – you configure the core router once and let modules register themselves.

### Core Routing Flow

1. **Global Routes** → `src/Etc/Routes.php`
   - Application-wide routes (health, home, system-level endpoints).
2. **Router v2.0** → `src/Etc/Router.php`
   - Exact routes + parameterized routes (typed, validated, named).
3. **Module Auto‑Discovery** → `src/Etc/InitModsImproved.php`
   - Scans `src/Modules/*` and automatically wires module routes.

### Autoloading (Composer)

Composer now handles everything via a **single PSR‑4 root**:

```json
"autoload": {
    "psr-4": {
        "App\\": "src/"
    }
}
```

- No per‑module namespace entries needed **in composer.json** – all modules live under the single `App\` tree.
- Inside your module code you still declare normal namespaces like `App\Modules\Blog`, `App\Modules\Shop`, etc. – Composer autoload will resolve them automatically.
- After adding new modules, run: `composer dump-autoload`

### Quick Start: Add a Module with Routes

1. Create your module under `src/Modules/Yourmodule/` (Controller, View, etc.).
2. Expose routes from the module via its `Routes`/`routes` method (see docs and examples).
3. Ensure `InitModsImproved` is in use – it will auto‑discover and register the module.
4. Visit the module URL; Router v2.0 + middleware handle the rest.

**Examples & Guides:**
- Optional demos (`Test`, `Admin`, …) ship in the Releases zip — not in a stock clone.
- Read: [docs/routing/THE_COMPLETE_PICTURE.md](docs/routing/THE_COMPLETE_PICTURE.md), [docs/routing/ROUTING_GUIDE.md](docs/routing/ROUTING_GUIDE.md), [docs/routing/ROUTER_V2_EXAMPLES.md](docs/routing/ROUTER_V2_EXAMPLES.md), and [docs/ROUTING_HTACCESS.md](docs/ROUTING_HTACCESS.md) (for optional `.htaccess` rewrite patterns).

---

# Steps
#
 - Copy `src/Etc/.env.example` to `src/Etc/.env` — it stays in that folder, which is where `Environment` reads it — and fill in `SITE_PATH`, `DOMAIN_NAME`, and database credentials.
 - For mail: configure `src/Modules/Mail/MailController.php` with your SMTP settings (or use `.env` `MAIL_*` keys).
 - Make your module in the MVC style (model, view, controller).
 - **`src/Common/Bmvc/`** is the shared skeleton (BaseModel / BaseView / BaseController / BaseApiController) — **not** the kernel, **not** optional demo bloat. Welcome does not extend it; you may ignore it or (recommended) add host `AppModel` / `AppView` that extend it, then extend those in modules. Full standalone vs library + update scenarios: [docs/KERNEL_COMMON_BMVC.md](docs/KERNEL_COMMON_BMVC.md).
 - Prefer extending BMVC via your own `App*` classes (especially in **library** mode — never edit `vendor/.../Bmvc`). Default view base: `BaseView`.
 - Make a distinctive namespace for each module under `App\Modules\YourModule`.
 - Your module routes should be kept under `src/Modules/YourModule/Routes/Routes.php`.
 - `InitModsImproved` (`src/Etc/InitModsImproved.php`) auto-discovers and registers routes — no manual wiring needed.
 - After adding new modules, refresh the autoloader:
 - `composer dump-autoload`

### You have more than one method of accomplishing things in example modules, upMVC - don't enforce RULES like others do, but respect architecture models MVC, MMVC, and pure PHP and OOP programming rules.

#
#

# The Names Convention
#
## Considering recommendations:
 - Model, View, Controller - will be called without using module name in their name. For example, module name = books:
 - Model.php - class Model; View.php - class View; Controller.php - class Controller;
 - and make a distinctive namespace for each module, mirroring its folder - e.g. `namespace App\Modules\Books;`
 - Your module routes should be kept under `src/Modules/YourModule/Routes/Routes.php`:
   - `Routes.php` class `Routes` in `src/Modules/Books/Routes/`
   - namespace `App\Modules\Books\Routes`
#
#
##
## The optional demo modules (Auth, Mail, Test, React, …) are illustrative only.
## Download them from GitHub Releases when you want show-off code; delete any
## folder under src/Modules/ anytime. Stock create-project ships Welcome only.
## Homepage `/` is set in src/Etc/custom-routes.php — change it to your module.

##

#
### Architecture Diagram (`upMVC v2.8`)

![upMVC v2.8 — Request Lifecycle & Composable Architecture](docs/assets/upmvc-v2.8-architecture.jpg)

### Project Structure (`upMVC v2.8`)

![upMVC v2.8 — Modern Project Structure](docs/assets/upmvc-v2.8-project-structure.jpg)


#
#
#
### "Many noFrameworks may look very appealing at first glance because they seem to reduce web application development to a couple of trivial steps leading to some code generation and often automatic schema detection, but these same shortcuts are likely to be your bottlenecks as well since they achieve this simplicity by sacrifizing flexibility and performance."

<a href="https://toys.lerdorf.com/the-no-framework-php-mvc-framework" target="_blank">All NoFramweworks: "achieve this simplicity by sacrifizing flexibility and performance" Rasmus Lerdorf</a>



upMVC - MMVC, PHP MVC with modules. Modular MVC(Model, View, Controller) derive from Hierarchical Model‐View‐Controller (HMVC).	
											

Introducing MODULAR MVC - Empowering Your Development

In the realm of modern noFrameworks, it often feels like they do everything except what truly matters. These noFrameworks tend to add layers of abstraction that demand you to learn new skills and pathways whenever you decide to switch. They also tend to clutter themselves with superfluous options, solving simple problems in needlessly convoluted ways. 

Consider PHP, including its blade templating engine. Why introduce yet another template engine when PHP is already equipped for the task? Delving into a new noFramework often necessitates a substantial relearning effort, pushing you far beyond your existing PHP knowledge.

So, why should you choose MMVC?

MMVC, standing for Modular Model View Controller, is not about reinventing the wheel. Instead, it's about optimizing the use of exceptional components. It offers a structured, straightforward approach, and its versatility proves invaluable for project management and development.

But why MMVC specifically?

1. **Modularity:** MMVC allows you to work on a module without impacting the rest of your project. Modules can be interchanged and integrated seamlessly, enhancing your development agility.

2. **Language Freedom:** Perhaps most importantly, you have the freedom to write your modules in your preferred language, whether it's PHP, JS, PYTHON, or modern technologies like TS, React, Vue, Preact. There are no constraints on your creativity.

3. **Development-Centric:** MMVC was designed with development in mind. You can steer your project in any direction you desire, utilizing your own autoloader or composer autoload. Composer/packagist usage is optional, not obligatory.
4. **"Islands"** of Interactivity: Within this PHP-generated HTML, you strategically place interactive components built with noFrameworks like React, Vue, Preact or Svelte. These components handle dynamic elements, such as user interactions, real-time updates, and animations. Read here: <a href="https://upmvc.com/Blog/The-Rise-of-%22PHP-Islands%22:-A-Hybrid-Approach-to-Web-Development/#wbb1" target="_blank">The Rise of "PHP Islands": A Hybrid Approach to Web Development</a>

What truly sets MMVC apart is its ability to harness the latest PHP capabilities without constraint. No more endless loops, as this noFramework liberates your development possibilities.

## 🤝 Contributors

- **Adrian D / BitsHost Team** — Creator, Architecture & Lead Maintainer
- **AI Engineering Co-Authors:**
  - **Cursor / Claude** — Kernel hardening, SaaS/Payments pack wiring, agent knowledge pack
  - **Google Antigravity** — Security & architecture audits (`v2.7.1`, `payments-pack v0.2.2`), `Validator` fixes (`v2.8.0`), `upMVC-Jobs-Pack`, `upMVC-Files-Pack`, ecosystem architecture docs

##
BitsHost Team

