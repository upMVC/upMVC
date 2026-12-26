# Changelog

## [Unreleased]

## v2.8.4 - Security hygiene & atomic rate limiting (2026-12-26)

Hardens file-based rate limiting (`flock(LOCK_EX)`, write-before-truncate, fail-closed on I/O or corrupt JSON, scoped GC), makes `X-Real-IP` opt-in (`TRUST_X_REAL_IP=true`), moves request/error IP logging to `TrustedProxies::clientIp()`, adds `REQUEST_LOGGING=false` opt-out, and aligns CORS/session/debug defaults across `ConfigManager` and `.env` templates.

> **Upgrade note (`X-Real-IP`):** Hosts behind a trusted proxy that sends **only** `X-Real-IP` (without `X-Forwarded-For`) must set `TRUST_X_REAL_IP=true` in `.env`. Proxies that set `X-Forwarded-For` (Caddy, Nginx, ALB) are unaffected.

### Security
- **Atomic, fail-closed file locking for rate limiting** — `Security::rateLimit()` and `RateLimiter::consume()` now execute their read-modify-write cycle under a single exclusive `flock(LOCK_EX)`, write before truncating, and fail closed when the bucket file cannot be opened, locked, parsed (corrupt JSON), or persisted. `RateLimiter::recordFailure()` uses the same exclusive lock and logs an error if persistence fails.
- **Scoped rate-limit GC** — `Security::cleanupRateLimitFiles()` only deletes kernel `{md5}.json` files and `RateLimiter::cleanup()` only deletes action `{action}_{md5}.json` files (respecting configured `RATE_LIMIT_*_WINDOW` ceilings), preventing cross-deletion of active lockouts.
- **Opt-in `X-Real-IP`** — `TrustedProxies::clientIp()` now ignores `X-Real-IP` by default (preventing spoofing when a proxy does not overwrite it) and honours it only when `TRUST_X_REAL_IP=true` and `X-Forwarded-For` is absent.
- **Proxy-aware IP logging** — `LoggingMiddleware` and `ErrorHandler` now log `TrustedProxies::clientIp()` instead of raw `REMOTE_ADDR`.

### Changed
- **`REQUEST_LOGGING` opt-out** — `Start.php` respects `REQUEST_LOGGING=false` (mapped to `logging.requests_enabled`, default `true` for BC) so production hosts behind Apache/Nginx/Caddy can disable duplicate per-request file logging.
- **Aligned config & `.env` defaults** — `CORS_ALLOWED_HEADERS` now defaults to `Content-Type,Authorization,X-CSRF-Token,X-Requested-With` in `ConfigManager`, `.env.example`, and auto-generated `.env` templates; `SESSION_LIFETIME` defaults to `3600`; `.env.example` sets `APP_DEBUG=false` and marks `SESSION_DRIVER`/`SESSION_ENCRYPT` as reserved.

### Fixed
- **`FileCache::has()` with `null` values** — uses an internal sentinel so cached `null` entries are reported as present instead of cache misses.

### Tests
- `TrustedProxiesTest`: opt-in `TRUST_X_REAL_IP` behaviour and non-fallback when `X-Forwarded-For` is present.
- `KernelHygieneTest`: proxy-aware `LoggingMiddleware`, `FileCache::has()` with `null`, `ConfigManager` hygiene defaults, fail-closed rate limiting when storage is unwritable or bucket JSON is corrupt/truncated, and scoped GC isolation between kernel and `RateLimiter` files.

## v2.8.3 - Proxy-aware rate limiting (2026-12-26)

Fixes the named `rate_limit` middleware behind a reverse proxy and adds `RateLimiter::consume()`, JSON 429 responses and `RATE_LIMIT_WINDOW`. **Hosts behind a proxy should set `TRUSTED_PROXIES` (e.g. `127.0.0.1`) and require `^2.8.3`.** Pairs with `upmvc-saas-pack` 1.4.0, which applies the same fix to its login / signup / register limits.

### Security
- **`rate_limit` middleware behind a reverse proxy** — the named `rate_limit` middleware keyed its bucket on raw `REMOTE_ADDR`. Behind Caddy / nginx / a load balancer every request arrives from the proxy address, so all clients shared one bucket: one client could exhaust it for everyone, and no single client was actually limited. It now uses `TrustedProxies::clientIp()`, which reads forwarding headers only when `REMOTE_ADDR` is listed in `TRUSTED_PROXIES` and takes the right-most untrusted `X-Forwarded-For` hop. Without `TRUSTED_PROXIES` the behaviour is unchanged (`REMOTE_ADDR`, not spoofable). Set `TRUSTED_PROXIES=127.0.0.1` (or your proxy CIDR) when running behind a proxy.

### Added
- **`RateLimiter::consume()`** — check and record one hit in a single call, for general API action buckets.
- **JSON 429 from `rate_limit`** — on `/api/…` or `Accept: application/json` the middleware answers `{"success":false,"error":"Rate limit exceeded","retry_after":N}` with `Retry-After`; HTML requests keep the plain-text body.
- **`RATE_LIMIT_WINDOW`** — env key mapped to `security.rate_limit_window` (default 3600 s) and used by the `rate_limit` middleware and its `Retry-After`; listed in `.env.example`.

### Changed
- **`TrustedProxies::clientIp()`** — client IP resolution moved into the kernel so `src/Etc` does not depend on `src/Common`. `RateLimiter::getClientIp()` keeps its signature and delegates to it.

### Docs / agent
- Agent rules: never key rate limits on raw `REMOTE_ADDR`; never read identity / role / `tenant_id` from request input (`$_REQUEST`, `$_GET`, `$_POST`, cookies) — only from `$GLOBALS['current_user']` set by the `jwt` middleware, failing closed when missing. SaaS rule: use `SaasApiController::requireUser()` / `requireUserTenantId()` (saas-pack ≥ 1.4).
- Agent rules: `Routes/Routes.php` class contract, single multi-verb `addRoute()` per path, distinct PDO placeholders.
- `verified_against` → **v2.8.3** + `upmvc-saas-pack` v1.4.0.

### Tests
- `TrustedProxiesTest`: `clientIp()` without trusted proxies, behind a loopback proxy, right-most untrusted hop vs spoofed first entry, CF header ignored unless opted in, invalid `REMOTE_ADDR`.
- `RateLimiterTest`: `consume()` checks and records in one call.

## v2.8.2 - PHPMailer 7.4 Security Upgrade & Docs/Test Polish (2026-12-05)

Security dependency patch and minor documentation/test alignment release.

### Security
- Upgraded `phpmailer/phpmailer` requirement from `^6.9` to `^7.4` (`v7.4.1`) to address 8 PHPMailer `<7.4.0` advisories (`composer audit --no-dev` clean).
- Added `upmvc-psr-bridge` to the covered package list in `SECURITY.md`.

### Changed
- Aligned `tests/ExampleTest.php` PHP version assertion to `>= 8.3` (matching `composer.json`).
- Updated `verified_against` in `docs/KERNEL.md` and Agent Pack (`docs/agent/*.json`) to `v2.8.2`.

## v2.8.1 - Agent Pack v1.2.0, Universal Packs Docs, SECURITY.md & Packagist SEO (2026-11-29)

Documentation, security policy, Composer/Packagist metadata, and AI Agent Pack sync release (no PHP runtime changes since `v2.8.0`).

### Added
- `SECURITY.md` — supported versions (`2.8.x`, `2.7.x`), private vulnerability reporting, and production security defaults.
- `docs/assets/upmvc-v2.8-architecture.jpg` & `docs/assets/upmvc-v2.8-project-structure.jpg` — updated v2.8 architecture and project-structure diagrams.
- Official Universal Packs catalog in `README.md`, `docs/ECOSYSTEM_ARCHITECTURE.md`, and Agent Pack: `bitshost/upmvc-jobs-pack`, `bitshost/upmvc-files-pack`, `bitshost/upmvc-psr-bridge` (`^0.1.0`).

### Changed
- **Composer / Packagist metadata (`composer.json`):** modernized `description`, added top-level `homepage` (`https://upmvc.com`) and 15 SEO `keywords`.
- **Agent Pack (`v1.2.0`):** synced `AGENTS.md`, `upmvc-knowledge.json`, `upmvc-rules.json`, and `upmvc-workflows.json` with `v2.8.0` `Validator` fail-closed/numeric behavior, `v2.7.1` proxy/security env keys, Payer ≠ Operator SaaS rules, and official universal packs.
- **`README.md` & kernel docs:** removed obsolete 2024 `.htaccess` screenshots, updated library-mode `.env` note (`Application::path('src/Etc/.env')`), updated `KERNEL_COMMON_BMVC.md` to `^2.8`, and added Contributors section.

## v2.8.0 - Micro Events + dumb Validator (2026-11-28)

Thin Core 2.8: frozen pack/host contracts for sync pub/sub and array validation. **Hosts / starters should require `^2.8.0` (or update the lock) to pick this up from Packagist.** Deep HTTP CI / hardening remains on the separate blueprint track (not this release).

