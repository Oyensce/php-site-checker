# Configuration

Priority, highest first: CLI options, environment variables, config file, defaults.

## Config file

Pass a JSON file with `--config`. See [examples/site-checker.json](../examples/site-checker.json).

| Key | Type | Default | Meaning |
| --- | --- | --- | --- |
| `concurrency` | integer | 5 | URLs checked at the same time, from 1 to 50. |
| `timeout` | integer | 10 | Timeout per URL, in seconds. |
| `connectTimeout` | integer | 5 | Connection timeout, in seconds. |
| `maxRedirects` | integer | 5 | Redirects to follow. |
| `retries` | integer | 0 | Retries for connection failures, timeouts, and 5xx answers. |
| `method` | string | `GET` | `GET` or `HEAD`. |
| `expectStatus` | list of integers | below 400 | Status codes that count as success. |
| `maxTime` | integer | none | Slow limit in milliseconds. |
| `format` | string | `table` | `table`, `json`, `csv`, or `junit`. |
| `output` | string | stdout | Report file path. |
| `sslWarnDays` | integer | 30 | Fail when the SSL certificate has this many days or fewer left. |
| `quiet` | boolean | false | Hide the table summary line. |
| `noColor` | boolean | false | Disable colors. |
| `aiLanguage` | string | `en` | AI answer language, `en` or `id`. |
| `aiTimeout` | integer | 30 | AI request timeout, in seconds. |

Unknown keys are an error, so a typo does not pass in silence.

## Environment variables

A `.env` file in the working folder is read first. Real environment variables win over `.env` values. See [.env.example](../.env.example).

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
| `SITE_CHECKER_AI_LANGUAGE` | Same as `--ai-language`. |
| `SITE_CHECKER_AI_TIMEOUT` | Same as `--ai-timeout`. |
| `NO_COLOR` | Any value disables colors. |

Keep `.env` out of git. It is already in `.gitignore`.
