# Subscription flow guide

This guide describes the current application flow as of 20 December 2026. Plans and prices must be active in the administration panel before customers can select them. The live site will reflect changes only after the current application files have been deployed.

## Plans

| Plan | What is included | Billing options |
| --- | --- | --- |
| Digital | Digital magazine and archive access | Monthly or annual |
| Print + Digital | Digital access and print delivery | Monthly or annual |
| Founders Circle | Digital access and support for the magazine's mission | Monthly or annual |

Prices are configured in the administration panel. Print subscription checkout requires a U.S. delivery address.

## First subscription and free trial

1. The customer selects a plan and a billing period, agrees to automatic renewal, and adds a card through Stripe.
2. An eligible new subscriber receives one seven-day trial and digital access during the trial. Print + Digital also requires delivery details.
3. If the customer does not cancel, the **full selected plan price** is charged after seven days. The trial is included in the first billing period.
4. The subscription renews monthly or annually according to the original start date until the customer cancels.

For example, if a monthly trial starts on **15 December**, the first full charge is due on **22 December**, and the next monthly charge is due on **15 January**. An annual plan starting on 15 December renews on 15 December of the following year. This makes the first paid portion of the period shorter than a full month or year.

The free trial is available only once. A returning subscriber who has already used it pays when the new subscription starts.

## Changing plans during an active trial

An eligible trial upgrade requires the customer to accept the new recurring charge and pay the **full new plan price immediately**. After successful payment, the trial ends and the new plan becomes active. Its first billing period is calculated from the **original trial start date**; the customer does not get another trial.

| Current trial | Available upgrades |
| --- | --- |
| Monthly Digital | Any different monthly or annual Digital, Print + Digital, or Founders Circle plan |
| Monthly Print + Digital | Any different monthly or annual Digital, Print + Digital, or Founders Circle plan |
| Monthly Founders Circle | Monthly or annual Digital or Print + Digital, or annual Founders Circle |
| Any annual plan | A different annual plan whose price is higher than the current annual price |

Annual-to-monthly changes are not offered during a trial. Upgrade choices depend on active, configured plans. A new Print + Digital address is required where applicable. A trial upgrade is unavailable within 95 minutes of the trial ending to prevent overlapping charges; the customer can select a plan once the original trial has ended or been canceled.

**Example:** A monthly Digital trial starts on 15 December. On 18 December the customer upgrades to annual Print + Digital and pays the full annual price. The new plan becomes active after payment, and its first annual renewal is based on 15 December of the following year.

## Upgrades after a payment has been made

| Current paid plan | Available change | Payment and start |
| --- | --- | --- |
| Any monthly plan | A different monthly or annual Digital, Print + Digital, or Founders Circle plan | Pay the full new plan price now; the new paid period begins after the current monthly period ends. |
| Any annual plan | A different annual plan with a higher annual price | Pay the quoted prorated difference now; the upgraded plan becomes active after successful payment, with the existing access end date. |

Annual-to-monthly changes and annual changes to a plan with an equal or lower price are not offered as upgrades. To make one of those changes, the customer can cancel renewal and select another plan after the current paid period ends.

For scheduled monthly changes, the account displays the planned change. The old plan's renewal is stopped after the new payment is confirmed. The new plan renews according to the consent given at checkout. Print delivery details are required for Print + Digital. A new scheduled checkout is unavailable within 35 minutes of the current period ending; the customer can select a new plan after that period ends.

If an annual renewal has already been canceled, an eligible prorated annual upgrade is still available, but renewal remains canceled. The upgraded access ends at the current period end, with no automatic renewal.

## Canceling and subscribing again

- **During a trial:** Canceling stops the trial billing. Once the cancellation is confirmed, the customer can choose another available plan immediately. The new plan is charged immediately and starts after successful payment; there is no second trial.
- **After payment:** Canceling stops future renewal. The customer keeps paid access until the current paid period ends and can use the eligible paid-plan upgrade options listed above.
- **After the access period:** The customer can select an available plan again. A previously used trial is not repeated, so checkout charges for the new subscription when it starts.

Cancellation and access depend on the Stripe cancellation completing successfully. A pending checkout or plan change may need to be completed or canceled before another can start.

## Failed payments and payment history

An upgrade or new paid subscription does not become active merely because checkout was opened. The application must confirm a successful payment. If payment fails or checkout is abandoned, the customer should return to their account and review any pending change; do not assume the new plan is active.

Paid access is extended when a successful invoice is recorded. If a renewal fails, the account may show a payment issue, and an unsuccessful payment does not extend the paid period. The customer can review successful charges and receipts under **Billing History**.

## Operational note

Stripe checkout, recurring billing, cancellation, webhook delivery, and the application's scheduled reconciliation must be configured and working on the live server. The rules above describe the application code; they are not a confirmation that every live payment scenario has been tested.
