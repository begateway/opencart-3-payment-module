# BeGateway module testing and webhook privacy

## Implementation

Branch: `feat/bundled-begateway-sdk`. OpenCart 3 module; PHP >= 7.3 with curl,
json and mbstring. SDK 5.1.1 is bundled under
`upload/system/library/begateway/sdk`, including its generated Composer autoloader.
No Composer install is needed on the shop. See `sdk/UPSTREAM.md` for the pinned commit
and update procedure. Deploy the entire `upload/` tree, including `system/`.

Official references:
- https://github.com/begateway/begateway-api-php
- https://doc.ecomcharge.com/en/integration/widget/payment_token/
- https://doc.ecomcharge.com/en/using_api/webhooks/
- https://doc.ecomcharge.com/en/integration/card_api/testing/

## Local verification

Run from the repository root:

```sh
php tests/regression.php
php tests/checkout-request.php
php -S 127.0.0.1:8099 tests/router.php
# In another terminal:
python tests/webhook-http.py
```

The PHP server runs the real module controller and bundled SDK with small OpenCart
service doubles. State goes to `/tmp/begateway-module-tests` by default; override
`BEGATEWAY_TEST_STATE` consistently for server and clients. The HTTP test resets
its history fixture, so run it before live tests or use a separate state directory.
The request test replaces only the network transport and checks amounts, payment
methods, customer mapping and safe failure behavior. The HTTP test exercises real
SDK Basic authentication, malformed input, success/failure, replay, mismatches and
PII exclusion. These tests do not boot the complete OpenCart storefront/database.

## Live demo test

Use only public demo shop 361 credentials already in README and the test harness.
`tests/create-checkout.php` always sets test mode in its configuration.
Expose the loopback test server through a temporary HTTPS tunnel; for example:

```sh
ssh -o ServerAliveInterval=30 -R 80:127.0.0.1:8099 nokey@localhost.run
BEGATEWAY_TEST_BASE_URL=https://YOUR-TUNNEL php tests/create-checkout.php 731101 > /tmp/checkout.json
```

Open `redirect_url` from that JSON in a browser. Use card `4200000000000000`,
holder John Doe, expiry January in a future year, CVC 123 for success. For decline,
create order 731103 and use card `4005550000000019` with the same other fields.
The old README month-October trick no longer causes a decline on this demo shop:
it returned success in the December 2026 run. Use the documented declined PAN.
Never use real cards or production credentials in these scripts. Tokens are
sensitive: keep JSON outside the repo and do not attach full network traces.

For browser automation, install Playwright outside the deployable module:

```sh
npm install --prefix /tmp/begateway-browser playwright
cd /tmp/begateway-browser && npx playwright install chromium
# From repo root (with HTTPS tunnel and test server still running):
BEGATEWAY_TEST_BASE_URL=https://YOUR-TUNNEL php tests/create-checkout.php 731101 > /tmp/live-success.json
NODE_PATH=/tmp/begateway-browser/node_modules node tests/live-checkout.cjs /tmp/live-success.json
BEGATEWAY_TEST_BASE_URL=https://YOUR-TUNNEL php tests/create-checkout.php 731103 > /tmp/live-decline.json
NODE_PATH=/tmp/begateway-browser/node_modules node tests/live-checkout.cjs /tmp/live-decline.json decline
python tests/verify-live.py
```

Set `CHROMIUM_EXECUTABLE` if reusing an existing browser binary. The browser test
checks the TEST MODE label before submitting and asserts the resulting checkout
outcome; the verifier separately checks both real webhook history entries and logs.

A live test passes only after the actual gateway webhook reaches `callback1`,
returns HTTP 200, and the fixture history has the expected status (5 success,
10 failure). Browser return alone cannot prove payment. Inspect
`/tmp/begateway-module-tests/history.json` and `webhook.log`. Browser success uses
`callback` then `checkout/success`; decline returns to `checkout/checkout`.
Repeat webhook delivery should not add another history row. Stop the tunnel and
server after testing. Full storefront installation and email/stock integration
need an OpenCart 3 test shop; the included harness isolates payment integration.

## What must be filtered before writing a webhook

`BeGatewayWebhookLog::encode` builds a new allowlisted projection before calling
OpenCart's logger. It retains only validated status, transaction type, ISO-shaped
currency, integer amount, boolean test mode, and SHA-256 hashes of uid/tracking_id.
The hashes support log correlation without raw user-supplied identifiers. These
logs still require normal access restrictions and retention controls.

Exclude entire customer/billing/shipping objects; names, email, phone, postal
address, ZIP, date of birth, IP/device/browser data; entire credit_card/payment
instrument objects (PAN, partial PAN, holder, expiry, CVC, fingerprints, tokens);
credentials, Authorization and signature headers; receipt/redirect URLs, payment
tokens, descriptions, processor messages, additional_data/meta and unknown fields
at every depth. Free text can contain PII even when its key sounds operational.
Malformed JSON is logged only as `valid_json:false`, never as raw input. Rejected
or unauthorized bodies use the same filter. Do not log raw SDK exceptions or
responses: providers may echo customer input. SDK debug logging includes shop
keys and full bodies and is explicitly disabled by module configuration.

Order-history comments contain a validated transaction UID and a fixed SDK status,
never the processor message. Basic auth is verified by SDK `Webhook::isAuthorized`;
forward the Authorization header through the shop's reverse proxy. The controller
checks amount, currency and test mode before applying payment/authorization events.
Sequential duplicate terminal events are suppressed using order history; concurrent
deliveries are not protected by a database uniqueness constraint.

## Amount precision

Checkout creation and webhook validation share `orderMoney()`: apply OpenCart's
stored exchange rate and currency rounding, then use SDK `Money::setCurrency()`,
`setAmount()` and `getCents()`. Do not reintroduce manual `pow()` multiplication or
integer truncation. Precision tests cover 0.29, 19.99, half-unit rounding, exchange
rates, zero-, two- and three-decimal currencies, and rejection of webhook amounts
one minor unit above/below the expected value. The currency test double mirrors
OpenCart's rounding even when `format(..., false)` is requested.
