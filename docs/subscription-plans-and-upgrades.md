# Subscription plans and upgrades

This guide describes the **current web application code** for Digital, Print + Digital and Founders Circle subscriptions. It is intended for the client, administrators, support staff and developers. It describes the code in this workspace as of 18 December 2026; the live site may behave differently until the relevant files and database migrations are deployed.

The tables below describe the recurring web flows. Older, separate subscription records can follow different rules. The December 18 upgrade changes require deployment and the new database migrations before they are available.

## 1. Plans available

| Plan | Access | Periods | Delivery |
| --- | --- | --- | --- |
| Digital | Digital articles and magazines, including accessible archive content | Monthly or annual | No print delivery |
| Print + Digital | The same digital reading access plus print delivery | Monthly or annual | Delivery address required |
| Founders Circle | Digital access plus support for the publication's mission | Monthly or annual | Does not include print delivery |

Founders Circle is treated as a plan with digital access. For example, when someone changes from Print + Digital to Founders Circle, their print benefit ends when the Founders Circle plan begins.

The amounts are managed in the backend. The following amounts were supplied as examples and **may differ from the amounts currently configured**: Digital $4.99/month or $49/year; Print + Digital $24.17/month or $145/year; Founders Circle $15/month or $149/year. Always check the prices displayed in the admin panel and checkout.

## 2. How an administrator configures the plans

### Digital and Print + Digital

Under **Subscriptions → Plans**, an administrator can add or edit an offering with:

- Plan name and format: Digital or Print + Digital.
- Monthly price and annual price in USD.
- Rich-text description.
- Active or inactive status.

The admin form stores the monthly and annual prices as two linked plan records. An inactive plan is not offered for new purchases. This guide refers to the monthly and annual periods as separate choices of the same offering.

### Founders Circle

In **Plans → Founders Circle Settings**, an administrator can change its monthly price, annual price and active status. Founders Circle is configured separately from the magazine plan form.

When a member signs up, the agreed amount is saved for that enrollment and used to create its Stripe price. Changing a backend price does **not** automatically update the recurring Stripe price of an existing member. Review existing subscriptions separately before promising a price change to them.

## 3. First subscription and the seven-day trial

For an eligible first-time user, the current recurring flow is:

1. Create an account or sign in and choose a plan and monthly or annual period.
2. For Print + Digital, provide the delivery address.
3. Agree to the automatic recurring charges shown on the page.
4. Complete the Stripe card setup. The app stores payment-provider references rather than raw card details.
5. Receive digital access during the seven-day trial. The trial is included in the first billing period.
6. If the user has not canceled, Stripe is set up to charge the **full selected period's price when the trial ends**. Later renewals follow the original signup-date cycle.

### Monthly example

If the trial starts on **15 December**:

| Date | Event |
| --- | --- |
| 15 December | Trial and first monthly period start; card details are collected. |
| 22 December | Trial ends and the full monthly amount is due. |
| 15 January | Next monthly renewal is due, unless renewal was canceled. |

The first paid portion of the month is therefore shorter than a full month; the first charge is still the full monthly price. The same principle applies to Founders Circle.

### Annual example

If an annual trial starts on **15 December 2026**, the full annual price is due on **22 December 2026**, and the next annual renewal is due on **15 December 2027**, unless canceled. Exact dates and times depend on the actual signup time. Month-end dates are handled using calendar dates that do not overflow the month.

### Trial is offered once

The application checks whether the account has previously used a verified recurring or applicable older trial. After a trial has been used, a new subscription is generally charged immediately instead of receiving another seven-day trial. Switching the selected plan during a trial does not start a new trial.

## 4. Plans changed during an unpaid trial

For an eligible upgrade, the member agrees to the new recurring price and pays its **full price immediately** through checkout. Once payment is verified, the original trial is canceled and the new plan starts immediately. Its first billing period is measured from the original trial start, and the next renewal is due at the end of that period. A Print + Digital selection requires a valid delivery address. No second trial is provided.

