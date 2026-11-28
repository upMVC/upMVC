# upMVC & upMVC-SaaS Ecosystem Architecture

A pragmatic technical guide to how the **upMVC** suite is structured, what problems it solves, its project shapes and code patterns, where it fits well, and where it should **not** be forced.

---

## 1. Why This Architecture Exists

Most real-world B2B web applications (inventory, workshops, CMMS, invoicing, distributor-feed catalogs, client portals) tend to end up in one of two extremes:

1. **Heavyweight frameworks or monolithic platforms** — dozens of abstraction layers, magic service containers, fragile plugin/patch systems, or painful major-version upgrades.
2. **"From scratch" code generated quickly (including with AI)** — where every new project reinvents routing, JWT auth, multi-tenant isolation, and payment flows, and re-introduces the same security bugs each time.

**upMVC** takes a third path: **a minimal, explicit PHP 8.3+ kernel ("Direct PHP First, Zero Magic")**, combined with **composable Composer packages** for multi-tenancy and payments, wired into a thin starter (`upMVC-SaaS`).

The goal is not to replace Laravel or Symfony for every use case, but to provide a predictable foundation that can be read end-to-end in 15 minutes, audited without guesswork, and extended cleanly by both human developers and AI coding assistants.

---

## 2. Three-Layer Composable Stack

Reusable infrastructure is strictly separated from product domain code:

```text
┌───────────────────────────────────────────────────────────────────┐
│  3. Host App / Starter (upMVC-SaaS or standalone app)             │
│     public/ · src/Etc/.env · src/Etc/packages.php                 │
│     src/Modules/ (product domain modules only)                    │
└───────────────────────────────┬───────────────────────────────────┘
                                │ Composer (^semver)
        ┌───────────────────────┴───────────────────────┐
        ▼                                               ▼
┌─────────────────────────────────┐   ┌─────────────────────────────────┐
│  2a. bitshost/upmvc-saas-pack   │   │  2b. bitshost/upmvc-payments-pack│
│  Auth, JWT, Tenants, Plans,     │   │  payment_intents, Stripe,       │
│  RBAC, Platform Admin, Flags    │   │  Bank Transfer, Cash, Manual    │
│                                 │   │  optional standalone; required  │
│                                 │   │  on upMVC-SaaS starter          │
└───────────────┬─────────────────┘   └────────────────┬────────────────┘
                └──────────────────┬───────────────────┘
                                   ▼
┌───────────────────────────────────────────────────────────────────┐
│  1. bitshost/upmvc (Thin Core Kernel — Library / Standalone)      │
│     Router · Middleware (CORS, JWT, RateLimit, CSRF, Auth)        │
│     Environment · PDO Database · ProtectedRoutes · Auto-Module    │
└───────────────────────────────────────────────────────────────────┘
```

### Wiring Packages in the Host App (`src/Etc/packages.php`)

The host application does not fork or copy package code — it registers Service Providers declaratively:

```php
<?php

return [
    \BitsHost\UpmvcSaas\SaasServiceProvider::class,
    \BitsHost\UpmvcPayments\PaymentsServiceProvider::class,
];
```

Each package registers its own routes, module paths, migrations, and protected routes with the kernel. Security fixes in the kernel or a pack (e.g. `upmvc 2.7.1`, `upmvc-payments-pack 0.2.2`) propagate to dependent projects via `composer update`, without manual merges over domain code.

---

## 3. Standard Project "Shape"

A major practical benefit of this system is **structural consistency**. Whether you build a standalone single-tenant app or a multi-tenant SaaS, the folder anatomy stays predictable:

