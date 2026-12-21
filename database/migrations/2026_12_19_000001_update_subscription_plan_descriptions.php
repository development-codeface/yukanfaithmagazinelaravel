<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('plans', 'format_content') || !Schema::hasColumn('plans', 'offering_key')) return;

        $plans = DB::table('plans')->whereNotNull('offering_key')->get();
        foreach ($plans as $plan) {
            $annual = $plan->duration_type === 'years' && (int) $plan->duration === 1;
            $monthly = $plan->duration_type === 'months' && (int) $plan->duration === 1;
            if (!$annual && !$monthly) continue;

            $content = json_decode($plan->format_content ?? '{}', true) ?: [];
            if ($plan->digital_price !== null) {
                $benefits = $monthly
                    ? ['Access six new digital issues each year.', 'Explore our complete digital magazine archive.', 'Enjoy author videos, interactive links and exclusive bonus content in selected stories.']
                    : ['Enjoy all the benefits of the monthly digital plan.', 'Enjoy uninterrupted digital access throughout the year.'];
                if ($annual) {
                    $monthlyPlan = $plans->first(fn ($candidate) => $candidate->offering_key === $plan->offering_key
                        && $candidate->duration_type === 'months' && (int) $candidate->duration === 1 && (float) $candidate->digital_price > 0);
                    $annualized = $monthlyPlan ? (float) $monthlyPlan->digital_price * 12 : 0;
                    $saving = $annualized > 0 ? (int) round((1 - (float) $plan->digital_price / $annualized) * 100) : 0;
                    if ($saving > 0) array_splice($benefits, 1, 0, ['Save '.$saving.'% with an annual subscription.']);
                }
                $content['digital']['description'] = '<ul>'.implode('', array_map(fn ($text) => '<li>'.e($text).'</li>', $benefits)).'</ul>';
            }
            if ($plan->both_price !== null) {
                $benefits = $monthly
                    ? ['Six printed magazine issues delivered each year.', 'Unlimited access to digital editions and archives.', 'Author videos, interactive links and exclusive bonus content.', 'Complimentary standard U.S. shipping.', 'Flexible monthly billing.']
                    : ['Six printed magazine issues delivered throughout the year.', 'Unlimited digital access for 12 months.', 'Full access to magazine archives and exclusive multimedia content.', 'Complimentary standard U.S. shipping.', 'Convenient, once-a-year billing.'];
                $content['both']['description'] = '<ul>'.implode('', array_map(fn ($text) => '<li>'.e($text).'</li>', $benefits)).'</ul>';
            }
            DB::table('plans')->where('id', $plan->id)->update(['format_content' => json_encode($content, JSON_UNESCAPED_UNICODE)]);
        }
    }

    // Content edits made after deployment should never be overwritten by a rollback.
    public function down(): void {}
};
