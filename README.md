# php-site-checker

A small PHP command line tool. It reads URLs from a text file, checks them in parallel, follows redirects, and prints the HTTP status, response time, and final URL for each one. A failed URL does not stop the run.

No extra libraries are needed.

## Install

You need PHP 8.3 or newer with the cURL extension. Clone the repository, then go into the folder:

```bash
git clone https://github.com/Oyensce/php-site-checker.git
cd php-site-checker
```

## Usage

Put one URL per line in a text file. Blank lines and lines starting with `#` are ignored. Only `http` and `https` URLs are accepted. The included `urls.txt` has one example:

```text
https://example.com
```

Run the checker:

```bash
php check.php urls.txt
```

Output looks like this:

```text
https://example.com	200	123 ms	https://example.com
```

Each line shows the URL, the HTTP status, the response time in milliseconds, and the final URL after redirects. Redirects are followed up to 5 times. A URL that cannot be reached shows `FAILED` instead of a status, and the checker moves on to the next URL.

Options:

```bash
php check.php urls.txt --timeout=5 --concurrency=10
php check.php urls.txt --json
```

`--timeout` sets the timeout in seconds for each URL. The default is 10. `--concurrency` sets how many URLs are checked at the same time. The default is 5. `--json` prints the results as JSON, with `url`, `final_url`, `status`, `time_ms`, and `error` for each URL.

The exit code is `0` when every URL returns a status below 400, `1` when at least one URL fails or returns 400 or higher, and `2` for a bad file or bad option.

## Tests

The tests start PHP's built-in server on localhost and check a 200 response, a 404 response, a redirect, a timeout, a non-http URL, and a wrong file path:

```bash
php tests/run.php
```

GitHub Actions runs the same tests on PHP 8.3, 8.4, and 8.5.

## License

MIT. See [LICENSE](LICENSE).
