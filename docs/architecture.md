# Architecture

The tool reads URLs, checks them in parallel with cURL, marks each result, prints a report, and can ask an AI provider about problem URLs.

```mermaid
flowchart LR
    A[bin/site-checker] --> B[Cli Application]
    B --> C[Input UrlListReader]
    B --> D[Config and EnvironmentFile]
    C --> E[Check Checker]
    D --> E
    E --> F[Http CurlMultiClient]
    F --> G[CheckResult list]
    G --> H[Report table, json, csv, junit]
    G --> I[Analysis PromptBuilder]
    I --> J[Analysis OpenAiCompatibleClient]
```

## Folders

- `src/Cli` parses arguments, runs the program, and owns exit codes.
- `src/Config` holds settings, the JSON config loader, and `.env` reading.
- `src/Input` reads URL lists from a file or stdin.
- `src/Http` checks URLs with cURL multi handles and decides retries.
- `src/Check` marks results as passed, failed, or slow, and reads SSL expiry.
- `src/Report` renders table, JSON, CSV, and JUnit output.
- `src/Analysis` builds the AI payload, removes private URL parts, and calls the provider.
- `tests/Unit` tests single classes. `tests/Integration` runs the CLI against local servers in `tests/Fixtures/server.php`.

Runtime code uses only PHP, ext-curl, and ext-json. PHPUnit, PHPStan, and PHP-CS-Fixer are development tools.
