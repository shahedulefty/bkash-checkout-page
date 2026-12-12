# Contributing

Contributions, bug reports, and documentation improvements are welcome.

## Guidelines

1. Keep the project dependency-free (plain PHP 8.1+, no frameworks, no Composer packages).
2. Keep `public/` minimal and strictly separated from `src/`, `bin/`, and `storage/`.
3. Follow the existing security practices:
   - Prepared PDO statements only
   - `esc()` for all HTML output
   - Constant-time `hash_equals()` for tokens/signatures
   - Never log credentials or tokens
4. Run `php -l` on all modified PHP files before opening a pull request.
5. Never include real merchant credentials, domains, or personal data in commits, issues, or PRs.
