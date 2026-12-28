# Changelog

## 3.1.1

- A URL that fails only because its SSL certificate is close to expiry, or because it is slow, now shows the reason in table, JSON, and CSV reports, as JUnit already did.
- The default `--ssl-warn-days` is now 14, down from 30.
- Help and error text name the file that was run, so the PHAR no longer says `php bin/site-checker`.

## 3.1.0

- Fixed results that could vanish or attach to the wrong URL on internal cURL errors.
- A `.env` file in the working folder now only sets AI variables.
- AI analysis runs only with `--ai`; its key, base URL, and model never come from JSON config.
- Query strings and credentials are masked in all reports; `--show-query` shows the query with secret-looking values still masked.
- Terminal control characters are stripped from all output.
- Retries cover connection failures, timeouts, and 5xx only; the HEAD fallback uses no retry quota.
- A truncated response body fails the check but no longer stops redirects.
- Proxy handling is shared, per scheme, with full `no_proxy` rules in both clients.
- Invalid options and environment values end with exit code 2 and a clear message.
- Added `--block-private-networks`, `--sitemap` input with index support, a PHAR build with SHA-256 checksum in CI, and a Docker CI job.
- Documentation rewritten where it disagreed with the code.
- The PHAR reads relative paths from the working folder, so `php site-checker.phar urls.txt` works as documented.

## 3.0.0

- Rebuilt the single script as a Composer project with PSR-4 classes under `Oyensce\SiteChecker`.
- Kept parallel checks, `--concurrency`, redirects, `--timeout`, `--json`, http and https only, and exit codes 0, 1, and 2.
- Added stdin input, duplicate removal, retries, HEAD with GET fallback, expected status codes, slow marking, CSV and JUnit reports, report files, SSL days left, JSON config files, and environment variables.
- Added optional AI analysis with `--ai` and `--ai-dry-run`. It is off by default.
- Added unit and integration tests, PHPStan at level max, code format checks, and CI on PHP 8.3 to 8.6.
