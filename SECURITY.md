# Security

Report a security problem through a private GitHub security advisory on this repository. Do not open a public issue with exploit details. Only the latest release line is supported with fixes.

TLS verification is always on. Only http and https URLs are checked, including redirect targets. URL credentials and query strings are masked in reports unless `--show-query` is given, and secret-looking query values stay masked even then. Terminal control characters are stripped from output.

The AI API key is read from the environment or a `.env` file, never from JSON config or a CLI argument, and is never printed. AI analysis runs only with `--ai`.

A `.env` file in the working folder only sets AI variables. With `--block-private-networks`, hosts that resolve to private or reserved addresses are refused, including redirect targets; DNS rebinding between the check and the connection is still possible, so treat it as a guard rail, not a firewall.

Keep your `.env` file out of git. The included `.gitignore` already ignores it.