| Current trial | Available change | What happens |
| --- | --- | --- |
| Monthly Digital | Annual Digital | Pay the full annual price immediately. |
| Monthly Digital | Annual Print + Digital | Pay the full annual price immediately; a print address is required. |
| Monthly Digital | Monthly Print + Digital | Pay the full monthly price immediately; the new monthly price must be higher. |
| Monthly Print + Digital | Annual Print + Digital | Pay the full annual price immediately; the saved print address can be retained. |
| Monthly Digital or Monthly Print + Digital | Monthly or annual Founders Circle | Pay the selected Founders price immediately. Founders gives digital access, not print. |
| Annual Digital | Annual Print + Digital | Pay the full annual price immediately; a print address is required. |

These options require an eligible, uncanceled trial and an active target plan. Upgrades from a Founders Circle trial are not currently offered. A trial upgrade cannot be initiated in the final 95 minutes of the trial because the old billing schedule must be protected while checkout completes. If checkout is abandoned, the dashboard allows the member to resume it or cancel the pending change and restore the original trial. A completed payment can appear as processing while Stripe changes are reconciled. If Stripe or the scheduler remains unavailable until the trial expires, staff may need to reconcile the original subscription in Stripe.

## 5. Changes after the monthly plan has been paid

The application shows only eligible changes. It checks the account, existing subscription, target plan, agreed price and whether a conflicting change is already pending. A paid change must use the supported Stripe setup.

| Current paid plan | Requested plan | Current behavior |
| --- | --- | --- |
| Monthly Print + Digital | Annual Print + Digital, same offering | **Available.** Pay the full annual amount now. The annual plan starts when the current paid monthly period ends. |
| Monthly Digital or Monthly Print + Digital | Monthly Founders Circle | **Available.** Founders Circle starts after the current paid period; its monthly charge is due when it starts, then repeats monthly. |
| Monthly Digital or Monthly Print + Digital | Annual Founders Circle | **Available.** Pay the full annual amount now. Founders starts after the current paid monthly period ends. |
| Monthly Digital | Annual Digital | **Not currently offered** in the recurring plan interface. |
| Monthly Digital | Monthly or annual Print + Digital | **Not currently offered** after payment in the recurring plan interface. These choices may be available during an eligible trial as described above. |
| Annual Digital | Annual Print + Digital | **Available.** Review and pay the prorated price difference for the remaining paid period. The upgrade takes effect after payment and processing, retaining the existing renewal date. A delivery address is required. |
| Other annual recurring plans | Another recurring plan | **No upgrade option currently offered.** Cancel renewal and wait for paid access to end before selecting another plan. |
| Founders Circle, monthly or annual | Another recurring plan | **No upgrade option currently offered.** Cancel renewal and wait for paid access to end before selecting another plan. |

The unavailable paid monthly Digital changes are gaps in the current implementation. The older legacy subscription upgrade code is a separate flow and should not be assumed to provide these recurring upgrades.

### Example: paid Print + Digital monthly to annual

1. The user's monthly Print + Digital period starts on **15 December**, its first payment is collected on **22 December** after the trial, and the paid period ends on **15 January**.
2. On **25 December**, they select annual Print + Digital, consent and complete payment of the full annual price.
3. The existing monthly plan remains in effect through its current paid period. The dashboard shows the annual change as pending, being finalized or scheduled.
4. Once processing is complete, the old monthly renewal is canceled. The paid annual period begins on **15 January** and ends on **15 January of the next year**.
5. Annual renewal is then due at the end of that paid year unless the user cancels it.

No extra trial or proration is applied to this paid change. The app records the annual payment and uses the existing delivery address, or asks for one if it is missing.

### Example: paid monthly plan to Founders Circle

For monthly Founders Circle, the change is scheduled after the existing paid period and the Founders charge is due at the start of the new monthly period. For annual Founders Circle, the user pays the full annual amount immediately and the paid year begins after the existing period. In either case, the existing magazine subscription's renewal is canceled as part of a successfully scheduled change.

When a scheduled **monthly** Founders change is canceled, the previous magazine renewal is **not automatically restarted**. The user keeps their existing paid access until it ends, and can choose another plan afterward.

### Checkout timing and processing

The full-payment annual upgrade checkouts require the current monthly period to have more than approximately **35 minutes** remaining. This provides time for checkout and processing; near the end of the period, the annual upgrade option may not be offered.

If annual payment succeeds but Stripe processing is interrupted, the dashboard can show the change as **being finalized**. Do not treat this state as confirmation that the original renewal has already stopped. The scheduled recovery jobs retry processing. If Stripe remains unavailable through the old renewal date, staff may need to reconcile the subscription and payments with Stripe, including any unexpected renewal charge.

