# Security

This package handles identity numbers (BVN, NIN), face images and a Prembly secret key. Treat all three as sensitive personal or secret data.

## Reporting a vulnerability

Report it privately through GitHub's **Report a vulnerability** button on this repository's *Security* tab, or contact the maintainer privately through their GitHub profile. Don't open a public issue and don't include real identity data, images or keys in the report.

Vulnerabilities in Prembly's own service belong with Prembly, not here.

## Rules for applications using this package

1. **Keys stay on the server.** Put `PREMBLY_API_KEY` in the application's `.env` only. Never commit it, log it, return it to a client app or put it in this package. Use a separate key per application where Prembly allows it, and Prembly's IP whitelist for each server.
2. **Production uses live keys only.** Check `PremblyClient::isLive()` and `usesOfficialHost()` at boot in production and refuse to start otherwise.
3. **Validate before you pay.** The package refuses malformed numbers and images before sending, but the application remains the authoritative validation layer.
4. **Record every attempt.** Bind a `RequestObserver` that stores each attempt's status, response code and billing (charged, not charged, or unknown) without identity data.
5. **No personal data in metadata.** `RequestContext` is sent to Prembly and echoed back.
6. **Don't record HTTP client events for Prembly requests.** Laravel's `RequestSending`/`ResponseReceived` events carry bodies (numbers, images) and headers (the key).
7. **Don't `var_export` sensitive objects.** `var_dump`, `print_r`, JSON encoding and serialisation are covered; `var_export` is not.
8. **Store only what you need.** Results omit registry photos, phone numbers and addresses. Keep evidence encrypted and apply your retention policy.

## What the package guarantees

- Only `https://` base URLs; redirects are never followed.
- The key is sent only as the `X-API-Key` header; identity numbers only in request bodies.
- Transport error messages are discarded unread; nothing is logged.
- A request that may have been processed (timeout, `99`, 500) is never retried automatically.
