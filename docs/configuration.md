# Configuration

Priority, highest first: CLI options, environment variables, config file, defaults. Two exceptions: AI analysis only runs with `--ai`, and the AI base URL, key, and model are read as one set from the real environment or a `.env` file, never from JSON config.

## Config file

Pass a JSON file with `--config`. See [examples/site-checker.json](../examples/site-checker.json).

| Key | Type | Default | Meaning |
| --- | --- | --- | --- |
| `concurrency` | integer | 5 | URLs checked at the same time, from 1 to 50. |
| `timeout` | integer | 10 | Timeout per request, in seconds, from 1 to 300. |
| `connectTimeout` | integer | 5 | Connection timeout, in seconds, from 1 to 60. |
| `maxRedirects` | integer | 5 | Redirects to follow, from 0 to 20. |
| `retries` | integer | 0 | Retries for connection failures, timeouts, and 5xx answers, from 0 to 10. |
| `method` | string | `GET` | `GET` or `HEAD`. |
| `expectStatus` | list of integers | below 400 | Status codes that count as success. Slow, SSL, and error failures still fail. |
| `maxTime` | integer | none | Slow limit in milliseconds, up to 300000. |
| `format` | string | `table` | `table`, `json`, `csv`, or `junit`. |
| `output` | string | stdout | Report file path. |
| `sslWarnDays` | integer | 14 | Fail when the SSL certificate has this many days or fewer left, up to 3650. Unknown expiry does not fail. |
| `quiet` | boolean | false | Hide the table summary line. |
| `noColor` | boolean | false | Disable colors. Colors only appear on a terminal anyway. |
| `showQuery` | boolean | false | Show query strings in reports, secret-looking values still masked. |
| `blockPrivateNetworks` | boolean | false | Refuse private or reserved network hosts. |
| `sitemapMaxUrls` | integer | 5000 | Most URLs to take from a sitemap, up to 50000. |
| `aiLanguage` | string | `en` | AI answer language, `en` or `id`. |
| `aiTimeout` | integer | 30 | AI request timeout, in seconds, from 1 to 300. |

Unknown keys are an error, so a typo does not pass in silence. The keys `ai`, `aiDryRun`, `aiBaseUrl`, `aiApiKey`, and `aiModel` are rejected in a config file on purpose: AI is switched on with `--ai`, and its key belongs in the environment.

## Environment variables

Real environment variables set the same options as the config file. A `.env` file in the working folder is read only for the three `SITE_CHECKER_AI_*` variables, so running in someone else's folder cannot change other settings. See [.env.example](../.env.example).

| Variable | Meaning |
| --- | --- |
| `SITE_CHECKER_AI_BASE_URL` | Base URL of an OpenAI-compatible provider. Must use https, except on localhost. |
| `SITE_CHECKER_AI_API_KEY` | API key for the provider. Never pass it as a CLI argument. |
| `SITE_CHECKER_AI_MODEL` | Model name at the provider. |
| `SITE_CHECKER_CONCURRENCY` | Same as `--concurrency`. |
| `SITE_CHECKER_TIMEOUT` | Same as `--timeout`. |
| `SITE_CHECKER_CONNECT_TIMEOUT` | Same as `--connect-timeout`. |
| `SITE_CHECKER_MAX_REDIRECTS` | Same as `--max-redirects`. |
| `SITE_CHECKER_RETRIES` | Same as `--retries`. |
| `SITE_CHECKER_METHOD` | Same as `--method`. |
| `SITE_CHECKER_EXPECT_STATUS` | Same as `--expect-status`, for example `200,301`. |
| `SITE_CHECKER_MAX_TIME` | Same as `--max-time`. |
| `SITE_CHECKER_FORMAT` | Same as `--format`. |
| `SITE_CHECKER_OUTPUT` | Same as `--output`. |
| `SITE_CHECKER_SSL_WARN_DAYS` | Same as `--ssl-warn-days`. |
| `SITE_CHECKER_SITEMAP_MAX_URLS` | Same as `--sitemap-max-urls`. |
| `SITE_CHECKER_AI_LANGUAGE` | Same as `--ai-language`. |
| `SITE_CHECKER_AI_TIMEOUT` | Same as `--ai-timeout`. |
| `SITE_CHECKER_QUIET` | `true` or `false`, same as `--quiet`. |
| `SITE_CHECKER_NO_COLOR` | `true` or `false`, same as `--no-color`. |
| `SITE_CHECKER_SHOW_QUERY` | `true` or `false`, same as `--show-query`. |
| `SITE_CHECKER_BLOCK_PRIVATE_NETWORKS` | `true` or `false`, same as `--block-private-networks`. |
| `NO_COLOR` | Any value disables colors. |

Invalid values are an error with exit code 2, and the message names the variable.

Proxy variables `http_proxy`, `https_proxy`, `all_proxy`, and `no_proxy` (and their uppercase forms) are honoured for checks, sitemap fetches, and AI requests, per scheme, with `no_proxy` bypass rules including domains, `host:port`, CIDR ranges, and `*`. Behind a proxy, the SSL days left describe the certificate the proxy presents.

Keep `.env` out of git. It is already in `.gitignore`.
