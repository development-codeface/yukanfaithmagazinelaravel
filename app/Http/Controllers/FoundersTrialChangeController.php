<?php

namespace App\Http\Controllers;

use App\Models\RecurringEnrollment;
use App\Services\FoundersTrialChangeService;
use Illuminate\Http\Request;

class FoundersTrialChangeController extends Controller
{
    public function store(Request $request, RecurringEnrollment $enrollment, FoundersTrialChangeService $service)
    {
        $data = $request->validate(['interval' => 'required|in:month,year', 'consented_amount' => 'required|integer|min:1', 'accept_recurring' => 'required|accepted']);
        $service->start($request->user(), $enrollment, $data['interval'], (int) $data['consented_amount']);
        return redirect()->route('user.subscriptions')->with('success', 'Your trial plan was changed to Founders Circle. The trial end date remains the same.');
    }
}
