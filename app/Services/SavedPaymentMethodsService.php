<?php

namespace App\Services;

use App\Models\RecurringEnrollment;
use App\Models\User;

class SavedPaymentMethodsService
{
    public function __construct(private TrialBillingService $stripe) {}

    /** Return card details only from Stripe customers linked to this user. */
    public function forUser(User $user, ?RecurringEnrollment $enrollment): array
    {
        $customers = [];
        if ($user->stripe_customer_id) $customers[$user->stripe_customer_id] = null;

        if ($enrollment && $enrollment->stripe_subscription_id) {
            abort_unless((int) $enrollment->user_id === (int) $user->id, 403);
            $subscription = $this->stripe->stripe('GET', 'subscriptions/'.$enrollment->stripe_subscription_id);
            $metadataKey = $enrollment->kind === 'founders' ? 'founders_enrollment_id' : 'magazine_enrollment_id';
            abort_unless(($subscription['id'] ?? '') === $enrollment->stripe_subscription_id
                && (int) ($subscription['metadata']['user_id'] ?? 0) === (int) $user->id
                && (int) ($subscription['metadata'][$metadataKey] ?? 0) === (int) $enrollment->id, 422);
            $customer = is_array($subscription['customer'] ?? null) ? $subscription['customer']['id'] : ($subscription['customer'] ?? null);
            $default = is_array($subscription['default_payment_method'] ?? null)
                ? $subscription['default_payment_method']['id'] : ($subscription['default_payment_method'] ?? null);
            if ($customer) $customers[$customer] = $default;
        }

        $cards = [];
        foreach ($customers as $customerId => $subscriptionDefault) {
            abort_unless(str_starts_with($customerId, 'cus_'), 422);
            $customer = $this->stripe->stripe('GET', 'customers/'.$customerId);
            abort_unless(($customer['id'] ?? '') === $customerId && empty($customer['deleted']), 422);
            $customerDefault = $customer['invoice_settings']['default_payment_method'] ?? null;
            if (is_array($customerDefault)) $customerDefault = $customerDefault['id'];
            $params = ['customer' => $customerId, 'type' => 'card', 'limit' => 100];
            do {
                $page = $this->stripe->stripe('GET', 'payment_methods', $params);
                $methods = $page['data'] ?? [];
                foreach ($methods as $method) {
                    if (($method['customer'] ?? null) !== $customerId || empty($method['card'])) continue;
                    $cards[] = ['brand' => $method['card']['brand'] ?? 'card', 'last4' => $method['card']['last4'] ?? '',
                        'exp_month' => $method['card']['exp_month'] ?? null, 'exp_year' => $method['card']['exp_year'] ?? null,
                        'subscription_default' => $subscriptionDefault && ($method['id'] ?? '') === $subscriptionDefault,
                        'customer_default' => $customerDefault && ($method['id'] ?? '') === $customerDefault];
                }
                $last = end($methods);
                if (!empty($page['has_more'])) {
                    abort_unless($last && !empty($last['id']) && ($params['starting_after'] ?? null) !== $last['id'], 502);
                    $params['starting_after'] = $last['id'];
                }
            } while (!empty($page['has_more']));
        }
        return $cards;
    }
}