```text
project/
├── public/                 # The ONLY web root (index.php, assets, js, lang)
├── storage/                # Private files (uploads, feeds, captures) — NEVER under public/
├── database/migrations/    # Explicit, versioned SQL migrations
├── scripts/                # CLI setup (generate .env, 32-byte keys, 0600 permissions)
├── src/
│   ├── Etc/                # .env, .env.example, packages.php (optional, for packs)
│   └── Modules/
│       ├── Site/           # Public shell (thin HTML/JS/CSS)
│       ├── AdminApp/       # Admin / backoffice shell
│       ├── ClientApp/      # Client shell (standalone) or TenantApp/ (SaaS)
│       └── Api/
│           └── Modules/    # Universal upMVC pattern (BOTH standalone AND SaaS):
│               ├── Auth/           # Login / JWT (local in standalone, or from saas-pack)
│               ├── <Endpoint1>/    # e.g. standalone: Appointments/, Jobs/, Catalog/, Orders/
│               ├── <Endpoint2>/    # e.g. SaaS B2B: WorkOrders/, Assets/, Invoices/, Reports/
│               └── PlanBilling/    # Host bridge — example from upMVC-SaaS (not in kernel)
├── tests/                  # Unit + Integration (PHPUnit + PHPStan)
├── vault/                  # Local-only, gitignored (audits, local notes, dev credentials)
├── AGENTS.md               # Explicit architecture & security rules for AI and developers
├── CHANGELOG.md            # Release notes (Git tags are the published versions)
└── VERSION                 # Optional — some products use it for UI badge / /api/health
```

> **Important:** `src/Modules/Api/Modules/*` is **not** SaaS-only. It is the standard API-first pattern of `upMVC` and works identically in a plain standalone project (no SaaS packs at all), where each sub-module under `Api/Modules/` owns a cohesive group of domain endpoints (`/api/appointments`, `/api/jobs`, `/api/orders`, etc.). If a standalone product later evolves into a multi-tenant SaaS, the `Api/Modules/` layout stays intact — you add the packs and billing layer without rewriting the app.
>
> **Folder ≠ URL:** on disk the API tree is `src/Modules/Api/Modules/{Domain}/`; public routes are usually `/api/...` (e.g. `/api/billing/checkout`). Do not expect a literal `/api/modules/...` path unless you register one.

### Why This Shape Works

1. **`public/` vs. `storage/` boundary:** prevents accidental exposure of private uploads, `.env` files, or internal exports.
2. **API-first backend (`Api/Modules/*` → `/api/...`) + complete frontend freedom:** once the API backbone is in place (routing, JWT, RBAC, CORS, rate-limiting), new features are clean data endpoints. There is zero UI lock-in — the same backend can serve plain PHP/HTML/JS views, **React islands** on interactive screens, a full **React/Vite SPA**, a mobile WebView shell, or an external Python/CLI agent without duplicating business logic.
3. **Clean Standalone → SaaS upgrade path:** start single-tenant to ship fast, keep the exact same `Api/Modules/*` layout, and compose `upmvc-saas-pack` + `tenant_id` scoping when multi-tenancy is actually needed.
4. **AI-friendly and maintainable over 3–5 years:** with no hidden container magic, every file can be read in isolation. Paired with clear rules in `AGENTS.md`, both new teammates and AI assistants can add modules without guessing conventions.

---

## 4. Key Patterns & Concrete Code Examples

### 4.1 Explicit Per-Route Middleware

Middleware is declared directly on each route, making security boundaries immediately visible (including server-to-server webhooks with **no** JWT and **no** CORS).

