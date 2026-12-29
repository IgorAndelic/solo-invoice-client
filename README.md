# Solo invoice client

A small PHP client that issues fiscalized invoices through the Croatian
[Solo.hr](https://solo.com.hr) API after a card payment.

It is adapted from a classifieds platform I run. I removed the framework and
database parts so that it can be read and tested on its own.

## Points worth a look

- Solo can return an error with HTTP 200, so success needs status `0` in the
  body and an invoice identifier (JIR).
- Network errors, HTML error pages and rejected requests all end in one
  exception, so a queue worker has a single thing to handle.
- Amounts are stored in cents and formatted only when sent.
- The API token and the raw API response are never logged.

## Known limitation

If the connection drops after Solo has created the invoice but before the
response arrives, the client cannot know that. A blind retry could then create
a second invoice. The caller should check Solo before retrying after a timeout.

## Run the checks

```bash
composer install
composer test
composer stan
```

The tests use a mock HTTP client and never call the real API.
