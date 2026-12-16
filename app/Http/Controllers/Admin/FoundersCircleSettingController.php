<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FoundersCircleSetting;
use Illuminate\Http\Request;

class FoundersCircleSettingController extends Controller
{
    public function edit()
    {
        return view('admin.plans.founders-circle', ['setting' => FoundersCircleSetting::findOrFail(1)]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'monthly_price' => 'required|numeric|gt:0|max:999999.99|decimal:0,2',
            'annual_price' => 'required|numeric|gt:0|max:999999.99|decimal:0,2',
            'is_active' => 'required|in:0,1',
        ]);
        FoundersCircleSetting::findOrFail(1)->update([
            'monthly_amount_minor' => (int) round((float) $data['monthly_price'] * 100),
            'annual_amount_minor' => (int) round((float) $data['annual_price'] * 100),
            'is_active' => (bool) $data['is_active'],
        ]);
        return redirect()->route('admin.founders-circle.edit')->with('success', 'Founders Circle settings updated. Existing subscriptions keep their agreed price.');
    }
}
