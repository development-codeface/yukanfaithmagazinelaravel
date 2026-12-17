<?php

namespace App\Services;

use App\Models\RecurringEnrollment;
use App\Models\TrialEnrollment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReturningSubscriberCheckout
{
    public function hasUsedTrial(User $user, ?int $exceptEnrollment = null): bool
    {
        if (RecurringEnrollment::where('user_id', $user->id)->when($exceptEnrollment, fn ($q) => $q->whereKeyNot($exceptEnrollment))
            ->whereNotNull('stripe_subscription_id')->whereNotNull('trial_ends_at')->exists()) return true;

        return Schema::hasTable('trial_enrollments') && TrialEnrollment::where('user_id', $user->id)
            ->whereNotNull('trial_ends_at')->exists();
    }

    public function checkout(RecurringEnrollment $enrollment, User $user, string $metadataKey, string $successUrl, string $cancelUrl): array
    {
        $metadata = [$metadataKey => (string) $enrollment->id, 'user_id' => (string) $user->id];
        $session = app(TrialBillingService::class)->stripe('POST', 'checkout/sessions', [
            'mode' => 'subscription', 'customer_email' => $user->email,
            'payment_method_types' => ['card'], 'success_url' => $successUrl, 'cancel_url' => $cancelUrl,
            'metadata' => $metadata, 'subscription_data' => ['metadata' => $metadata],
            'line_items' => [['quantity' => 1, 'price_data' => [
                'currency' => $enrollment->currency, 'unit_amount' => $enrollment->amount_minor,
                'recurring' => ['interval' => $enrollment->interval],
                'product_data' => ['name' => $enrollment->kind === 'founders' ? 'Founders Circle' : ($enrollment->plan?->name ?? 'Magazine subscription')],
            ]]],
        ], 'returning-'.$enrollment->id.'-'.$enrollment->checkout_attempt);
        $enrollment->update(['stripe_checkout_session_id' => $session['id']]);
        return $session;
    }

    public function confirm(array $session, string $metadataKey, string $kind): RecurringEnrollment
    {
        abort_unless(($session['mode'] ?? '') === 'subscription' && ($session['status'] ?? '') === 'complete'
            && ($session['payment_status'] ?? '') === 'paid', 422, 'Payment is not complete.');
        $id = is_array($session['subscription'] ?? null) ? $session['subscription']['id'] : ($session['subscription'] ?? '');
        abort_unless(str_starts_with($id, 'sub_'), 422);
        $stripe = app(TrialBillingService::class);
        $subscription = $stripe->stripe('GET', 'subscriptions/'.$id);
        $enrollment = DB::transaction(function () use ($session, $metadataKey, $kind, $id, $subscription) {
            $enrollment = RecurringEnrollment::lockForUpdate()->findOrFail($session['metadata'][$metadataKey] ?? null);
            abort_unless($enrollment->kind === $kind && (int) ($session['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && $enrollment->stripe_checkout_session_id === ($session['id'] ?? null)
                && ($subscription['id'] ?? '') === $id
                && (int) ($subscription['metadata'][$metadataKey] ?? 0) === $enrollment->id
                && (int) ($subscription['metadata']['user_id'] ?? 0) === (int) $enrollment->user_id
                && (!$enrollment->stripe_subscription_id || $enrollment->stripe_subscription_id === $id)
                && !$enrollment->cancel_requested && !empty($subscription['current_period_start']), 422);
            if (!$enrollment->stripe_subscription_id) $enrollment->update([
                'stripe_subscription_id' => $id,
                'starts_at' => CarbonImmutable::createFromTimestampUTC($subscription['current_period_start']),
            ]);
            return $enrollment;
        });
        $invoiceId = is_array($subscription['latest_invoice'] ?? null) ? $subscription['latest_invoice']['id'] : ($subscription['latest_invoice'] ?? '');
        abort_unless(str_starts_with($invoiceId, 'in_'), 422);
        $invoice = $stripe->stripe('GET', 'invoices/'.$invoiceId);
        abort_unless(($invoice['status'] ?? '') === 'paid', 422, 'Payment is not complete.');
        if ($kind === 'magazine') app(MagazineRecurringService::class)->recordPaidInvoice($invoice, $subscription);
        else app(FoundersCircleService::class)->recordPaidInvoice($invoice, $subscription);
        return $enrollment->fresh();
    }
}
