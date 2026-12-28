# Contributing

Use PHP 8.3 or newer. Install dependencies, then run every check before you open a pull request:

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/php-cs-fixer fix --dry-run --diff
composer validate --strict
composer audit
```

Work on a branch, keep commits small with plain short messages, and write a test for every behavior change. Tests must not use the internet or a real AI provider; use the local servers in `tests/Fixtures/server.php`.

Keep names plain and clear. Do not put tokens, passwords, personal email addresses, or phone numbers in code, tests, docs, or commit messages. New technology only when it solves a real problem; the runtime stays free of third-party dependencies.
