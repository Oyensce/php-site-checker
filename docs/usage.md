# Usage

Check a file of URLs:

```bash
php bin/site-checker examples/urls.txt
```

Check URLs from stdin:

```bash
echo https://example.com | php bin/site-checker
```

Check every page in a sitemap. A sitemap index is followed one level deep, at most 100 child sitemaps and 5000 page URLs by default:

```bash
php bin/site-checker --sitemap=https://example.com/sitemap.xml
php bin/site-checker --sitemap=sitemap.xml --sitemap-max-urls=1000
```

Check in parallel with retries and a slow limit:

```bash
php bin/site-checker examples/urls.txt --concurrency=10 --retries=2 --max-time=2000
```

Write a JSON report to a file:

```bash
php bin/site-checker examples/urls.txt --format=json --output=report.json
```

Use a config file:

```bash
php bin/site-checker examples/urls.txt --config=examples/site-checker.json
```

Refuse private-network hosts when the URL list is not fully trusted:

```bash
php bin/site-checker examples/urls.txt --block-private-networks
```

Run every hour from cron and keep the log. This only appends rows to a file; add log rotation and your own alerting, and use a lock if a run can take longer than the interval:

```cron
0 * * * * cd /path/to/php-site-checker && php bin/site-checker examples/urls.txt --quiet >> checker.log 2>&1
```

Run in GitHub Actions. The step fails when a check fails, which is usually what you want in CI:

```yaml
- uses: actions/checkout@3d3c42e5aac5ba805825da76410c181273ba90b1 # v7.0.1
- uses: shivammathur/setup-php@c91f2a269170e088f7ac26baf75b2ed61772ce8a # v2
  with:
    php-version: '8.4'
    extensions: curl, json
    tools: composer
- name: Check sites
  run: |
    composer install --no-dev
    php bin/site-checker examples/urls.txt --format=junit --output=report.xml
```

The exit code is 0 when every check passes, 1 when a check fails, and 2 for bad input. Cron and CI can alert on a non-zero exit code.

Input rules: one URL per line, blank lines and `#` comments are ignored, exact duplicates are checked once, and a line that is not an http or https URL becomes a failed row with exit code 1. An empty list is exit code 2. Response bodies are read up to 1 MB and discarded; a larger body fails that check. The default GET can trigger side effects on poorly designed endpoints; `--method=HEAD` avoids the body, but some servers answer HEAD differently.
