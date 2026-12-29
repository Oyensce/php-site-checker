# AGENTS.md

Standards for this repository. The full standard is the `oyensce-code-standards`
skill; this file is the short version that applies to every change here.

## Rules

- One problem = one issue = one branch = one pull request, with tests.
- PHP >= 8.3, `declare(strict_types=1)` everywhere, PER-CS style, PHPStan
  level max, PHPUnit with warnings and notices failing the suite.
- A missing or misaligned check result is a failure, never a pass. Every
  failure carries a reason in every output format.
- Tests never use the internet or a real AI provider; use the local dummy
  servers in `tests/Fixtures/server.php`. AI analysis stays off by default,
  payloads stay redacted, and credentials are never logged or committed.
- No dead code, no unused abstraction, no swallowed errors: every failure is
  reported with a reason or rethrown with context.
- Comments explain why, not what the next line does.
- Markdown: short, real example output, honest limits, no emoji, no slogans.
  Real brand logos only; badges are plain HTML. The README names only
  releases that are actually published.
- Branch names: `fix/...`, `feat/...`, `docs/...`, `refactor/...`, lowercase
  with hyphens, no dates. Commit messages are short imperative sentences.
- No daily merge limit (the owner revoked it on 2026-12-29). Merge only
  finished pull requests with green CI and a re-read diff, one at a time,
  checking main CI is green between merges. Never add merges for badges.
- Without the owner's permission: no posting or commenting on other people's
  repositories, no new release, no visibility or settings change, no fake
  co-authors, no star trading.

## Before merging

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/php-cs-fixer fix --dry-run --diff
composer validate --strict
composer audit
```

Re-read the diff. Update docs and CHANGELOG when behavior changes.
