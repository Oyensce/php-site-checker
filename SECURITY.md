# Security

Report a security problem through a private GitHub security advisory on this repository. Do not open a public issue with exploit details.

TLS verification is always on. Only http and https URLs are checked, including redirect targets. Credentials inside URLs are masked in reports. The AI API key is read from the environment or a `.env` file, is never accepted as a CLI argument, and is never printed.

Keep your `.env` file out of git. The included `.gitignore` already ignores it.
