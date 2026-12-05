# Security Policy

## Supported Versions

| Version | Supported |
| ------- | --------- |
| 2.8.x   | Yes       |
| 2.7.x   | Security fixes (upgrade to 2.8.x recommended) |
| < 2.7   | No        |

## Reporting a Vulnerability

Please **do not** open a public GitHub issue for security vulnerabilities.

Instead, report security issues privately via:
- **GitHub Security Advisories:** https://github.com/upMVC/upMVC/security/advisories/new
- **Email:** contact@delvirai.net

Please include:
- Affected package and version (`bitshost/upmvc`, `upmvc-saas-pack`, `upmvc-payments-pack`, `upmvc-jobs-pack`, `upmvc-files-pack`, `upmvc-psr-bridge`)
- Steps to reproduce or minimal proof of concept
- Potential impact

We aim to acknowledge reports within **48 hours** and provide a fix or mitigation plan as quickly as possible.

## Security Defaults & Hardening

- Keep `public/` as the only web-accessible document root (never expose `src/Etc/.env`, `storage/`, or `vault/`).
- Set `APP_DEBUG=false`, `ROUTE_DEBUG_OUTPUT=false`, and `TRUST_CF_HEADER=false` in production.
- Configure `TRUSTED_PROXIES` explicitly when running behind a reverse proxy or CDN.
- Generate strong 32-byte random secrets for `APP_KEY` and `JWT_SECRET`.
- Run `composer audit --no-dev` in CI.
