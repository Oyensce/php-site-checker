# Architecture

The tool reads URLs, checks them in parallel with cURL, marks each result, prints a report, and can ask an AI provider about problem URLs.

```mermaid
flowchart LR
    A[bin/site-checker] --> B[Cli Application]
    B --> C[Input UrlListReader and SitemapReader]
    B --> D[Config and EnvironmentFile]
    C --> E[Check Checker]
    D --> E
    E --> F[Http CurlMultiClient]
    F --> G[CheckResult list]
    G --> H[Report table, json, csv, junit]
    G --> I[Analysis PromptBuilder]
    I --> J[Analysis OpenAiCompatibleClient]
```

## Decisions worth knowing

- Redirects are followed by hand, not by cURL, so each target is checked for scheme and, with `--block-private-networks`, for private-network addresses before connecting. The private-network check resolves DNS first; a name that changes its answer between check and connect can still slip through.
- Every URL gets exactly one result. A missing or misaligned result from the HTTP layer becomes an internal-error failure, never a silent pass.
- Response bodies are discarded after 1 MB. A truncated body fails the check, but a redirect with a large body is still followed because its headers already arrived.
- Retries cover connection failures, timeouts, and 5xx answers only. The HEAD to GET fallback on 405 uses no retry quota.
- Query strings and URL credentials are masked in reports unless `--show-query` is given, and terminal control characters are stripped from all output.
- The AI base URL, key, and model come from one source only, the environment or a `.env` file. A `.env` file in the working folder is read for AI settings only.
- Colors appear only on a terminal.

## Folders

- `src/Cli` parses arguments, runs the program, and owns exit codes.
- `src/Config` holds settings, the JSON config loader, and environment reading.
- `src/Input` reads URL lists and sitemaps.
- `src/Http` checks URLs with cURL multi handles, decides retries, resolves proxies, and guards private networks.
- `src/Check` marks results as passed or failed, with slow as a separate flag, and reads SSL expiry.
- `src/Report` renders table, JSON, CSV, and JUnit output.
- `src/Analysis` builds the AI payload, removes private URL parts, and calls the provider.
- `tests/Unit` tests single classes. `tests/Integration` runs the CLI against local servers in `tests/Fixtures/server.php`.
- `tools/build-phar.php` builds the single-file PHAR.

Runtime code uses only PHP, ext-curl, and ext-json. PHPUnit, PHPStan, and PHP-CS-Fixer are development tools.
