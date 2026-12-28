# php-site-checker

A small PHP command line tool. It reads URLs from a text file and prints the HTTP status and response time for each one. A failed URL does not stop the run.

No extra libraries are needed.

## Install

You need PHP 8.0 or newer. Clone the repository, then go into the folder:

```bash
git clone https://github.com/Oyensce/php-site-checker.git
cd php-site-checker
```

## Usage

Put one URL per line in a text file. Blank lines and lines starting with `#` are ignored. The included `urls.txt` has one example:

```text
https://example.com
```

Run the checker:

```bash
php check.php urls.txt
```

Output looks like this:

```text
https://example.com	200	123 ms
```

Each line shows the URL, the HTTP status, and the response time in milliseconds. A URL that cannot be reached shows `FAILED` instead of a status, and the checker moves on to the next URL.

Set a timeout in seconds with `--timeout`. The default is 10:

```bash
php check.php urls.txt --timeout=5
```

The exit code is `0` when every URL returns a status below 400, `1` when at least one URL fails or returns 400 or higher, and `2` for a bad file or bad option.

## License

MIT. See [LICENSE](LICENSE).
