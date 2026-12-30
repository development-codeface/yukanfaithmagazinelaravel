# Mobile API reference

Base URL on the current live site: `https://magazine.cfdev.in/api`. Endpoints under `/user` and the authenticated apparel routes require `Authorization: Bearer <token>`. Article routes, plans, magazine homepage, and apparel product details accept an optional token; an invalid token is rejected.

## Authentication

| Method | Path | Purpose |
|---|---|---|
| GET | `/ping` | Health check |
| POST | `/register` | Register |
| POST | `/login` | Sign in and obtain token |
| POST | `/forgot-password/send-otp` | Request password reset code |
| POST | `/forgot-password/verify-otp` | Verify reset code |
| POST | `/forgot-password/reset-password` | Reset password |
| POST | `/user/logout` | Revoke token |

## Plans and subscriptions

| Method | Path | Purpose |
|---|---|---|
| GET | `/plans` | Active magazine plans and top-level `founders_circle` settings |
| GET | `/plans/{plan}` | Active magazine plan details |
| GET | `/user/dashboard` | Account, subscription, library and purchases summary |
| GET | `/user/subscription/status` | Current magazine and Founders Circle enrollment and reading access |
| POST | `/user/subscribe/{plan}` | Start magazine recurring checkout; requires consent and delivery details for print |
| POST | `/user/subscription/payment-intent/{plan}` | Alias for magazine recurring checkout; returns a checkout URL, not a PaymentIntent |
| POST | `/user/subscription/recurring/confirm` | Confirm magazine checkout using `session_id` |
| POST | `/user/subscription/recurring/{enrollment}/cancel` | Cancel magazine recurring renewal |
| POST | `/user/founders-circle/checkout` | Start Founders Circle checkout |
| POST | `/user/founders-circle/confirm` | Confirm Founders Circle checkout using `session_id` |
| POST | `/user/founders-circle/{enrollment}/cancel` | Cancel Founders Circle renewal |
| GET | `/user/payment-history` | Payment history |

`GET /plans` retains the existing `data` array of magazine plans. The separate `founders_circle` object is `null` when disabled or missing, and otherwise contains `monthly_price`, `annual_price`, prices in minor currency units, current status and endpoints. This object does not have a numeric magazine plan ID. `trial_eligible` is `null` for guests and reflects the authenticated user's previous trial when available. Seven-day trials are available only once; the trial is part of the first billing period. Automatic renewal and consent are required. Print + Digital requires a US delivery address.

Founders Circle checkout requires `interval` (`month` or `year`), `accept_recurring` accepted, and both `monthly_amount_minor` and `annual_amount_minor` from the current plans response. It returns `checkout_url`, `session_id` and `mode`. Open the checkout URL and call confirm with the session ID after checkout completes. The existing Stripe success/cancel URLs still lead to the website; a mobile deep-link or universal-link return is not configured by these endpoints. Webhooks and confirmation remain responsible for activating access.

## Current recurring upgrade routes

These routes require a bearer token and use the same services and eligibility checks as the website. They return JSON. They operate on the recurring enrollment ID from `/user/subscription/status`, not a legacy subscription ID. Checkout endpoints return `checkout_url` and `session_id`; keep the session ID for the corresponding confirm call after Stripe checkout. Webhooks may also process payment, so confirmation must remain idempotent.

| Method | Path | Purpose |
|---|---|---|
| POST | `/user/membership/{enrollment}/trial-upgrade/magazine` | Start an immediate paid magazine upgrade during a trial |
| POST | `/user/membership/{enrollment}/trial-upgrade/founders` | Start an immediate paid Founders Circle upgrade during a trial |
| POST | `/user/membership/trial-upgrades/confirm` | Confirm a trial upgrade with `session_id` |
| POST | `/user/membership/trial-upgrades/{change}/resume` | Resume a pending trial upgrade checkout |
| POST | `/user/membership/trial-upgrades/{change}/cancel` | Cancel a pending trial upgrade checkout |
| POST | `/user/membership/{enrollment}/prepaid/magazine` | Pay for a new magazine plan that starts after the current paid monthly period |
| POST | `/user/membership/{enrollment}/prepaid/founders` | Pay for Founders Circle to start after the current paid monthly period |
| POST | `/user/membership/prepaid/magazine/confirm`, `/user/membership/prepaid/founders/confirm` | Confirm with `session_id` |
| POST | `/user/membership/prepaid/magazine/{change}/cancel`, `/user/membership/prepaid/founders/{change}/cancel` | Cancel a pending checkout |
| POST | `/user/membership/{enrollment}/annual-upgrade` | Create an annual upgrade quote |
| GET | `/user/membership/annual-upgrade/{upgrade}` | Review a pending annual quote |
| POST | `/user/membership/annual-upgrade/{upgrade}/checkout` | Accept quote and start payment |
| POST | `/user/membership/annual-upgrade/{upgrade}/cancel` | Cancel a pending annual quote |
| POST | `/user/membership/annual-upgrade/confirm` | Confirm with `session_id` |

The magazine trial upgrade requires `plan_id`, `delivery_type`, `expected_amount_minor`, `accept_recurring_billing`, and a US `delivery_address` for print where needed. The Founders trial upgrade requires `interval`, `consented_amount`, and `accept_recurring`. During a trial the full new price is due immediately and the new plan becomes active after payment. For a paid monthly plan, prepaid changes require `consented_amount`, `accept_recurring`, and either `target_plan_id` plus `target_delivery_type`, or the Founders `interval`; the new period begins after the existing period ends. Print changes require a US delivery address.

