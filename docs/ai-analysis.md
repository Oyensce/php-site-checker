# AI analysis

AI analysis is off by default. It runs only when you pass `--ai`. It asks an OpenAI-compatible provider about failed, slow, or SSL-expiring URLs. The answer is a suggestion and can be wrong. It never changes the check results or the exit code. `--ai-dry-run` works without `--ai` and sends nothing.

## Setup

Set three variables in your environment, or in a `.env` file in the working folder. No provider, base URL, or model is built into the tool, and none of them can come from a JSON config file.

```bash
export SITE_CHECKER_AI_BASE_URL=https://provider.example/v1
export SITE_CHECKER_AI_API_KEY=your-key
export SITE_CHECKER_AI_MODEL=your-model
php bin/site-checker examples/urls.txt --ai
```

The tool sends one POST request to `{base_url}/chat/completions`. The base URL must use https, except on localhost, and must not contain a user, password, query string, or fragment. Redirects are not followed. The key is sent only in the Authorization header. It is never a CLI argument and never printed. Replies larger than 256 KB are discarded.

The base URL, API key, and model are read as one set from a single source: the real environment first, then a `.env` file. The source that provides the key also provides the base URL and model. If the key comes from the environment, a base URL in a `.env` file in the working folder is ignored, so the key is never sent to a base URL from another source. When the set from that source is incomplete, AI analysis is skipped with a warning.

Options: `--ai-language=en` or `--ai-language=id`, and `--ai-timeout=SECONDS` with a default of 30.

## Data sent

The request contains the model name, a short system prompt, and one row per problem URL, at most 20 URLs per run. Each row holds only:

- URL with user, password, query string, and fragment removed
- HTTP status
- response time in milliseconds
- error type, such as `timeout`, `dns`, `tls`, or `http_status`
- SSL days left

No page body and no response headers are sent. When every URL passes, no AI request is sent.

Run `--ai-dry-run` to print the payload and send nothing:

```bash
php bin/site-checker examples/urls.txt --ai-dry-run
```

## Cost and privacy

Each run with problem URLs sends at most one AI request. You pay your provider for that request. The data above leaves your machine and goes to the provider you chose. Read the provider terms before you send URLs that reveal private host names or paths.

## Limits

The provider sees status data only, so it cannot know the real cause. Treat the answer as a list of checks to run, not as a diagnosis. A provider error, timeout, or bad key prints a short warning. Check results and the exit code stay the same. For JSON, CSV, and JUnit output, and for table output written with `--output`, the analysis goes to stderr so stdout stays parseable. The dry-run and no-problem messages follow the same rule.
