<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Models\ScheduledMembershipChange;
use App\Services\ScheduledFoundersUpgradeService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ScheduledFoundersUpgradeController extends Controller
{
    public function store(Request $request, ScheduledFoundersUpgradeService $service)
    {
        $data = $request->validate(['enrollment_id' => 'required|integer|exists:recurring_enrollments,id', 'interval' => 'required|in:month',
            'consent' => 'required|accepted', 'consented_amount' => 'required|integer|min:1']);
        try {
            $change = $service->start($request->user(), RecurringEnrollment::findOrFail($data['enrollment_id']), (int) $data['consented_amount']);
        } catch (HttpExceptionInterface $exception) {
            if (!in_array($exception->getStatusCode(), [502, 503], true)) throw $exception;
            return redirect()->route('user.subscriptions')->with('error', 'Your plan change is being processed. Please check its status before trying again.');
        }
        return redirect()->route('user.subscriptions')->with('success', 'Founders Circle is scheduled for '.$change->starts_at->format('d M Y').'. Your first Founders Circle payment is due then.')->with('subscription_action', 'upgraded');
    }

    public function cancel(Request $request, ScheduledMembershipChange $change, ScheduledFoundersUpgradeService $service)
    {
        try {
            $service->cancel($request->user(), $change);
        } catch (HttpExceptionInterface $exception) {
            if (!in_array($exception->getStatusCode(), [502, 503], true)) throw $exception;
            return redirect()->route('user.subscriptions')->with('error', 'Your cancellation is pending while we contact the payment provider. Please check its status later.');
        }
        return redirect()->route('user.subscriptions')->with('success', 'The scheduled Founders Circle change was canceled. Your current plan remains available until its paid period ends; its renewal is canceled.')->with('subscription_action', 'canceled');
    }
}