### Added — frozen contract

| API | Role |
|-----|------|
| `App\Etc\Events::listen(string $event, callable $listener): void` | Register sync listener |
| `App\Etc\Events::emit(string $event, array $payload = []): void` | Fire sync; payload is a plain array |
| `App\Etc\Events::flush(): void` | Clear listeners (tests) |
| `App\Etc\Validator::validate(array $data, array $rules): array{ok, errors}` | Dumb schema check |

- **Events** — process-local sync pub/sub only. No priority, wildcards, async, queues, Event objects, or history.
- **Validator** — rules: `required`, `string`, `int`, `float`, `numeric`, `bool`, `email`, `array`, `min:N`, `max:N`, `in:a,b`. No DB / tenant / plan awareness.
- **Legacy** — `App\Etc\Events\EventDispatcher` remains but is **not** the pack surface; use `App\Etc\Events` (remove dispatcher in 3.0).

### Fixed (Validator, pre-tag)
- `min:`/`max:` on `int`/`float`/`numeric` compare numeric value, not string length.
- `min:`/`max:` bounds use `(float)` so decimals like `0.5` / `99.99` are preserved.
- Unknown rules (e.g. typo `integer`) throw `\InvalidArgumentException` — fail-closed.

### Docs / agent
- `docs/KERNEL.md` Events+Validator section; agent `events_contract` / `validator_contract`; `verified_against` → **v2.8.0**.

### Tests
- `EventsTest`, `ValidatorTest` (15 cases) — covered by `composer check` (PHPStan level 5 + PHPUnit).

## v2.7.1 - Security hardening (Phase 1–2b + regression fixes) (2026-11-28)

Ship of Git-surface + kernel auth hardening that landed on `main` after the `2.7.0` tag, plus fixes for regressions introduced by Phase 2b (`fix/phase2b-regressions`). **Hosts / starters should require `^2.7.1` (or update the lock) to pick this up from Packagist.**

### Security (fix Phase 2b regressions)
- **custom-routes** — registered once in `Routes` *after* all module paths (restores pack→app→custom order; no static flag).
- **TrustedProxies** — shared helper with CIDR; `CF-Connecting-IP` only if `TRUST_CF_HEADER=true`.
- **cleanUrlSitePath** — segment boundary (`/app` ≠ `/apple`); trailing-slash normalize.
- **BaseController(Orm) / ResponseHelper** — resolve path first; isolated extract closure; reject `..` fail-closed.
- **Auth JSON** — `/api` and `/api/…` only (not `/apiInfo`); no `intended_url` on JSON 401.

### Security (Phase 2b follow-ups)
- **AuthMiddleware** — `/api` or `Accept: application/json` → 401 JSON (aligned with named `auth`).
- **Config::cleanUrlSitePath** — prefix-only strip (no mid-path `str_replace`).
- **RateLimiter** — storage via `Application::path('storage')` when booted; XFF rightmost non-trusted hop; read `TRUSTED_PROXIES` from `$_ENV` too.
- **ConfigManager** — always load app/database from Environment (library hosts without `Config.php` stubs).
- **Router::route** — `preg_quote` + `rawurlencode` on named URL params.
- **BaseController / Orm** — view paths resolved under `Modules/` with `realpath` (no `..`).

### Security (Phase 2)
- **Router** — `405` / method check runs *after* global middleware (CORS preflight + auth globals first).
- **JWT** — require `alg=HS256`, `exp`, honour `nbf`; strict base64; `JWT_SECRET` ≥ 32 bytes; `REDIRECT_HTTP_AUTHORIZATION` / Apache header fallbacks.
- **CSRF** — named `csrf` middleware on `POST|PUT|PATCH|DELETE`; token from POST or `X-CSRF-Token` (no query).
- **Session** — `use_strict_mode`, `use_only_cookies`, `gc_maxlifetime` aligned; `requestLooksHttps()` trusts forwarded proto only via `TRUSTED_PROXIES`.
- **Auth** — named `auth` matches `authenticated`/`logged`; JSON/`/api` → 401 JSON; browser → 302 `BASE_URL`+login; `intended_url` same-origin path only.
- **Headers / CORS** — global `SecurityHeadersMiddleware`; CORS trims origins, `Vary: Origin`; refuse `*` + credentials (no arbitrary Origin reflection).
- **BMVC** — `EXTR_SKIP` on extract; no CSRF via GET; Orm redirect via `Location`; BaseViewModern HTML escape + pinned Alpine 3.14.8; `noopener` on blank targets; `BaseModel::update` positional binds (no `:id` collision); `ResponseHelper` uses `Modules/`.
- **AuthMiddleware** — `/admin/*` also covers `/admin`; intended path rejects control chars.
- **RateLimiter** — strip CR/LF from login log fields.

### Security (Phase 1)
- **Router** — path params always overwrite `$_GET` (path wins over query pollution).
- **ErrorHandler** — strip frame `args` before logging / formatting traces.
- **Cache** — `unserialize(..., ['allowed_classes' => false])` in `FileCache` + legacy `Cache`; deprecate `App\Etc\Cache` (prefer `CacheManager`); legacy cache dir under `storage/cache`.
- **BaseModel / BaseModelOrm** — identifier regex + backtick quoting; optional `$fillable`; remove `FILTER_SANITIZE_STRING` / `htmlspecialchars` from model layer; cap pagination page size; safe advanced WHERE/ORDER BY; ORM `$conn` set on every instance.
- **RateLimiter** — default IP is `REMOTE_ADDR` only; proxy headers only when peer is in `TRUSTED_PROXIES`; reject unsafe `$action` names.
- **Ops** — CLI-only guards on `cache-cli.php` / `upmvc-next.php`; `composer audit` in CI; untrack `composer.phar` + rate-limit JSON junk.

### Docs / agent
- Agent pack `verified_against` → **v2.7.1**; product shapes how-to remains under `docs/PRODUCT_SHAPES.md`.

### Tests
- `TrustedProxiesTest`, `CustomRoutesRegistrationTest`, `BaseControllerViewScopeTest`; extended CleanUrl / RateLimiter / AuthMiddleware edge cases.

## v2.7.0 - Empty protected-route defaults + QA scripts (2026-11-26)

### Changed
- **Protected routes (honesty)** — `Start::$defaultProtectedRoutes` is now `[]` (Thin Core). Empty `PROTECTED_ROUTES` no longer injects demo paths (`/admin/*`, `/moda`, …). App areas: set `PROTECTED_ROUTES` in `.env`. Packs keep using `Application::addProtectedRoutes()`. Extracted `Start::resolveProtectedRouteList()` for a clear env ∪ provider contract (non-empty env **replaces** defaults, then unions providers).
- **Docs / agent** — Config STEP 4, `.env.example`, KERNEL, knowledge, CORE_AREAS aligned; demos zip must set env for demo protection.
- **QA** — `composer` scripts `test` / `analyse` / `check`; PHPStan raised to `^2.2` (level 5 unchanged).

### Tests
- `ProtectedRoutesResolveTest` covers empty defaults, env replace, and Application union.

## v2.6.1 - Session cookie Secure on HTTPS (2026-11-26)

### Changed
- **Session cookie Secure** — `Config::requestLooksHttps()` detects HTTPS (incl. `X-Forwarded-Proto` / `Front-End-Https`). If `.env` leaves `SESSION_SECURE=false` but the request is TLS, the session cookie is still marked Secure. Prefer setting `SESSION_SECURE=true` explicitly on live HTTPS. Product-specific CSRF double-submit cookies (e.g. BitsMag `BM_CSRF`) stay out of the kernel.
- Docs: `.env.example`, `KERNEL.md`, agent knowledge `SESSION_SECURE` note.

## v2.6.0 - PHP 8.3 floor & Common/BMVC clarity (2026-11-02)

Requires **PHP 8.3+**. Hosts still on 8.1/8.2 must upgrade the runtime before installing this release.

### Changed
- **PHP floor raised to `>=8.3`** — Composer constraint and docs. Use a patched 8.3.x (e.g. 8.3.36+) after the Oct 2026 PHP security releases. PHP 8.1 and 8.2 are not supported on this line.
- **CI** — `.github/workflows/ci.yml` gates on PHP **8.3**; **8.4** still runs with `continue-on-error`. Dropped the separate PHP 8.1 runtime job.

### Docs
- **`docs/KERNEL_COMMON_BMVC.md`** — simple / non-SaaS: kernel (`src/Etc/`) vs `src/Common/Bmvc` vs modules; standalone vs library ownership on update; `AppModel` / `AppView` examples. Linked from KERNEL, Module Philosophy, README, First Steps, doc index; short `src/Common/Bmvc/README.md`.
- **Compose / SaaS guidance (post-2.5.0)** — README compose stack, `docs/BUILD_SAAS_APP.md`, saas-next pointers, `docs/INTEGRATION_PHP_CRUD_API.md` (composed starter, not a fork), `docs/KERNEL.md` kernel surface.
- **Agent pack** — `php_minimum` 8.3; `verified_against` updated to v2.6.0.