## 6. Cancellation and buying again

### Cancel during the trial

Use **My Subscription → Cancel Plan** before the trial ends. The application requests cancellation of the Stripe trial and ends trial access immediately. The first charge should not be collected after a successfully confirmed cancellation. Verify the displayed status and, if necessary, Stripe when a cancellation cannot be confirmed.

### Cancel after payment

Canceling stops the next renewal; the member keeps their confirmed paid access through the end of the paid period. Canceling a prepaid annual plan's future renewal does not remove the year that has already been paid for. Cancellation of renewal is not described here as an automatic refund.

After access ends, the member can choose another active plan. A returning account that has already used its trial is normally charged immediately and does not receive another seven-day trial. The current application can block another checkout while an existing subscription, cancellation period or pending checkout is still in progress.

## 7. Failed payments and access

- A plan change that requires an immediate payment is not confirmed merely because checkout was opened. Payment must be verified.
- If a renewal or first charge fails, a new paid period is not granted on the basis of the failed charge. Existing confirmed paid access can continue until its recorded end date.
- Payment status and subsequent retry behavior depend on Stripe and the application's reconciliation. Support should check the account, Stripe events and application logs before making any manual correction.
- A user can continue using digital content only while an eligible trial or paid period grants access. Founders Circle includes digital access; its own paid period does not add print delivery.

## 8. What the user can see

On **My Account → My Subscription**, the member can see the current plan, trial or access/renewal date, cancellation controls and eligible plan changes. Pending and scheduled changes are shown when applicable. The page also links to payment history.

**My Library** contains reading history. Purchased Magazines is a separate dashboard tab. The standalone purchase of a printed issue is a separate flow from recurring subscriptions and does not itself provide digital subscription access.

## 9. Operational setup and verification

This section is for the person deploying and operating the application.

1. Deploy the application files and run `php artisan migrate`. The recurring upgrade tables include the migrations dated 17 and 18 December 2026. The prepaid date columns use `DATETIME` for compatibility with the MySQL configuration previously reported.
2. Configure Stripe using the application's environment settings: `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_CURRENCY` and `STRIPE_SUBSCRIPTION_WEBHOOK_SECRET`. Use credentials and a webhook secret from the same Stripe environment; do not place secrets in this document.
3. Configure Stripe to deliver the application's subscription events to `POST /stripe/subscriptions/webhook`. The controller handles checkout completion, subscription updates, invoice payment and failure events among others. Check the code and Stripe dashboard when setting up the endpoint.
4. Run Laravel's scheduler every minute, typically by invoking `php artisan schedule:run` from the server scheduler. The scheduled jobs reconcile recurring subscriptions and interrupted upgrade operations.
5. Verify first-time trial, trial cancellation, trial change, successful charge, failed charge, paid upgrade, transition date and cancellation in **Stripe test mode** before enabling the flow for customers. Check application records and Stripe events together.

The existing admin Subscription List controller reads the older `subscriptions` table; recurring enrollments and payments use separate records. Do not assume the legacy list provides a complete report of the new recurring plans without verifying the deployed admin views and reporting.

## 10. Main implementation references

- Plan setup: `app/Http/Controllers/Admin/PlanController.php` and `app/Http/Controllers/Admin/FoundersCircleSettingController.php`.
- Trial and billing dates: `app/Support/RecurringBillingSchedule.php` and `app/Services/ReturningSubscriberCheckout.php`.
- Recurring plans: `app/Services/MagazineRecurringService.php` and `app/Services/FoundersCircleService.php`.
- Trial changes: `app/Services/PaidTrialUpgradeService.php`.
- Paid changes: `app/Services/AnnualMagazineUpgradeService.php`, `app/Services/PrepaidMagazineChangeService.php`, `app/Services/ScheduledFoundersUpgradeService.php` and `app/Services/PrepaidFoundersChangeService.php`.
- Access and display: `app/Models/User.php`, `app/Http/Controllers/UserDashboardController.php` and `resources/views/partials/account-summary.blade.php`.
- Webhook and recovery: `app/Http/Controllers/TrialBillingController.php` and `routes/console.php`.

The older `docs/stripe-subscription-flow.md` describes a historical one-time-payment flow and should not be used as the guide for these newer recurring web subscriptions.
