# php-site-checker

A PHP command line tool that checks HTTP status and response time for a list of URLs.

[![CI](https://github.com/Oyensce/php-site-checker/actions/workflows/ci.yml/badge.svg)](https://github.com/Oyensce/php-site-checker/actions/workflows/ci.yml)

Example output from a local test server:

```text
http://127.0.0.1:18080/ok	200	1 ms	http://127.0.0.1:18080/ok	ssl:-	ok
http://127.0.0.1:18080/redirect	200	2 ms	http://127.0.0.1:18080/ok	ssl:-	ok
Total: 2, success: 2, failed: 0, slow: 0, duration: 2 ms
```

It checks status only. It does not render JavaScript, read page content, or prove a 200 page is the right page. It keeps no history and sends no alerts by itself; run it from cron or CI for that.

## Requirements

PHP 8.3 or newer with the cURL and JSON extensions. CI tests PHP 8.3, 8.4, 8.5, and 8.6. The tool itself has no third-party runtime dependencies.

## Installation

```bash
git clone https://github.com/Oyensce/php-site-checker.git
cd php-site-checker
composer install --no-dev
```

With Docker:

```bash
docker build -t php-site-checker .
echo https://example.com | docker run --rm -i php-site-checker
```

As a single PHAR file. Download `site-checker.phar` and
`site-checker.phar.sha256` from the
[latest release](https://github.com/Oyensce/php-site-checker/releases),
then verify and run it:

```bash
sha256sum -c site-checker.phar.sha256
php site-checker.phar urls.txt
```

Or build it from a clone:

```bash
php -d phar.readonly=0 tools/build-phar.php site-checker.phar
php site-checker.phar examples/urls.txt
```

## Quick start

Put one URL per line in a file. Blank lines and lines starting with `#` are ignored. Exact duplicate URLs are checked once.

```bash
php bin/site-checker examples/urls.txt
echo https://example.com | php bin/site-checker
php bin/site-checker examples/urls.txt --json
php bin/site-checker --sitemap=https://example.com/sitemap.xml
```

## AI analysis

AI analysis is off by default and runs only with `--ai`, for failed, slow, or SSL-expiring URLs. Set three variables in your environment, or in a `.env` file in the working folder. See [.env.example](.env.example).

```bash
export SITE_CHECKER_AI_BASE_URL=https://provider.example/v1
export SITE_CHECKER_AI_API_KEY=your-key
export SITE_CHECKER_AI_MODEL=your-model
php bin/site-checker examples/urls.txt --ai
```

Use `--ai-dry-run` to print the payload rows and send nothing. Details are in [docs/ai-analysis.md](docs/ai-analysis.md).

Example output from a local fake AI server, not a real provider:

```text
http://127.0.0.1:18080/missing	404	1 ms	http://127.0.0.1:18080/missing	ssl:-	failed
Total: 1, success: 0, failed: 1, slow: 0, duration: 2 ms
AI suggestion (can be wrong):
Likely cause: the page is missing. Check the URL path.
```

## Options

| Option | Default | Meaning |
| --- | --- | --- |
| `--concurrency=N` | 5 | URLs checked at the same time, from 1 to 50. |
| `--timeout=SECONDS` | 10 | Timeout per request, from 1 to 300. |
| `--connect-timeout=SECONDS` | 5 | Connection timeout, from 1 to 60. |
| `--max-redirects=N` | 5 | Redirects to follow, from 0 to 20. |
| `--retries=N` | 0 | Retries for connection failures, timeouts, and 5xx answers, from 0 to 10. The delay grows between retries. |
| `--method=GET\|HEAD` | GET | Request method. A HEAD answer of 405 is retried with GET, free of retry quota. |
| `--expect-status=200,301` | below 400 | Status codes that count as success. Slow, SSL, and error failures still fail. |
| `--max-time=MS` | none | Responses slower than this count as slow and failed. |
| `--format=FORMAT` | table | `table`, `json`, `csv`, or `junit`. |
| `--json` | off | Same as `--format=json`. |
| `--output=FILE` | stdout | Write the report to a file. |
| `--ssl-warn-days=N` | 14 | Fail when the SSL certificate has N days or fewer left. Unknown expiry does not fail. |
| `--sitemap=FILE\|URL` | none | Read page URLs from a sitemap.xml file or URL. |
| `--sitemap-max-urls=N` | 5000 | Most URLs to take from a sitemap, up to 50000. |
| `--show-query` | off | Show query strings in reports. Secret-looking values stay masked. |
| `--block-private-networks` | off | Refuse hosts that resolve to private or reserved addresses. |
| `--config=FILE` | none | JSON config file. Priority: CLI, then environment, then config file, then defaults. |
| `--ai` | off | Ask an AI provider about problem URLs. |
| `--ai-dry-run` | off | Print the AI payload and send nothing. Works without `--ai`. |
| `--ai-language=en\|id` | en | AI answer language. |
| `--ai-timeout=SECONDS` | 30 | AI request timeout, from 1 to 300. |
| `--quiet` | off | Hide the summary line in table format. |
| `--no-color` | off | Disable colors. Colors only appear on a terminal anyway. |
| `--help` | | Show help. |
| `--version` | | Show the version. |

Query strings and URL credentials are masked in every report unless `--show-query` is given. Colors are off when output is piped or written with `--output`, and with `--no-color` or `NO_COLOR`.

## Output formats and exit codes

Table output shows the URL, status, response time, final URL after redirects, SSL days left, and the result. JSON and CSV rows have the fields `url`, `final_url`, `status`, `time_ms`, `error`, `attempts`, `ssl_days_remaining`, `result`, and `slow`; JSON also has a `summary` object. JUnit XML has one test case per URL, for CI tools.

Exit code 0 means every check passed. Exit code 1 means at least one check failed, was slow, or has an expiring SSL certificate. Exit code 2 means bad input or a bad option. An AI failure never changes the exit code.

## Running tests

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/php-cs-fixer fix --dry-run --diff
```

Tests use a local PHP server and a local fake AI server. They do not use the internet.

## More

- [Usage examples](docs/usage.md) for cron, GitHub Actions, and sitemaps
- [Configuration](docs/configuration.md) for every config key and environment variable
- [AI analysis](docs/ai-analysis.md) for setup, data sent, and privacy
- [Architecture](docs/architecture.md) for how the code is split
- [Contributing](CONTRIBUTING.md), [Security](SECURITY.md), [Changelog](CHANGELOG.md), [MIT license](LICENSE)