### Notes for pack / starter maintainers
- After this tag is on Packagist, release saas-pack / payments-pack / upMVC-SaaS with `php: >=8.3` and a kernel constraint that accepts `2.6.x` (e.g. `^2.5` still resolves 2.6.0 under Composer caret rules once PHP allows the install).

---

## v2.5.0 - Thin Core (2026-08-02)

Stock create-project / clone is light boilerplate: kernel + **Welcome** homepage. Full demo suite is optional (`upmvc-demos.zip` on the Release).

### Changed
- **Stock tree ships `Welcome` only.** Optional demos leave git; keep them locally or download from Releases and paste into `src/Modules/`.
- **`/` and `/index.php`** owned by `src/Etc/custom-routes.php` → `App\Modules\Welcome\Controller` (no DB, no auth).
- **`Test` no longer registers `/`** — demos live under `/test` and friends.
- **`.gitignore`** ignores `/src/Modules/*` except `Welcome/`. Maintainer demos-zip script is local-only (not public).

### Fixed (in the demos zip pack)
- **Auth signup** uses `MAIL_FROM_ADDRESS` from `.env` instead of a hardcoded BitsWorld address.
- **`/apiUsers` JSON** no longer includes password hashes.


### Changelog catch-up (notes not listed in the thin 2.5.0 blurb; code already in the 2.5.0 line)

The following items lived under `[Unreleased]` while already present on `main` / the 2.5.0 tree. Kept here for history.

### Docs
- **`README.md`** — “Compose your stack” under upMVC-SaaS: kernel + SaaS pack + PHP CRUD API Generator + SPA modules.
- **`docs/INTEGRATION_PHP_CRUD_API.md`** — refreshed for Thin Core: `public/` + `src/Etc/.env` + `src/Modules/`, API under `public/api/`; documents **upMVC-SaaS + saas-pack + API** as the strongest simple foundation (API as full plane, not a toy helper).
- **`docs/KERNEL.md`** — kernel surface (boot, config, router, packages); agent `kernel_surface` + rules so claims stay tied to `src/Etc/`, not demos.

### CI (historical — superseded by v2.6.0 PHP 8.3+ matrix)
- **`.github/workflows/ci.yml`** — PHPStan and PHPUnit on push/PR; originally covered 8.1–8.4 with Composer caching. Neither tool needs a database.
  - 8.4 used `continue-on-error` while `composer.json` still declared `>=8.1`.
  - SaaS pack CI resolves `bitshost/upmvc` from Packagist (install-as-stranger check).

### Added
- **`src/Tools/doctor.php`** — new CLI check that reports modules the kernel cannot see. Module discovery is a filesystem scan, so a module that breaks the naming rules is skipped in silence: no error, no log line, just a 404 indistinguishable from a mistyped URL. Run it when a route 404s and the reason isn't obvious.
  - Detects four distinct failures, each with the specific fix: filename not `Routes.php`; folder not `Routes/`; nesting without the literal `Modules/` segment; and files that *are* discovered but whose class won't autoload or has no `routes()` method — the exact mistakes the old getting-started guides taught.
  - Reports a **case-only mismatch honestly**: `glob()` is case-insensitive on Windows and macOS, so `routes/Routes.php` loads on those machines and silently vanishes on Linux. Rather than claim "never loaded" — which would be false on the developer's own machine — it says the module loads only because this filesystem ignores case. That distinction was found by testing the tool against a planted fixture, not by reasoning about it.
  - Checks every path registered via `addModulePath()`, so packages are covered too, and rejects unknown flags before doing any work. Exit codes `0` clean / `1` problems / `2` bad usage, so it can gate CI.
  - Deliberately **not** a runtime warning. Absence is not an error, and a framework that warns about modules that don't exist cries wolf. This reports something narrower: a `Routes/` directory that exists, holds PHP, and was walked past anyway.
  - Run against this repository it immediately found `src/Modules/Mail/Routes/MailRoutes.php` — a route file that had never loaded, in a shipped module. That route has since been deleted (see Removed), so a stock checkout now reports no problems.
### Removed
- **`src/Modules/Mail/Routes/MailRoutes.php`** — deleted. It registered `GET /send` → `MailController::sendMailByPHPMailer`, and had three independent problems: the file name meant discovery never loaded it, so the route silently did not exist; the target method takes four required arguments (`$to, $from, $subject, $message`) while the router always calls controllers with exactly two, so the route produced `ArgumentCountError` and a 500 the moment the filename was corrected; and a public endpoint taking `to` and `from` from the request would relay arbitrary mail through the configured SMTP credentials.
  - Nothing referenced it — no form, link, script, test or doc — so removal changes no behaviour. `MailController` itself is untouched and still in active use: `src/Modules/Auth/Controller.php:217` sends account-activation mail by calling the service method directly with real arguments, which is the module's actual job.
  - A contact-form endpoint remains possible later, but it needs a separate method carrying the router's `($route, $method)` signature, a fixed recipient from configuration, and `['csrf', 'rate_limit']` — not a route pointed at the service method.

  - **`.doctorignore`** (new, at the app root) lists findings that are known and accepted: one repo-relative path or glob per line, `#` for comments. Ignored findings are **still printed**, under their own heading, with the pattern that matched them — they simply do not affect the exit code. Hiding them from view would recreate the silent-skip problem the tool exists to expose, so the rule is quiet in CI, never invisible. `--strict` bypasses the file entirely.
  - The shipped `.doctorignore` is **empty**. Its one candidate entry — the Mail route file — was resolved by deleting the dead route instead of suppressing it, which is the order to prefer: a suppression is a last resort, not a first one.

### Tests
- **`tests/Integration/HttpStatusTest.php`** — new. Guards the HTTP status line the router sends: 404 for a missing route, 200 for a registered one, 405 with an `Allow` header for a route that exists but rejects the method.
  - It boots PHP's built-in web server (`tests/Integration/fixtures/http-status-server.php`) because `http_response_code()` is a **no-op under the CLI SAPI** — it returns `false` and sets nothing. A conventional unit test therefore cannot tell a router that sends `404` apart from one that sends nothing at all, which is precisely how `handle404()` shipped a `200` for every missing route: the error page rendered correctly, and the wrong status behind it was invisible to the whole suite.
  - The fixture wires up `Router` alone — no `Start`, no `.env`, no database — so it runs wherever the rest of the suite runs. It picks a free port from the OS, waits for the server to accept connections, and tears it down in `tearDownAfterClass`. If `proc_open` is unavailable or the server fails to start, the test skips rather than fails.
  - Verified by reverting the fix: removing `http_response_code(404)` from `handle404()` turns the test red with `Failed asserting that 200 is identical to 404`. The companion assertion that the error page still renders stays **green** through that revert — the two are independent, which is exactly why the original bug survived visual inspection in a browser.

### Docs — full audit of README and all 86 files under `docs/`

Every documentation file was checked against the code by mechanical scan
(referenced file paths resolved on disk, `upMVC\…` class names resolved against
real namespaces, router methods tested for existence) rather than by reading.

