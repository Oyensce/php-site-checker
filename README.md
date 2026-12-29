<h1 align="center">php-site-checker</h1>

<p align="center">Checks HTTP status and response time for a list of URLs, and fails the run when a page is down, slow, or close to SSL expiry.</p>

<p align="center">
  <a href="https://www.php.net"><img alt="PHP 8.3+" src="https://img.shields.io/badge/PHP-8.3%2B-777bb4?style=flat"></a>
  <a href="LICENSE"><img alt="License: MIT" src="https://img.shields.io/badge/license-MIT-green?style=flat"></a>
  <a href="https://github.com/Oyensce/php-site-checker/releases/tag/v3.1.0"><img alt="Release v3.1.0" src="https://img.shields.io/badge/release-v3.1.0-blue?style=flat"></a>
</p>

<p align="center">
  <img src="docs/assets/php.svg" alt="PHP logo" title="PHP" width="44" height="44" hspace="10"> <img src="docs/assets/composer.svg" alt="Composer logo" title="Composer" width="44" height="44" hspace="10"> <img src="docs/assets/docker.svg" alt="Docker logo" title="Docker" width="44" height="44" hspace="10"> <img src="docs/assets/curl.svg" alt="cURL logo" title="cURL" width="44" height="44" hspace="10"> <img src="docs/assets/github-actions.svg" alt="GitHub Actions logo" title="GitHub Actions" width="44" height="44" hspace="10">
</p>

<p align="center"><sub>PHP &middot; Composer &middot; Docker &middot; cURL &middot; GitHub Actions</sub></p>

## Example

```bash
printf 'https://example.com\nhttps://example.com/missing-page\n' > urls.txt
php site-checker.phar urls.txt
```

Real output (times vary):

![Terminal output of php-site-checker checking two URLs: one ok with status 200, one failed with status 404](docs/assets/terminal-example.png)

<details>
<summary>Text output</summary>

```text
https://example.com	200	480 ms	https://example.com/	ssl:755690d	ok
https://example.com/missing-page	404	656 ms	https://example.com/missing-page	ssl:755690d	failed
  error: HTTP status 404
Total: 2, success: 1, failed: 1, slow: 0, duration: 660 ms
```

</details>

Exit code was 1 because one check failed. The `ssl:` column shows certificate days left. The check fails at 14 days or fewer by default.

## Installation

Requirements: PHP 8.3 or newer with ext-curl and ext-json. No Composer packages at runtime.

Download the current public release, v3.1.0:

```bash
curl -LO https://github.com/Oyensce/php-site-checker/releases/download/v3.1.0/site-checker.phar
curl -LO https://github.com/Oyensce/php-site-checker/releases/download/v3.1.0/site-checker.phar.sha256
sha256sum -c site-checker.phar.sha256
php site-checker.phar --help
```

From source:

```bash
git clone https://github.com/Oyensce/php-site-checker.git
cd php-site-checker
composer install --no-dev
php bin/site-checker --help
php -d phar.readonly=0 tools/build-phar.php site-checker.phar
```

## Quick start

```bash
php site-checker.phar urls.txt
echo https://example.com | php site-checker.phar
php site-checker.phar --sitemap=https://example.com/sitemap.xml
php site-checker.phar urls.txt --format=json --output=report.json
```

The URL file holds one URL per line. Blank lines and `#` comments are ignored.

- Checks URLs in parallel, follows redirects, retries connection failures, timeouts, and 5xx responses.
- Failure reasons in every format: status, slowness, SSL expiry, connection error.
- Reports as table, JSON, CSV, or JUnit XML, to stdout or a file.
- Reads URLs from a file, from stdin, or from a sitemap.xml file or URL, including a sitemap index.
- Expected status codes and a slow threshold per run.
- Query strings and credentials are censored in reports. `--show-query` shows the query with secret-looking values still masked.
- Optional `--block-private-networks` refuses hosts on private or reserved networks, including redirect targets.
- Optional AI analysis of failed, slow, or expiring URLs. Off unless `--ai` is given, with a `--ai-dry-run` that prints the payload and sends nothing.

## Options

