# Changelog

## 3.0.0

- Rebuilt the single script as a Composer project with PSR-4 classes under `Oyensce\SiteChecker`.
- Kept parallel checks, `--concurrency`, redirects, `--timeout`, `--json`, http and https only, and exit codes 0, 1, and 2.
- Added stdin input, duplicate removal, retries, HEAD with GET fallback, expected status codes, slow marking, CSV and JUnit reports, report files, SSL days left, JSON config files, and environment variables.
- Added optional AI analysis with `--ai` and `--ai-dry-run`. It is off by default.
- Added unit and integration tests, PHPStan at level max, code format checks, and CI on PHP 8.3 to 8.6.