- **Obsolete `upMVC\` namespace — 130 replacements across 15 files.** The autoload root has been `App\` for some time; the docs still used the pre-rename `upMVC\` for `Config`, `Environment`, `ConfigManager`, `Security`, `Router`, `Start`, `CacheManager` and the middleware classes. Also replaced the author's hardcoded `d:\GitHub\upMVC\etc\…` local paths with repo-relative ones. A re-scan reports zero remaining.
- **`docs/routing/HELPER_FUNCTIONS_GUIDE.md` — rewritten.** It documented a "Procedural API" of global functions (`route()`, `url()`, `csrf_field()`, `old()`, …) said to be defined in `src/Etc/helpers_functions.php` and loaded from `Start.php`. **That file was never written and no such functions exist** — `composer.json` has no `files` autoload entry, so calling `route(...)` raises `Call to undefined function`. Roughly half the guide taught an API that could only fatal, and the README advertised it as "⭐ NEW!". Now documents `HelperFacade` only, with the history recorded at the top.
- **Fabricated router APIs removed from `docs/routing/`.** `$router->group()`, `$router->middleware()`, `$router->get()`, `->where()` and `'Controller@method'` strings do not exist on `Router` — verified by `method_exists()`. Nor is `addRoute()` chainable: it returns nothing, so the documented `addRoute(...)->name(...)` and `->middleware([...])` are fatal errors, while `addParamRoute(...)->name(...)` is genuinely valid because it returns `$this`. Corrected in `ROUTING_GUIDE.md`, `THE_COMPLETE_PICTURE.md`, `FAQ.md` and `MODULE_PHILOSOPHY.md`, and the distinction is now stated explicitly rather than left implicit.
- **`THE_COMPLETE_PICTURE.md` — the rate-limiting section invented a `RateLimitMiddleware` class** (in the old namespace) and applied it through the non-existent `group()`/`middleware()` API. upMVC already registers a `rate_limit` middleware in `src/Etc/Start.php`; the section now shows that, attached as the 4th argument.
- **`README.md` install instructions were unusable.** Option 1 said to copy `vendor/bitshost/upmvc/index.php` and `.htaccess` into the project root — **neither file exists in the package**; the entry point is `public/index.php`. `docs/install-as-library/README.md` already documented the correct paths, so the README contradicted the project's own sub-doc. It also recommended `composer require bitshost/upmvc:^1.0` as "(recommended)" while current is 2.4.0, placed `.env` at the project root instead of `src/Etc/`, and used `php -S localhost:8080` without `-t public`, which 404s on every URL.
- **Nine referenced files that do not exist** — `src/Etc/helpers.php`, `helpers_functions.php`, `Etc/Middleware/RateLimitMiddleware.php`, `Admin/Controllerd.php`, `Admin/Routes/Routesc.php` and `Routesd.php`, `tests/RouterTest.php`, `tests/RouterEnhancedTest.php` — repointed to their real equivalents or marked as removed. The Admin route variants are now flagged in `ROUTER_V2_STATUS.md` and `PARAMETERIZED_ROUTING.md`, which presented them as files you could open.
- **`docs/DOCUMENTATION-INDEX.md`** — four dead links. Two targets had moved to `zbug/` and are repointed; `PROGRESS.md` and `READY_TO_PUSH.md` exist nowhere and their entries are removed.
- **`docs/ROUTER_V2_STATUS.md`** — marked as a dated historical snapshot rather than a description of the current tree, since that is what it is.
- **Cache path** — `ROUTING_GUIDE.md` and `THE_COMPLETE_PICTURE.md` gave the admin route cache as `storage/cache/admin_routes.php`; `src/Tools/cache-cli.php` uses `src/Etc/storage/cache/admin_routes.php`.
- **Not changed:** the five JSON files in `docs/agent/` were audited and found accurate — `upmvc-scaffolds.json` even warns against the lowercase `routes/` folder. They are also the only docs that ship to an install, since `.gitattributes` marks `docs/*.md` `export-ignore`.

### Docs — module recipes
- **`docs/FIRST-STEPS-GUIDE.md` and `docs/HOW-TO-GUIDE.md`** — the module recipes in both guides produced a module the kernel never discovered. Built verbatim, the result was a 404 with no error and nothing in the logs. Four independent defects, each fatal on its own: the folder was `routes/` (the glob wants `Routes/`, and lowercase fails outright on Linux), the namespace was `Hello\Routes` instead of `App\Modules\Hello\Routes`, the method was `static addRoutes()` instead of the instance method `routes()`, and step 4 told the reader to add per-module PSR-4 entries to `composer.json`, which are unnecessary and mask the namespace error. Corrected, and verified against a `create-project` install: `/hello`, `/mymodule`, `/mymodule/view/{id}` all return 200, and a route carrying `['auth']` correctly redirects.
- **`docs/FIRST-STEPS-GUIDE.md` — "Start Development Server"** — `php -S localhost:8000` served the project root, which has no `index.php`, so every URL 404'd before the reader reached the module step. The fallback `php -S localhost:8000 -t . index.php` named a root `index.php` that does not exist. Now `-t public`, with a note that pointing a vhost at the project root would expose `src/Etc/.env`.
- **`docs/HOW-TO-GUIDE.md` — "Advanced Features"** — documented a fluent `$router->addRoute(...)->middleware([...])` and a `$router->group([...], fn)`. Neither method exists on `Router`; `addRoute()` returns nothing, so the documented call is a fatal error. Replaced with the real form — middleware as the fourth argument to `addRoute()`. The section also imported `upMVC\Database`, `upMVC\Container\Container` and `upMVC\Events\EventDispatcher`; the real namespaces are `App\Etc\…`.

### Fixed
- **PHP 8.4 compatibility** — implicitly nullable parameters are deprecated in 8.4. Corrected in `src/Etc/Cache/FileCache.php` (`?string $cachePath`), `src/Etc/Cache.php` (`?int $ttl`) and `src/Modules/Enhanced/Controller.php` (`?Container`, `?EventDispatcher`). `FileCache` matters most: it sits on the module-discovery cache path. Explicit nullable types have been valid since PHP 7.1, so nothing changes for 8.1–8.3.
- **`tests/Unit/Tools/AgentPackTest.php`** — the agent-pack staleness guard hardcoded `v2.3`, so it failed the moment the pack was updated for the v2.4.0 release. It now derives the expected version from the newest `## vX.Y` heading in `CHANGELOG.md`, so it tracks releases automatically and still fails loudly if the agent pack falls behind.

### Fixed — demo modules on a fresh install
- **`database/demo-modules.sql`** — new. Creates the tables the bundled demo modules need (`usernou` for Admin and Reactnb, `products` for Product), with demo rows.
  - Previously a `composer create-project` install could not run them: `/admin` failed with `SQLSTATE[42S02]: Base table or view not found: 1146 Table 'usernou' doesn't exist`. The definition existed — in `src/Modules/Admin/schema.sql` — but the `*.sql` ignore rule meant it had never been committed, so it reached nobody. The bug was invisible to anyone whose development database had accumulated those tables over time, and only surfaced when a genuinely fresh install was tested.
  - Consolidated into one file rather than shipping the per-module `.sql` files: `Admin/schema.sql` and `Reactnb/schema.sql` were byte-identical duplicates of each other, so shipping both would have been two definitions of one table, free to drift. The per-module files stay ignored.
  - Idempotent, unlike the originals — `Product/create_table.sql` used `INSERT INTO`, so re-importing it duplicated every row. Now `CREATE TABLE IF NOT EXISTS` and `INSERT IGNORE` throughout.
  - Documents what it does *not* cover: `DashboardExample` creates its tables at runtime, and the `Test*` modules reference seven tables (`testapis`, `testauths`, `testbasics`, `testcruds`, `testdashboards`, `testitemss`, `testparents`) for which no definition exists anywhere in the project.
  - `Userorm` additionally needs the optional RedBean ORM: `composer require gabordemooij/redbean`. This is declared under `suggest` in `composer.json`, but the runtime failure (`Class "RedBeanPHP\R" not found`) does not say so.

### Migrations — honest failure reporting
- **`src/Tools/migrate.php`** — when a migration fails, the runner now states what actually happened to the database instead of printing the raw PDO message and exiting.
  - MySQL and MariaDB commit DDL implicitly, so a file whose third statement fails leaves the first two applied with no way to undo them. The migration is not recorded, so the next run replays the whole file — harmless for `CREATE TABLE IF NOT EXISTS`, fatal for an `ALTER TABLE` that already succeeded.
  - No transaction is attempted, deliberately: `beginTransaction()` around DDL on MySQL looks like protection and provides none. The runner explains the situation and how to recover — inspect, then either finish by hand and record the migration, or undo the partial change.
- **`database/README.md`** — a section on writing re-runnable migrations (`CREATE TABLE IF NOT EXISTS`, `INSERT IGNORE`, `DROP TABLE IF EXISTS`), and why `ALTER TABLE ... ADD COLUMN` — which has no `IF NOT EXISTS` in MySQL — belongs alone in its own migration.
- **`--fresh`** — usage text now records that it drops only the tracking table, then replays every migration against a database that still holds all its data.

### Removed — generator skeleton modules
- **`TestApi`, `TestAuth`, `TestBasic`, `TestCrud`, `TestDashboard`, `TestParent`, `Testitems`** — 79 files, 37% of all module code. Output of the PHP module generators removed in v2.3.7, left in a state that generator never finished: each hardcoded a table (`testapis`, `testauths`, `testbasics`, `testcruds`, `testdashboards`, `testitemss`, `testparents`) whose definition exists nowhere in the project, so every one of their ~26 routes returned a 500 on any installation. Six also shipped the same copy-pasted dead code — an "enhanced caching" pair of empty stub methods returning `null`.
  - They demonstrated nothing that survives inspection, and modules are now scaffolded on demand from `docs/agent/upmvc-scaffolds.json` via `upmvc-next.php`, which is what replaced those generators.
  - **`Test` is kept** — it registers the `/` route and serves the homepage.
  - `phpstan.neon` — the ignore pattern listing those modules narrowed to `Enhanced`, the only remaining module it applies to.

### Packaging
- **`.gitattributes`** — excludes documentation, tests, CI config and the committed `composer.phar` from the distribution archive: **405 → 296 files, 7.1 MB → 3.0 MB**. Everything remains in the repository and is still available via `git clone`.
  - `src/Modules/` is deliberately kept — the demo modules are what make `composer create-project` produce a working app.
  - `docs/agent/` is deliberately kept — `src/Tools/upmvc-next.php` reads its JSON knowledge pack at runtime.
  - Archives are built at tag time, so this takes effect from the next release; the published v2.4.0 zip is unchanged.

### Docs
- **`README.md`** — the "you can delete any modules you don't need" note now records that the `Test` module registers the `/` route, so removing it leaves the site without a homepage. Noted in both places the claim appears.
- **`README.md`** — the standalone install is now four steps, not three. Following the documented three produced `SQLSTATE[HY000] [1049] Unknown database 'your_database'` on the homepage: the bundled modules open a database connection on boot, so `DB_NAME` must point at a database that exists. An **empty** one is sufficient — no schema import is required to get the site rendering. Verified end to end with `composer create-project` against a freshly created empty database.

## v2.4.0 - Migration Runner, Database Tooling & Autoload Fixes (2026-07-29)

First release since v2.1.0. Everything documented under v2.2.0–v2.3.7 was
developed but never tagged, so this release publishes those changes together
with the work below.

**Upgrade notes**

- `handle404()` now returns HTTP **404** instead of 200. Anything asserting a
  200 response for a missing route will see the corrected status.
- Three exception classes (`ValidationException`, `AuthenticationException`,
  `AuthorizationException`) and seventeen event classes were removed. All were
  unreachable by PSR-4 autoloading, so no correctly-loaded code could reference
  them — but code relying on `Event.php` being loaded for its side effects will
  need updating.
- `vendor/` is no longer tracked in git. Run `composer install` after pulling.

### Database & Migrations
- **`src/Tools/migrate.php`** — New CLI migration runner. Collects migrations from every path registered on `Application`, in run order **kernel → packages → app**, tracks applied files in a `migrations` table, and regenerates `database/schema.sql` after each run.
  - `--status` (applied / pending / missing), `--dump` (regenerate schema only), `--fresh` (dev reset), `--root=/path`
  - `--baseline` — records migrations as applied **without running them**, for databases built by importing `schema.sql`. Refuses on an empty database, which would otherwise mark a schema as created when it never was.
  - Rejects unknown options before touching the database. Previously an unrecognised flag fell through to a real migration run against whatever `.env` pointed at.
  - Hard-errors on duplicate migration filenames across kernel/packages/app — tracking is by bare filename, so a collision silently skipped the second file.
  - App-root detection skips candidates inside `vendor/`: a `path` repository install copies the package's own `vendor/`, so `vendor/bitshost/upmvc/vendor/autoload.php` was being mistaken for the application root.
- **`src/Etc/Application.php`** — Registers the kernel's and app's own migration directories; new `getMigrationPathsForRun()` returns them in **kernel → packages → app** order. Deliberately the reverse of `getModulePathsForRoutes()`, because the SaaS pack's `refresh_tokens` declares a foreign key to the kernel's `users`.
- **`database/schema.sql`** — New, **generated**. Full current structure for fresh installs; rewritten on every migrate so it cannot drift from the migrations.
- **`database/seed.sql`** — New. Demo users (`admin`/`Admin5678!`, `demo` and `ghost`/`Test1234!`), with `ghost` inactive for testing the activation flow. Scoped deletes only.
- **`database/README.md`** — New. Both install routes, flag reference, demo logins, and the never-edit-generated-files rule.
- **`.gitignore`** — `*.sql` was hiding every migration from the repository, so a clone shipped no schema at all. Narrowed with `!/database/migrations/*.sql`, `!/database/schema.sql`, `!/database/seed.sql`; ad-hoc dumps stay ignored. Also ignores `/storage/rate-limits/`.
- **Removed** duplicate SQL: `database/schema.sql` (old hand-written copy of `001_base_schema.sql`), `database/saas-schema.sql`, and `src/Etc/saas-schema.sql` — whose own header read *"This file has moved"* and had since diverged from it.
- **Moved** `database/migrations/002_saas_layer.sql` and `database/saas-seed.sql` to the SaaS pack. `plans`, `tenants` and `refresh_tokens` are pack concerns; the kernel owns `users` only.

### Authentication
- **`src/Etc/Middleware/JwtAuthMiddleware.php`** — `verifyJwt()` promoted from `private` to **`public static verifyToken()`**. Tokens do not only arrive in an `Authorization` header: an impersonation form post, a queued job or a CLI tool holds a raw token and must verify it outside the request pipeline. There was previously no way to do so — `JwtService` issues only, by design, and the verifier was unreachable. Implementation unchanged (HS256, constant-time comparison, expiry check); it now returns `null` for callers to handle rather than being locked behind the middleware's `abort()`.
- **`tests/Unit/Middleware/JwtAuthMiddlewareTest.php`** — 7 tests covering issue-then-verify round trip, tampered signatures, payloads re-signed with the wrong secret, expiry, absent `exp`, malformed input, and fail-closed behaviour when `JWT_SECRET` is unset.

### Routing
- **`src/Etc/Router.php`** — `handle404()` now sends a real `404` status. Every missing route previously answered **HTTP 200** with a meta-refresh, so API clients could not distinguish "not found" from success without parsing the body, and crawlers indexed the error page as content. Guarded with `headers_sent()`.

### Autoloading (PSR-4)
- **Removed** `src/Etc/Exceptions/Exceptions.php` — it re-declared four exceptions that already have their own working files, and orphaned three (`ValidationException`, `AuthenticationException`, `AuthorizationException`) that no code referenced and PSR-4 could never load. Loading it alongside the individual files would have fataled with *"Cannot declare class … already in use"*.
- **`src/Etc/Events/UserRegistered.php`** — New. The one event class with an external caller (`Modules/Enhanced`) now autoloads properly instead of relying on `Event.php` happening to load first.
- **`src/Etc/Events/Event.php`** — The remaining 17 event markers are parked as documentation, each listed beside the file where it would fire. Nothing in the kernel dispatches events yet — there is no shared `EventDispatcher` binding — so they were unreachable classes advertising a feature that does not run.
- **`src/Etc/InitModsImproved.php`** — Removed an unused `RouteNotFoundException` import.

### Repository
- **Stopped tracking `vendor/`** — 196 files (184 of them `gabordemooij/redbean`, a `suggest`-only dependency) predated the `vendor/` ignore rule and were still committed. Restored by `composer install`.

### AI Agent
- **`docs/agent/upmvc-knowledge.json`** — New `database` section (file map, run order, both install routes, filename uniqueness, kernel/pack table ownership) and `cache_and_tools.migrate_cli`.
- **`docs/agent/upmvc-rules.json`** — Never hand-edit `schema.sql`, never edit a released migration, never reuse a migration filename, and never split a multi-class file without checking callers first. Must add schema changes as new migrations; must `--baseline` after a `schema.sql` install.
- **`docs/agent/upmvc-workflows.json`** — New `change_schema` recipe plus intent-router entries.
- **`docs/agent/upmvc-saas-pack.json`**, **`upmvc-scaffolds.json`** — Corrected the SaaS domain module path to `src/Modules/Api/Modules/{Domain}/`. The documented `src/Modules/Api/{Domain}/` is never discovered by the kernel's globs, so following the docs produced routes that silently did not exist.

---

## v2.3.7 - AI Agent Pack & Tools Cleanup (2026-07-02)

### AI Agent (AiAgent)
- **`docs/agent/`** — Portable JSON knowledge pack for any coding assistant:
  - `upmvc-knowledge.json` — framework facts (bootstrap, config, modules, packages)
  - `upmvc-rules.json` — must/never constraints
  - `upmvc-workflows.json` — intent → recipes (create module, config audit, SaaS, auth, …)
  - `upmvc-saas-pack.json` — optional SaaS extension when pack is present
  - `upmvc-scaffolds.json` — **optional** module builder pack (not default context)
- **`src/Tools/upmvc-next.php`** — Scans project, asks what you want, writes `docs/agent/generated/last-prompt.md`
  - `--scaffold` / `--no-scaffold` for opt-in module templates
  - SaaS pack auto-detected; scaffold prompt only on interactive TTY
- **`AGENTS.md`** — Root entry for Cursor and cloud agents
- **`docs/AGENT_PACK.md`** — Full usage guide
- **`tests/Unit/Tools/`** — 15 tests (JSON validity, CLI smoke, scaffold flags)

### Tools
- **Removed** legacy PHP generators: `createmodule/`, `modulegenerator/`, `crudgenerator/`, `modulegenerator-enhanced/`, `ModuleGeneratorEnhanced/` (~12k lines)
- **`cache-cli.php`** — Fixed vendor autoload path, `App\Modules\Admin\Routes\Routes`, admin cache under `src/Etc/storage/cache/`
- **`src/Tools/README.md`** — Rewritten for agent CLI + cache-cli only

### Docs
- **`README.md`** — AI Agent section (core vs optional packs, quick commands)
- **`FIRST-STEPS-GUIDE.md`**, **`HOW-TO-GUIDE.md`**, **`CORE_AREAS_AND_CONFIGURATION.md`** — Agent-first module creation; generator references removed

---

## v2.3.6 - Test Suite Foundation (2026-07-01)

### Testing
- **`.gitignore`**: Removed `tests/` and `/tests/` exclusions so test files are tracked by git.
- **`phpunit.xml`**: Updated schema to PHPUnit 11, fixed bootstrap path to `tests/bootstrap.php`, corrected source directories from stale `etc`/`common`/`modules` to `src/Etc`, `src/Common`, `src/Modules`, added `APP_ENV=testing` and `APP_DEBUG=false` env vars.
- **`tests/bootstrap.php`**: Created minimal bootstrap — `Application::getInstance()` resolves to project root via its `dirname(__DIR__, 2)` fallback, so no `UPMVC_APP_ROOT` constant is required.
- **`tests/Unit/ApplicationTest.php`**: 9 unit tests covering singleton identity, `getAppRoot()` validity and `composer.json` presence, `path()` construction, `addProtectedRoutes()`, and `getModulePaths()`.
- **`tests/Unit/Config/EnvironmentTest.php`**: 10 unit tests covering `get()`/`set()`, defaults, `has()`, and all three `isDevelopment()`/`isProduction()`/`isTesting()` branches.
- **`tests/Unit/Security/SecurityTest.php`**: 17 unit tests covering CSRF token generation and validation, `sanitizeInput()` XSS escaping and recursive arrays, and `validateInput()` with required/type/length rules.
- **`tests/Unit/Routing/RouterTest.php`**: 16 unit tests covering `addRoute()` registration, `addParamRoute()` param and type extraction, named route `route()` URL generation, and exception paths for missing/unknown routes.
- **`tests/Unit/RateLimiterTest.php`**: Fixed `testCheckActionUsesDefaults` to unset `RATE_LIMIT_LOGIN_MAX` / `RATE_LIMIT_LOGIN_WINDOW` env vars before asserting class defaults, preventing cross-test pollution from `Environment::load()`.

---

## v2.3.5 - Documentation Cleanup (2026-06-30)

### Docs
- **12 internal dev-artifact files deleted** — `PROGRESS.md`, `READY_FOR_MAIN.md`, `READY_TO_PUSH.md`, `PRE_RELEASE_VERIFICATION.md`, `VERIFICATION_CHECKLIST.md`, and all five `BUG_FIX_*.md` files plus two `CLEANUP_*.md` files were internal branch checklists and historical fix notes, not user-facing documentation.
- **60+ stale path references corrected across 25 files** — all `etc/Config.php`, `etc/ConfigDatabase.php`, `etc/Router.php`, `etc/Start.php`, `etc/Middleware/`, `etc/Storage/`, etc. updated to `src/Etc/` equivalents. `etc/.env` references updated to `.env` at project root. `etc/storage/cache/` updated to `storage/cache/`. Affected files include `CONFIGURATION_FALLBACKS.md`, `FAQ.md`, `FIRST-STEPS-GUIDE.md`, `HOW-TO-GUIDE.md`, `ROUTING_HTACCESS.md`, `routing/ROUTING_GUIDE.md`, `routing/THE_COMPLETE_PICTURE.md`, `routing/ROUTER_V2_CHANGELOG.md`, `routing/ROUTER_V2_IMPLEMENTATION_COMPLETE.md`, and all `REACT_*.md` docs.
- **React docs: `/modules/` paths corrected** — 25+ references to `/modules/reactb`, `/modules/reactcrud`, etc. updated to `src/Modules/` equivalents across `REACT_BUILD_INTEGRATION.md`, `REACT_INTEGRATION_PATTERNS.md`, `REACT_PATTERNS_SUMMARY.md`, `REACT_QUICK_REFERENCE.md`, `REACT_DOCUMENTATION_COMPLETE.md`.
- **PSR-4 namespace note updated** — `routing/HELPERS_CLASS_USAGE.md` removed stale claim that `upMVC\` is mapped to `etc/`; replaced with accurate PSR-4 single-root description.
- **ENHANCEMENTS.md file tree corrected** — root directory in tree diagram updated from `etc/` to `src/Etc/`.

---

## v2.3.4 - README Path Corrections (2026-06-30)

### Docs
- **All obsolete `/etc/` paths updated** — README referenced `etc/Config.php`, `etc/ConfigDatabase.php`, `etc/InitModsImproved.php`, `etc/storage/cache/`, `etc/Helpers/`, and `/etc/.env` throughout. All corrected to their actual locations (`src/Etc/`, `storage/`, `src/Etc/Helpers/`, `.env` at project root).
- **Version header updated** — title and status badge updated from v2.0.0 to v2.3.
- **Install instructions modernised** — standalone and library install steps now reference `.env` at project root with `cp src/Etc/.env.example .env`; database fallback correctly points to `src/Etc/ConfigDatabase.php`.
- **Module creation steps modernised** — Steps section updated: removed stale `InitMods.php` manual namespace wiring (auto-discovery handles this), removed outdated per-module `composer.json` namespace entries (PSR-4 single root covers all modules), corrected all module paths to `src/Modules/`, corrected namespace convention to `App\Modules\YourModule`.

---

## v2.3.3 - Auth Hardening (2026-06-30)

### Security
- **Cryptographically secure activation tokens** — `tokenGenerator()` was using `rand()` (predictable, non-CSPRNG). Replaced with `bin2hex(random_bytes(32))` — 64-character hex token, unpredictable and collision-resistant.
- **Plaintext password fallback removed** — login accepted `hash_equals($storedPassword, $plainPassword)` as a second check after bcrypt. Any user whose stored password was ever plaintext could log in without bcrypt. The fallback is gone; `password_verify()` is the only accepted path.
- **Open redirect closed** — `$_SESSION['intended_url']` was redirected to without validation. Added `safeIntendedUrl()`: relative paths are allowed as-is; URLs with a host component are only accepted if the host matches `BASE_URL`. All other values fall back to `BASE_URL`.
- **CSRF protection on login and signup** — both POST handlers now call `Security::validateCsrf()` before processing credentials. Login and signup forms now include a hidden `csrf_token` field via `Security::csrfToken()`.
- **Rate limiting on login and signup** — login is capped at 5 attempts per IP per 5 minutes; signup at 3 per IP per hour. Both use the existing `Security::rateLimit()` file-based store.
- **XSS in post-login redirect fixed** — `validateToken()` echoed the redirect URL directly into a `location.href` JS assignment without escaping. Now passes through `htmlspecialchars(..., ENT_QUOTES)`.

---

## v2.3.2 - Debug Flag & Linux Casing Fixes (2026-06-25)

### Fixed
- **`APP_DEBUG` now controls exception page detail** — `Start::bootstrapApplication()` was passing `Environment::isDevelopment()` (checks `APP_ENV === 'development'`) to `ErrorHandler`, so `APP_DEBUG=false` with `APP_ENV=development` still showed full stack traces. Changed to `filter_var(Environment::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN)` — one flag, one behavior.
- **Linux casing bug in error view paths** — `ErrorHandler` built error view paths as `$baseDir . '/common/errors/...'` where `$baseDir` pointed to `src/`. On case-sensitive Linux filesystems `common` ≠ `Common`, so custom 404/500/403 pages silently fell back to the generic HTML fallback. Paths now use `Application::getInstance()->path('src/Common/errors')`.
- **`ErrorHandler` log path fallback now consistent** — removed the `THIS_DIR`-based fallback in the constructor (which was never defined at call time anyway) in favour of `Application::getInstance()->path('src/logs/...')`. Absolute paths passed from `Start::resolveLogPath()` are still used as-is.

### Deprecated
- **`App\Etc\ErrorHandler` (static)** — marked `@deprecated` in docblock. The instance-based `App\Etc\Exceptions\ErrorHandler` registered by `Start.php` is the active handler since v2.3.1. The static class is no longer called during bootstrap and will be removed in a future release.

---

## v2.3.1 - Bootstrap Cleanup & Path Normalization (2026-06-25)

### Changed
- **All internal path resolution unified through `Application::getInstance()->path()`** — `ConfigManager`, `LoggingMiddleware`, `Security::rateLimitDir()`, and `FileCache` all previously derived their storage/log/cache paths independently using a mix of `THIS_DIR`, `dirname(__DIR__, N)`, or relative strings. All now call `Application::getInstance()->path()` so the single registered app root is the source of truth.
- **`LoggingMiddleware` default path is now absolute** — constructor previously defaulted to the relative string `'logs/requests.log'`, meaning the file would land wherever the process cwd happened to be. Default is now `Application::getInstance()->path('src/logs/requests.log')`.
- **`FileCache` cache path now matches `ConfigManager` advertised path** — `FileCache` was writing to a path derived from `dirname(__DIR__, 2)` which on some installs landed in `src/storage/cache` instead of `storage/cache`. Now explicitly uses `Application::getInstance()->path('storage/cache')`, matching the value advertised in `ConfigManager::loadAdditionalConfigs()`.
- **`ConfigManager` config file discovery fixed** — `loadConfigFiles()` previously used `defined('THIS_DIR') ? THIS_DIR : dirname(__DIR__, 3)`. `THIS_DIR` is defined in `Config::initConfig()` which runs after `ConfigManager::load()`, so the fallback always ran. Now uses `Application::getInstance()->path('src/Etc')` directly — correct regardless of call order.

### Fixed
- **`src/Etc/Cache/` source files now tracked by git** — `.gitignore` entry `cache/` was matching the `src/Etc/Cache/` namespace directory case-insensitively on Windows, silently excluding `CacheInterface.php`, `CacheManager.php`, and `FileCache.php` from version control. Added negation patterns `!src/Etc/Cache/` and `!src/Etc/Cache/**` to allow the source files through.
- **Dual error handler eliminated** — `Config.php` was registering a second static `App\Etc\ErrorHandler` after `Start.php` already registered the instance-based `App\Etc\Exceptions\ErrorHandler`. Both called `register_shutdown_function`, leaving two shutdown callbacks active per request. Consolidated to one: `Start.php` is the single registration point.
- **`LOG_PATH` now respected by the active handler** — log path resolution (`.env` `LOG_PATH`, absolute/relative detection) moved from `Config.php` to a new private `Start::resolveLogPath()`. The instance handler receives the correct path at bootstrap time.
- **`ErrorHandler` supports absolute paths** — constructor previously always prepended `$baseDir` to the log file argument, corrupting absolute paths on Windows and Unix. Now detects absolute paths and uses them as-is.
- **Session configuration guard is complete** — `session_name()` and `session_set_cookie_params()` were called before the `session_status()` check, potentially generating warnings on an already-active session. The entire session configuration block (name, cookie params, `session_start`) is now wrapped in a single `PHP_SESSION_NONE` guard.
- **Pointless `try/catch` removed** from `Start::upMVC()` — the block caught `\Exception` and immediately re-threw it with no handling, adding noise.
- **`public/index.php` requirement docs corrected** — stated PHP 8.0 (should be 8.1) and `.env` in `/etc` (should be `src/Etc`).

### Docs
- **`Config.php` STEP 4 note added** — documents that `$defaultProtectedRoutes` in `Start.php` exists for standalone demo modules and will be removed in a future release; apps and packages should register routes via `Application::addProtectedRoutes()`.
- **`Config.php` STEP 6/7 line references corrected** — comments pointed to `~line 95` / `~line 110`; updated to `~line 118` / `~line 126` after session block expansion.

---

## v2.3.0 - Package Architecture & Config Wiring (2026-06-25)

### Added
- **`Application.php` — runtime registry singleton** (`src/Etc/Application.php`). Resolves app root from `UPMVC_APP_ROOT` constant (library mode) or `dirname(__DIR__, 2)` (standalone). Exposes `addModulePath()`, `addMigrationPath()`, `addProtectedRoutes()`, `registerProviders()`, and `bootProviders()`. This is the core of the new package system.
- **Provider system** — `Start.php` now calls `$app->registerProviders()` before middleware setup and `$app->bootProviders($router)` after. Providers are loaded from `src/Etc/packages.php` (an array of class names). Each provider implements `register(Application $app)` for setup and `boot(Application $app, Router $router)` for runtime wiring (middleware, named factories).
- **`UPMVC_APP_ROOT` constant** defined in `public/index.php` before autoload — the single anchor point for path resolution in both standalone and library (Composer dependency) mode. Mirrors WordPress `ABSPATH`.
- **Middleware factory support in Router** — `Router::registerMiddlewareFactory(string $name, callable $factory)` enables parameterized middleware like `['feature:billing']` where the segment after `:` is passed to the factory. Used by `SaasServiceProvider` for plan-gating.
- **Module path ordering** — `Application::getModulePathsForRoutes()` moves the app's own `src/Modules/` to the end of the scan list so app routes override package routes when names collide.

### Changed
- **`composer.json` type stays `project`** — switched to `library` briefly but reverted; upMVC works as both a standalone project and a Composer dependency. The `UPMVC_APP_ROOT` constant is the mechanism that makes library mode work without changing the package type.
- **RedBean made optional** — removed `gabordemooij/redbean` from `require`; moved to `suggest`. Projects that need the ORM add it explicitly. Kernel no longer installs it transitively.
- **`Routes.php` scans all registered module paths** — previously only scanned `src/Modules/`. Now iterates `Application::getInstance()->getModulePathsForRoutes()`, so package-registered paths are auto-discovered.
- **`Start::getProtectedRoutes()`** merges `PROTECTED_ROUTES` from `.env` with routes registered by providers via `Application::addProtectedRoutes()`.
- **`Config.php` and `Environment.php` path resolution** updated to use `Application::getInstance()` for locating `.env`, defining `THIS_DIR`, `BASE_URL`, and `SITEPATH`.

### Fixed
- **All `SESSION_*` `.env` keys now actually control the session** — `Config.php::initConfig()` previously built `session_set_cookie_params()` from the hardcoded local `$config` array, silently ignoring `SESSION_COOKIE`, `SESSION_DOMAIN`, `SESSION_SAME_SITE`, and `SESSION_HTTP_ONLY`. Now reads from `ConfigManager::get('session.cookie.*')` with fallbacks.
- **`MailController` reads mail settings reliably** — was reading `$_ENV['MAIL_HOST']` etc. `putenv()` does not populate `$_ENV`, so those keys came back empty. Changed to `Environment::get('MAIL_HOST')`.
- **`ROUTE_USE_CACHE` was a dead knob** — `InitModsImproved` ignored the `.env` flag and always derived caching from `Environment::isProduction()`. Now checks `ROUTE_USE_CACHE` first; falls back to production auto-detect only when the key is absent.
- **`DB_CHARSET` now consistent across all paths** — `ConfigManager::loadDatabaseConfig()` hardcoded `utf8mb4`; now reads `Environment::get('DB_CHARSET', 'utf8mb4')`. `Database.php` already read the env key directly and remains unchanged.
- **`CacheManager` default driver reads `CACHE_DRIVER`** — `$defaultStore` was hardcoded `'file'`; `store()` now calls `ConfigManager::get('cache.default', 'file')` so `CACHE_DRIVER=array` in `.env` actually switches the driver.
- **`safe_glob` in `InitModsImproved`** — glob calls wrapped to return empty array on failure instead of `false`.

### Config
`.env` and `.env.example` fully audited and expanded. New keys documented with explanatory comments:
```
DB_CHARSET          SESSION_COOKIE      SESSION_DOMAIN      SESSION_SAME_SITE
SESSION_HTTP_ONLY   CORS_*              JWT_SECRET          JWT_ACCESS_TTL
JWT_REFRESH_TTL     RATE_LIMIT_*_MAX    RATE_LIMIT_*_WINDOW LOG_CHANNEL
LOG_LEVEL           LOG_PATH            ROUTE_DEBUG_OUTPUT  ROUTE_USE_CACHE
ROUTE_SUBMODULE_DISCOVERY               PROTECTED_ROUTES
```
`Environment::createDefaultEnvFile()` template updated to match — auto-created `.env` on first boot now includes all keys with production-safe defaults.

---

## v2.2.0 - Router Method Enforcement & CORS (2026-06-18)

### Added
- **Per-route HTTP method declaration** — `addRoute()` and `addParamRoute()` accept an optional `$methods` array. Methods are normalized to uppercase. Routes without a method declaration remain permissive (existing behaviour preserved).
- **405 Method Not Allowed** — when a route matches by path but the request method is not in its allowed list, the router returns HTTP 405 with an `Allow: GET, POST, ...` header and a JSON body `{"error": "Method Not Allowed", "allowed": [...]}`.
- **Route-level `cors` middleware** — routes can declare `['cors']` to opt into CORS headers per-route. Complements the existing global CORS middleware.
- **`Start::getCorsConfig()`** — private helper that normalises CORS config keys from `ConfigManager::get('app.cors')` and provides safe defaults. Used by both global CORS middleware and the `cors` named middleware to ensure a single source of truth.

### Changed
- **Unknown middleware throws** instead of silently passing — `Router::runMiddleware()` now throws `\RuntimeException` when a named middleware is not registered, making misconfiguration visible immediately.

---

## v2.1.1 - Cleanup & Composer Migration (2026-06-08)

### Added
- **PHPMailer via Composer** — removed the 8 000-line bundled PHPMailer source tree from `src/Modules/Mail/PHPMailer/`. Added `phpmailer/phpmailer` to `composer.json`. `MailController` and `MailRoutes` updated to use the installed package namespace.
- **`bv-nav.php` and `bv-styles.css`** — lightweight navigation and base stylesheet assets added to `src/Common/Assets/` for the built-in demo modules.

### Changed
- **`BaseView` modernised** — renders a full page shell (head, body, nav, footer) with inline styles. Removes the old per-module layout duplication in demo modules.
- **Auth hardened** — `Auth\Model` no longer accepts plain-text password queries; uses `password_hash` on create and `password_verify` on login. Removed timing-attack risk from the previous plain comparison.
- **`public/.htaccess` simplified** — removed 30 legacy/test-specific rewrite rules, leaving only the generic front-controller rule. All routing handled by `Router.php`.

### Removed
- **`src/Etc/InitMods.php`** (legacy module initialiser, superseded by `InitModsImproved`).
- **Admin module duplicates** — `Controllera`, `Controllerc`, `Controllerd` and their matching route files (`Routesa`, `Routesc`, `Routesd`) removed. Consolidated on the parameterised routing approach.
- **PHPUnit bumped to `^11.0`** in dev dependencies.

### Fixed
- PHPStan configuration updated — excludes adjusted for module view/template directories, generated test modules, and `src/Tools/`; `ignoreErrors` cleaned of stale InitMods rules.
- Several module minor fixes: `Newmod` `$orderBy` type corrected to `int`; `Reactnb` unused code removed; `User\Controller` `$output` initialised before use; `TestDashboard\Model::getRecentItems` signature corrected; `Testitems\Controller` redundant parent constructor call removed.

---

## v2.1.0 - JWT Foundation (2026-06-07)

### 🔐 JWT Support — Opt-In, No Breaking Changes

Completed the JWT infrastructure in core. Prior to this release, `JwtAuthMiddleware` existed for verifying tokens but there was no way to issue them — the framework had the verification side without the issuance side.

**New:**
- `src/Etc/JwtService.php` — HS256 token factory (`issueAccessToken`, `issueRefreshToken`, `getAccessTtl`, `getRefreshTtl`). Verification intentionally excluded — that remains `JwtAuthMiddleware`'s responsibility.
- `src/Etc/Start.php` — `JwtAuthMiddleware` now registered as named `'jwt'` middleware. Developers can protect any route with `['jwt']` without manual wiring.
- `docs/JWT_AUTHENTICATION.md` — complete guide covering `.env` config, issuing tokens, protecting routes, reading `$GLOBALS['current_user']`, refresh token schema, and session-vs-JWT decision table.

**Design:**
- Session-based auth is unchanged and remains the default for web apps.
- JWT is a second option for API routes, mobile backends, and SPAs — entirely opt-in.
- `JwtService` is a factory only. It does not duplicate `JwtAuthMiddleware`. The split mirrors the design validated in the crs-upmvc derived project.

**.env keys:**
```
JWT_SECRET=your-secret
JWT_ACCESS_TTL=3600
JWT_REFRESH_TTL=2592000
```

### ✅ Compatibility
No breaking changes. Existing routes, sessions, and middleware are untouched.

---

## v2.0.0 - Islands Release (2025-12-28)

### 🌍 Islands Architecture & NoFramework Identity

- Formalized the **Islands Architecture** direction for upMVC, with clear documentation of how PHP modules, React/Vue "islands", and micro‑frontends coexist.
- Clarified the **NoFramework** philosophy across docs (pure PHP + simple OOP, no heavy container/ORM requirements).
- Updated high‑level docs to speak to the target audience: developers who want structure without framework bloat.

**Key docs:**
- ISLANDS_ARCHITECTURE_INDEX.md – Islands overview and mental model
- ISLANDS_ARCHITECTURE.md – Deep dive into architecture
- ISLANDS_DOCUMENTATION_SUMMARY.md – Concise summary and navigation
- PHILOSOPHY_PURE_PHP.md – NoFramework positioning and principles

### 🔐 Auth, Middleware & Core Stability (v2.0 line)

- Fixed multiple critical authentication issues:
  - Intended URL handling in AuthMiddleware (no overwrite, reliable redirect).
  - Assignment vs comparison bug in auth checks.
  - Missing `exit` calls after redirects.
  - Trailing slash issues in redirect helpers.
- Removed all leftover debug code from production paths (router, auth module, middleware).
- Verified core request flow, URL handling and error behaviour via dedicated verification docs.

**Key docs:**
- READY_FOR_MAIN.md – v2.0 production‑readiness report
- PRE_RELEASE_VERIFICATION.md – Pre‑release verification checklist
- VERIFICATION_CHECKLIST.md – Code verification checklist (v2.0 layout)
- BUG_FIX_*.md, CLEANUP_DEBUG_CODE.md, URL_HANDLING_EXPLAINED.md – Detailed fix reports

### 🚦 Router v2.0 & Parameterized Routing (Version 2.0.0)

- Shipped **Router v2.0** with four major enhancements while keeping existing routes working:
  - **Type casting** – `{id:int}`, `{price:float}`, `{active:bool}` auto‑cast to correct types.
  - **Validation patterns** – Regex constraints at router level for safer parameter handling.
  - **Named routes** – `->name()` and helper support for refactor‑safe URL generation.
  - **Route grouping** – Prefix‑based optimization for large route sets.
- Added a full educational package: changelog, examples, implementation report, evaluation and recommendations.

**Key docs:**
- routing/ROUTER_V2_CHANGELOG.md – Router v2.0 changelog & migration guide
- routing/ROUTER_V2_EXAMPLES.md – Practical usage and migration examples
- routing/ROUTER_V2_IMPLEMENTATION_COMPLETE.md – Implementation report & merge instructions
- routing/PARAMETERIZED_ROUTING.md – In‑depth parameterized routing guide
- ROUTER_V2_STATUS.md – Overall status and recommended tagging (`v2.0.0`)

### 🧰 Helper System & Developer Experience (v1.4.7 → folded into v2 line)

- Introduced a modern **PSR‑4 modular helper system** and integrated it into the v2 codebase:
  - Replaced the monolithic `helpers.php` with dedicated helper classes (RouteHelper, UrlHelper, FormHelper, DataHelper, ResponseHelper, DebugHelper).
  - Added `HelperFacade` as a clean entry point, wired from Start/Router.
  - All helpers are now PSR‑4 autoloaded and easier to test and extend.
- Improved documentation around configuration, environment handling, and core areas.

**Key docs:**
- CORE_AREAS_AND_CONFIGURATION.md – Core areas and config map
- CONFIGURATION_FALLBACKS.md, CONFIG_SIMPLE_EXPLANATION.md – Env/config behaviour
- COMPONENT_LIBRARY.md – Modern component patterns and UI pieces

### 📊 CRUD, Dashboard & Admin Enhancements

- Implemented a modern CRUD + Dashboard flow with pagination, flash messages and demo‑data fallbacks.
- Added a robust dashboard module with stats widgets and recent‑items listings.

**Key docs:**
- docs/CHANGELOG-CRUD-PAGINATION.md – Full CRUD & dashboard report

### ✅ Quality, Verification & Tooling

- Established a **pre‑release verification pipeline** for the v2 line.
- Added maintenance tooling and docs for cache cleanup and module discovery.

---

## v1.4.7 - PSR-4 Helper Architecture (2025-11-09)

### 🏗️ Architecture: PSR-4 Modular Helper System

Refactored the monolithic helper system into a modern PSR-4 compliant modular architecture.

- Replaced single `etc/helpers.php` with organized `etc/Helpers/` namespace
- Implemented Facade pattern for clean helper access
- Each helper responsibility now in its own class
- PSR-4 autoloading replaces manual `require_once`

**New structure:** `etc/Helpers/` — HelperFacade, RouteHelper, UrlHelper, FormHelper, DataHelper, ResponseHelper, DebugHelper

### ✅ Compatibility
100% backward compatible. Same API via HelperFacade.

---

## v1.4.6 - Utilities & Robustness (2025-11-08)

- Module route discovery now tolerant to both `Routes($router)` and `routes($router)` method names.
- Added `tools/cache-cli.php` with `list`, `stats`, `clear:modules`, `clear:admin`, `clear:all` commands.

---

## v1.4.5 - Library Installation Fix (2025-10-23)

- **Router.php**: Fixed 404 page path for `composer require` (library install) compatibility.

---

## v1.4.4 - Lightweight Parameterized Routing (2025-11-08)

- Added `Router::addParamRoute()` with placeholder syntax (`{id}`, `{id:int}`), type casting, regex constraints, and named routes via `->name()`.
- Backward compatible — exact routes checked first, param routes as fallback.

**Key doc:** `docs/routing/PARAMETERIZED_ROUTING.md`

---

## v1.4.1 - Stable Dependencies (2025-10-23)

- Switched `minimum-stability` to `stable`, pinned `gabordemooij/redbean` to `^5.7`.

---

## v1.4.0 - Thrive (2025-10-23)

Major maturity release: React HMR, Islands Architecture, Security module, enhanced Router/Cache/Config, PSR-4 helpers foundation, 40+ new docs, 91 files changed.

---

## v1.0.3
Core framework features and initial module system.

## v1.0.2
Early framework development.

## v1.0.1
Initial release.
