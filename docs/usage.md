# Usage

Check a file of URLs:

```bash
php bin/site-checker examples/urls.txt
```

Check URLs from stdin:

```bash
echo https://example.com | php bin/site-checker
```

Check in parallel with retries and a slow limit:

```bash
php bin/site-checker urls.txt --concurrency=10 --retries=2 --max-time=2000
```

Write a JSON report to a file:

```bash
php bin/site-checker urls.txt --format=json --output=report.json
```

Use a config file:

```bash
php bin/site-checker urls.txt --config=examples/site-checker.json
```

Run every hour from cron and keep the log:

```cron
0 * * * * cd /path/to/php-site-checker && php bin/site-checker urls.txt --quiet >> checker.log 2>&1
```

Run in GitHub Actions:

```yaml
- uses: actions/checkout@v4
- name: Check sites
  run: |
    composer install --no-dev
    php bin/site-checker urls.txt --format=junit --output=report.xml
```

The exit code is 0 when every check passes, 1 when a check fails, and 2 for bad input. Cron and CI can alert on a non-zero exit code.