| Option |Meaning |
|---|---|
| `--concurrency=N` | URLs checked at the same time, 1 to 50. Default 5 |
| `--timeout=SECONDS` | Timeout per URL. Default 10 |
| `--connect-timeout=SECONDS` | Connection timeout. Default 5 |
| `--max-redirects=N` | Redirects to follow. Default 5 |
| `--retries=N` | Retries for connection failures, timeouts, and 5xx. Default 0 |
| `--method=GET\|HEAD` | Request method. HEAD falls back to GET on 405. Default GET |
| `--expect-status=200,301` | Status codes that count as success. Default: below 400 |
| `--max-time=MS` | Mark responses slower than this as slow and failed |
| `--format=table\|json\|csv\|junit` | Report format. Default table |
| `--json` | Same as `--format=json` |
| `--output=FILE` | Write the report to a file instead of stdout |
| `--ssl-warn-days=N` | Fail when the certificate has N days or fewer left. Default 14 |
| `--sitemap=FILE\|URL` | Read page URLs from a sitemap |
| `--sitemap-max-urls=N` | Most URLs to take from a sitemap. Default 5000 |
| `--show-query` | Show query strings in reports, secrets still masked |
| `--block-private-networks` | Refuse hosts on private or reserved networks |
| `--config=FILE` | JSON config file. CLI options win over config values |
| `--ai` | Ask an AI provider about failed, slow, or expiring URLs |
| `--ai-dry-run` | Print the AI payload and send nothing |
| `--ai-language=en\|id` | AI answer language. Default en |
| `--ai-timeout=SECONDS` | AI request timeout. Default 30 |
| `--quiet` | Hide the summary line in table format |
| `--no-color` | Disable colors. The `NO_COLOR` variable does the same |
| `--help` | Show help |
| `--version` | Show the version |

## Configuration

A JSON config file holds the same options as the command line. CLI options win. See `examples/site-checker.json`:

```json
{
  "concurrency": 10,
  "retries": 1,
  "expectStatus": [200],
  "maxTime": 2000
}
```

Real environment variables set the same options. A `.env` file in the working folder is read only for the three AI variables below, so running in someone else's folder cannot change other settings.

### AI analysis

AI analysis is off by default and runs only with `--ai`. No provider, base URL, or model is built in, and none of them can come from the JSON config. Set all three in the environment, or in a `.env` file in the working folder:

```bash
SITE_CHECKER_AI_BASE_URL=https://api.example.com/v1
SITE_CHECKER_AI_API_KEY=your-key-here
SITE_CHECKER_AI_MODEL=your-model-name
```

The base URL must use https, except on localhost. The three values are read as one set from a single source, environment first, so a key is never sent to a base URL from another source. Never pass the API key as a CLI argument. Only failed, slow, or expiring URLs are sent, with query strings censored. Run `--ai-dry-run` first to see the exact payload. Details in `docs/ai-analysis.md`.

## Exit codes

| Code | Meaning |
|---|---|
| 0 | Every check passed |
| 1 | A check failed |
| 2 | Bad input |

Cron and CI can alert on a non-zero exit code.

## Documentation

- [Usage](docs/usage.md)
- [Configuration](docs/configuration.md)
- [AI analysis](docs/ai-analysis.md)
- [Architecture](docs/architecture.md)
- [Contributing](CONTRIBUTING.md)
- [Security policy](SECURITY.md)
- [Changelog](CHANGELOG.md)

## Security

Query strings and credentials are censored in reports. `--show-query` shows the query with secret-looking values still masked. `--block-private-networks` refuses hosts on private or reserved networks, including redirect targets; it is a guard rail, not a firewall. AI analysis is off unless `--ai` is given, and the API key is never a CLI argument. Run `--ai-dry-run` first to see the exact payload.

## Known limits

- Checks status and timing only. Page content is not inspected, so a 200 page with wrong content passes.
- `Retry-After` on 429 responses is not honored; retries use the same timeout each time.
- `--block-private-networks` is a guard rail, not a firewall. DNS rebinding between check and request is not fully prevented.
- Sitemap indexes are followed one level deep.
- AI analysis needs an OpenAI-compatible provider you supply. There is no built-in provider or key.

## License

MIT. See [LICENSE](LICENSE).
