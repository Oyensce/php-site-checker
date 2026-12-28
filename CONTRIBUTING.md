# Contributing

Use PHP 8.3 or newer. Install dependencies, then run every check before you open a pull request.

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/php-cs-fixer fix --dry-run --diff
composer validate --strict
composer audit
```

Write tests for new behavior. Tests must not use the internet or a real AI provider. Use the local servers in `tests/Fixtures/server.php`.

Keep names plain and clear. Do not put tokens, passwords, personal email addresses, or phone numbers in code, tests, docs, or commit messages.