Annual quote creation requires `target_kind` (`magazine` or `founders`), `target_type` and `target_plan_id` for a magazine target, `consented_amount` equal to the full target price in minor units, and print delivery details where needed. The response's `amount_minor` is the prorated amount due now, while `target_amount_minor` is the recurring annual price. Show the quote and require consent; checkout requires `accept_upgrade`. Allowed annual paths are Digital to Print + Digital or Founders Circle, and Print + Digital to Founders Circle, subject to price checks. Annual to monthly and annual downgrades are blocked.

The API does not yet provide a server-generated list of the currently eligible recurring upgrade targets or a mobile deep-link checkout return. The older `/user/subscription/upgrades` endpoint uses the legacy `subscriptions` flow and must not be used as the recurring upgrade options endpoint. Mobile clients must still handle Stripe return navigation, display the same eligibility and billing terms, and verify status using `/user/subscription/status`.

## Articles and magazines

| Method | Path | Purpose |
|---|---|---|
| GET | `/articles` | Published articles, paginated |
| GET | `/articles/latest` | Latest published articles |
| GET | `/articles/featured` | Homepage featured articles |
| GET | `/articles/free`, `/articles/paid` | Articles by access type |
| GET | `/articles/search` | Article search |
| GET | `/articles/category/{categoryId}` | Articles by category |
| GET | `/articles/pastMagazines` | Past magazine articles |
| GET | `/articles/stats` | Article statistics |
| GET | `/articles/{article}` | Article details |
| GET | `/articles/{article}/magazine` | Linked magazine |
| GET | `/magazines` | Magazine list |
| GET | `/magazines/homepage` | Latest and past homepage magazines |
| GET | `/magazines/latest`, `/magazines/search`, `/magazines/stats` | Magazine discovery |
| GET | `/magazines/{magazine_issue}` | Magazine details |
| GET | `/user/library` | Reading history |
| POST | `/user/articles/{article}/reading-progress` | Update article reading progress and elapsed seconds |
| GET | `/user/articles/{article}` | Authenticated article reader |
| GET | `/user/articles/{article}/buy-options` | Linked magazine purchase options |
| POST | `/user/articles/{article}/purchase` | Article purchase |
| GET | `/user/magazines`, `/user/magazine-purchases` | Owned magazines and purchases |
| GET | `/user/magazines/{magazineIssue}/access` | Magazine access |
| GET | `/user/magazines/bulk-access` | Bulk access check |
| GET | `/user/magazines/{magazine_issue}/reader` | Authenticated magazine reader |
| POST | `/user/magazines/{magazineIssue}/checkout` | Magazine purchase payment intent |
| POST | `/user/magazines/{magazineIssue}/payment-intent` | Alias for magazine purchase payment intent |
| POST | `/user/magazines/confirm-payment` | Confirm magazine payment |
| GET | `/user/magazines/payment/success` | Magazine payment success handler |

`display_date` is the explicitly entered display date or `null`; do not substitute the issue or publication date when it is missing. Article list responses include access indicators and only expose protected content when the authenticated user has access. The reading progress endpoint requires `progress_percent` (0–100) and `reading_seconds` (0–20) and updates an existing reading-history entry after the article is opened.

## Banners, categories and events

| Method | Path | Purpose |
|---|---|---|
| GET | `/ad-banners` | Advertising banners |
| GET | `/banners`, `/banners/active`, `/banners/{banner}` | Banners |
| GET | `/categories`, `/categories/all`, `/categories/{category}` | Categories |
| GET | `/events`, `/events/search`, `/events/upcoming`, `/events/stats`, `/events/{event}` | Events |

## Apparel

| Method | Path | Purpose |
|---|---|---|
| GET | `/apparel/banners`, `/apparel/categories` | Store discovery |
| GET | `/apparel/products`, `/apparel/products/search`, `/apparel/products/{product}` | Products |
| GET | `/apparel/products/{product}/size-guide` | Size guide |
| GET | `/apparel/categories/{category}/products` | Products by category |
| GET, DELETE | `/apparel/cart` | View or clear cart (authenticated) |
| POST | `/apparel/cart/items` | Add cart item (authenticated) |
| PATCH, DELETE | `/apparel/cart/items/{item}` | Update or remove cart item (authenticated) |
| GET, POST | `/apparel/orders` | List or create orders (authenticated) |
| GET | `/apparel/orders/{order}` | Order details (authenticated) |
| POST | `/apparel/orders/{order}/cancel` | Cancel order (authenticated) |
| POST | `/apparel/orders/{order}/payment-intent` | Start order payment (authenticated) |
| POST | `/apparel/orders/{order}/confirm-payment` | Confirm order payment (authenticated) |
| POST | `/apparel/payments/webhook` | Payment-provider webhook, not a mobile client endpoint |

## Legacy subscription routes

The following routes also exist for older integrations: `GET /user/subscription/upgrades`, `GET /user/subscriptions/{subscription}/upgrade`, `POST /user/subscriptions/{subscription}/upgrade/payment-intent`, `POST /user/subscription-upgrades/{upgrade}/confirm`, `POST /user/trial/{plan}/checkout`, `POST /user/trial/confirm`, `GET /user/trial`, `POST /user/trial/cancel`, `POST /user/trial/{planId}/payment-sheet`, `POST /user/trial/confirm-payment`, `POST /user/subscription/confirm-payment`, `POST /user/payment-methods/setup-intent`, `GET /user/payment-methods`, `POST /user/payment-methods/{paymentMethod}/default`, and `DELETE /user/payment-methods/{paymentMethod}`. They require authentication and do not establish parity with current web subscriptions.
