# Security Policy

## Reporting a Vulnerability

Please **do not** open a public GitHub issue for security vulnerabilities.

Instead, report security issues privately using **GitHub Security Advisories** (`Security` → `Advisories` → `Report a vulnerability` on this repository).

Please include:
- A clear description of the vulnerability and potential impact
- Steps to reproduce or a minimal proof of concept
- Affected file(s) and PHP version

## Security Architecture Notes

- Only `public/` should be exposed as the web server document root; `.env`, `src/`, `bin/`, and `storage/` must remain outside the web root.
- Always run over HTTPS in production and never commit `.env` or `storage/app.sqlite`.
- Never share `BKASH_APP_KEY`, `BKASH_APP_SECRET`, `BKASH_PASSWORD`, `SIGN_SECRET`, or `TURNSTILE_SECRET_KEY` in issues, logs, or screenshots.
