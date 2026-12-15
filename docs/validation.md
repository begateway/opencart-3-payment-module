# SDK migration validation — 2026-12-15

Branch: `feat/bundled-begateway-sdk`.

- `php tests/regression.php`: passed privacy projection, malformed JSON, injected
  fields, bundled autoloading, SDK configuration and disabled sensitive logging.
- `php tests/checkout-request.php`: passed actual SDK request serialization for
  EUR/JPY/BHD, card/Halva/ERIP mappings, customer and callback settings, invalid
  responses and transport failures without logging remote personal data.
- `python tests/webhook-http.py`: passed actual HTTP callbacks with SDK Basic
  authentication, missing auth (401), malformed input/mismatches (400), unknown
  order (404), success/failure, ignored refund/pending events, replay suppression,
  and filtering of personal data from logs/history.
- PHP syntax checks: all 54 PHP files in `upload/` and `tests/` passed.
- Archive check: release payload includes SDK source, generated autoloader and
  MIT licenses; excludes test tooling, Docker and OMX state.
- Bundled SDK `lib/` and license matched upstream commit
  `b3bba2f2405bf8b7efa2bbc1aa2187b007050ebc` byte-for-byte.

## Live gateway/browser evidence

The module generated real hosted-checkout tokens through SDK `GetPaymentToken`
using public demo shop 361, test mode, amount 123 EUR minor units. Playwright
submitted test cards on the live hosted payment page. A temporary HTTPS SSH
reverse tunnel delivered real gateway webhooks to the actual module controller.

| Fixture order | Test | Hosted page | Authenticated callback result |
| --- | --- | --- | --- |
| 731101 | 4200000000000000, January 2030, CVC 123 | Success | One history row, status 5 |
| 731102 | Same card, October 2030 | Success | One history row, status 5 |
| 731103 | 4005550000000019, January 2030, CVC 123 | Transaction declined | One history row, status 10 |

`python tests/verify-live.py` passed success/decline status checks, hashed tracking
correlation in received-webhook logs, and exclusion of customer name, email,
address, full card number and demo shop key. October expiry no longer emulates a
decline in this demo shop; README and testing memory now use the declined PAN.

## Scope and limits

The real payment controller, bundled SDK, hosted checkout and gateway webhooks
were exercised with OpenCart service doubles and file-backed fixture history.
The tests did not boot an entire OpenCart storefront or verify its database,
stock or email side effects. Sequential duplicate delivery is covered; concurrent
delivery has no database uniqueness guarantee. Basic authentication requires the
hosting proxy to forward Authorization headers.

The success page's Continue navigation encountered a temporary tunnel HTTP 502;
the module's browser-return callback was separately checked over loopback and
returned the expected 302 Location to `checkout/success`. This does not affect
the independently received and verified real payment webhooks.

No production shop or real card was used. Full webhook bodies, checkout tokens
and network traces were kept out of this repository. See `MEMORY.md` for repeatable
testing and the exact log filtering policy.

## Follow-up amount precision validation

Both checkout and callback now use SDK `Money` via shared `orderMoney()`; manual
`pow()` conversion was removed. Fresh checkout-serialization and HTTP callback
tests passed fractional amounts (0.29, 19.99), half-unit rounding (1.005, 0.145,
1.2345), exchange-rate conversion, EUR/JPY/BHD, and rejection without history
updates for amounts differing by exactly one minor unit. PHP syntax and whitespace
checks passed. This follow-up used isolated local fixtures, without new live payments.

The subsequent PR #12 audit also found that the response double emits headers
immediately, unlike OpenCart's buffered `Response`. Therefore HTTP 400/401/404
results in this harness do not prove those statuses are emitted by a full shop;
non-empty error response bodies remain a separate outstanding fix.