> Excerpts below are from the **[upMVC-SaaS](https://github.com/upMVC/upMVC-SaaS) starter** (`PlanBilling` host module) — illustrative ecosystem patterns, not files that ship inside the kernel `src/` tree.

```php
<?php
// upMVC-SaaS: src/Modules/Api/Modules/PlanBilling/Routes/Routes.php

use App\Modules\Api\Modules\PlanBilling\Controller;

/** @var \App\Etc\Router $router */
$router->addRoute('/api/billing/checkout', Controller::class, 'checkout', ['cors', 'jwt'], ['POST']);
$router->addRoute('/api/billing/fulfill',  Controller::class, 'fulfill',  ['cors', 'jwt'], ['POST']);

// Stripe webhook: no JWT, no CORS — authenticated strictly via HMAC signature
$router->addRoute('/api/billing/webhook',  Controller::class, 'webhook',  [],              ['POST']);
```

### 4.2 Explicit RBAC at Entry & Payer ≠ Operator Separation

In SaaS billing, a common pitfall is allowing the payer (`tenant_owner`) to mark their own offline payment as `succeeded`. In `PlanBilling`, allowed roles are checked on the first line of each action, and client-requested drivers are restricted to a server-side allowlist:

```php
public function checkout(): never
{
    $this->requireRole('tenant_owner');

    $body     = $this->requireFields(['plan_id']);
    $tenantId = (int) ($this->user['tenant_id'] ?? 0);
    if ($tenantId < 1) {
        $this->error('No tenant in token', 403);
    }

    // Client may only pick a driver present in BILLING_ALLOWED_DRIVERS (.env)
    $driverName = $this->resolveCheckoutDriver(
        isset($body['driver']) ? (string) $body['driver'] : null
    );
    // ...
}

public function fulfill(): never
{
    // Offline payment confirmation & plan activation: platform operator only
    $this->requireRole('platform_admin');
    // tenant_id is resolved from payment_intents, not from the admin JWT
    // ...
}
```

### 4.3 Direct PDO, Atomic Transactions & Explicit SQL

Critical writes use prepared PDO statements inside explicit transactions on a single connection. Example of idempotent plan activation (replay-safe and preserving administrative `suspended` status):

```php
public function fulfillAndActivate(int $tenantId, int $paymentId, int $planId): array
{
    try {
        $this->conn->beginTransaction();

        // Atomically consume the succeeded payment once (idempotent)
        if (!$this->tryFulfillPlanPayment($tenantId, $paymentId)) {
            $this->conn->rollBack();
            return ['ok' => false, 'reason' => 'already_fulfilled'];
        }

        // Activate plan without overriding an admin suspension
        if (!$this->activatePlan($tenantId, $planId)) {
            $this->conn->rollBack();
            return ['ok' => false, 'reason' => 'activate_failed'];
        }

        $this->conn->commit();
        return ['ok' => true];
    } catch (\Throwable $e) {
        if ($this->conn->inTransaction()) {
            $this->conn->rollBack();
        }
        error_log('PlanBilling fulfillAndActivate: ' . $e->getMessage());
        return ['ok' => false, 'reason' => 'transaction_failed'];
    }
}
```

### 4.4 Proper Webhook HTTP Semantics & Zero Error Leaks

- Invalid signature: generic `400` response (details go only to `error_log`).
- After valid HMAC verification:
  - terminal business states (suspended tenant, already fulfilled, amount mismatch) → **`200 OK`** + `error_log`, avoiding 72-hour provider retry loops;
  - transient infrastructure failures (DB deadlock/timeout) → **`500`**, so the provider retries automatically.
- Client responses never expose `$e->getMessage()` or unfiltered gateway `raw` payloads (only an explicit allowlist such as `iban`, `bic`, `beneficiary`, `bank_name`, `instructions`).

### 4.5 First-Class Offline Payments Alongside Cards

In B2B SaaS (especially across Europe), a large share of subscriptions are paid via bank transfer or invoice, not exclusively by card. `upmvc-payments-pack` handles both flows uniformly:
- **Online (`stripe`):** `client_secret` → card confirmation → HMAC webhook → automatic activation.
- **Offline (`bank_transfer`, `cash`, `manual`):** bank instructions returned to tenant → confirmation by `platform_admin` once funds clear → atomic activation.

---

## 5. Reference Product Archetypes

The same kernel and `Api/Modules/*` → `/api/...` pattern cover multiple product archetypes without changing your mental model:

| Product Archetype | Stack Mode | Architectural Fit |
| :--- | :--- | :--- |
| **High-volume feed catalog / shop** | `upMVC` standalone | Distributor CSV/XML ingest → SQL, markup rules, card + COD/bank checkout, token-protected TSV/XML exports (e.g. Google Merchant). No heavy e-commerce plugin stack. |
| **Single-tenant operational app + external agents** | `upMVC` standalone, API-first | Bookings, client + admin shells, plus local on-site agents (e.g. Python over outbound HTTPS, no port-forwarding, short-lived job tokens, private uploads in `storage/`). Same layout as SaaS for future migration. |
| **Multi-tenant B2B vertical SaaS** | `upMVC-SaaS` (`upMVC` + `saas-pack` + `payments-pack`) | Strict `tenant_id` isolation, domain roles layered over pack RBAC, card + bank subscriptions, feature flags, central `platform_admin`, `/api/health`. |
| **Mobile client (WebView + native hardware bridge)** | Complementary pattern over `Api/Modules/*` → `/api/...` | Web UI delivered in a mobile WebView consuming the same API, paired with a minimal native bridge strictly for hardware (NFC payments, thermal printers, camera) — zero duplicated business logic. |

---

## 6. Why an Audited Thin Boilerplate — Even When Working With AI

A fair question today is: *"If an AI coding assistant can generate code in minutes, why not start every project from scratch?"*

In practice, a thin, composable boilerplate (`upMVC` + `upMVC-SaaS`) solves three problems that "from scratch" generation amplifies:

1. **You pay the security audit cost once, not per project:** code generated from scratch routinely re-introduces the same classic flaws (spoofable `X-Forwarded-For` rate limits, 4xx webhook retry loops, missing RBAC on status updates, leaked exception messages, non-atomic DB writes). With versioned packages, the foundation is hardened once and reused.
2. **Day-2 maintenance:** across five separate "from scratch" projects, one infrastructure bug means five manual patches. In a composed stack, one fix in the kernel or a pack rolls out via `composer update`.
3. **AI performs better with clear constraints than on a blank page:** inside a small, transparent structure paired with `AGENTS.md`, AI assistants stop inventing different architectures per session and go straight to shipping domain modules that follow your routing, RBAC, and tenant-scoping rules.

*Note:* "AI from scratch" is still great for throwaway prototypes or one-off scripts. For products that charge money and need to be maintained for years, a hardened thin foundation plus AI on top is both faster and safer.

---

## 7. Where It Fits — and Where Not to Force It

Every honest architecture knows its boundaries.

### Strong Fit
- **Vertical B2B SaaS** (fleets, workshops, CMMS, clinics, invoicing, niche CRM, HR/time-tracking) with multi-tenancy, RBAC, and mixed card + bank billing.
- **Internal business apps / custom ERPs** running lean on modest VPS/LAMP infrastructure and maintained for years by small teams.
- **API backends** serving plain HTML/JS views, React islands, full SPAs, mobile WebViews, or external hardware agents.
- **AI-assisted workflows**, where small surface area and explicit code cut debugging time and architectural drift.

### Poor Fit
- **Massive persistent WebSocket / real-time systems** (large-scale chat, multiplayer gaming, video streaming) — classic request-response PHP-FPM is not the right tool (prefer Go, Node.js, or Elixir).
- **Generic B2C storefronts** that need hundreds of ready-made marketing and courier plugins on day one (Shopify/WooCommerce are cheaper to launch).
- **Heavy ML / Data Engineering pipelines** (Python ecosystem).

---

## 8. Practical Takeaway

The value of **upMVC + upMVC-SaaS** is not the number of built-in features, but **what it eliminates**:
- it eliminates rebuilding core plumbing (routing, JWT, CORS, rate-limiting, multi-tenancy, payments) on every project;
- it eliminates "magic framework" surprises during debugging and security audits;
- it keeps one consistent mental model (`Api/Modules/*` + `/api/...` routes + thin shells + Composer packs) that scales cleanly from a standalone single-tenant app to a multi-tenant SaaS and mobile/external clients.
