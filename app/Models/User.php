<?php

namespace App\Models;

use Carbon\Carbon;
use Hash;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
//use Laravel\Passport\HasApiTokens;
use \DateTimeInterface;
use App\Models\Article;
use App\Models\ArticlePurchase;
use App\Models\Subscription;

class User extends Authenticatable
{
    use SoftDeletes, Notifiable, HasFactory;

    public $table = 'users';

    protected $hidden = [
        'password',
        'remember_token',
        'trial_billing_consent',
    ];

    protected $casts = ['trial_billing_consent' => 'array'];

    protected $dates = [
        'updated_at',
        'created_at',
        'deleted_at',
        'email_verified_at',
    ];

    protected $fillable = [
        'name',
        'email',
        'stripe_customer_id',
        'region_id',
        'password',
        'created_at',
        'updated_at',
        'deleted_at',
        'remember_token',
        'trial_billing_consent',
        'email_verified_at',
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');

    }

    public function getIsAdminAttribute()
    {
        return $this->roles()->where('roles.id', 1)->exists();

    }

    public function getEmailVerifiedAtAttribute($value)
    {
        return $value ? Carbon::createFromFormat('Y-m-d H:i:s', $value)->format(config('panel.date_format') . ' ' . config('panel.time_format')) : null;

    }

    public function setEmailVerifiedAtAttribute($value)
    {
        $this->attributes['email_verified_at'] = $value ? Carbon::createFromFormat(config('panel.date_format') . ' ' . config('panel.time_format'), $value)->format('Y-m-d H:i:s') : null;

    }

    public function setPasswordAttribute($input)
    {
        if ($input) {
            $this->attributes['password'] = app('hash')->needsRehash($input) ? Hash::make($input) : $input;
        }

    }

    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPassword($token));

    }

    public function roles()
    {
        return $this->belongsToMany(Role::class);

    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function articlePurchases()
    {
        return $this->hasMany(ArticlePurchase::class);
    }

    public function activeSubscription()
    {
        return $this->hasOne(Subscription::class)
            ->ofMany(['id' => 'max'], function ($query) {
                $query->where('status', 'active')
                    ->where('payment_status', 1)
                    ->where('start_date', '<=', now())
                    ->where(function ($query) {
                        $query->whereNull('end_date')
                            ->orWhere('end_date', '>=', now());
                    });
            });
    }

    /** Magazine access granted by a verified recurring trial or paid period. */
    public function activeMagazineEnrollments()
    {
        return $this->hasMany(RecurringEnrollment::class)->where('kind', 'magazine')
            ->where(function ($query) {
                $query->where(function ($existing) {
                    $existing->whereNotNull('stripe_subscription_id')->where(function ($query) {
                $query->where(function ($trial) {
                    $trial->where('status', 'trialing')->where('cancel_requested', false)
                        ->where('trial_ends_at', '>', now());
                })->orWhere(function ($paid) {
                    $paid->whereIn('status', ['active', 'past_due'])
                        ->where('period_ends_at', '>', now());
                })->orWhere(function ($canceled) {
                    $canceled->where('status', 'canceled')->where('cancel_requested', true)
                        ->where('period_ends_at', '>', now());
                });
                    });
                })->orWhere(fn ($prepaid) => $prepaid->where('status', 'prepaid')->where('starts_at', '<=', now())->where('period_ends_at', '>', now())
                    ->whereExists(fn ($payments) => $payments->selectRaw('1')->from('recurring_payments')->whereColumn('recurring_payments.recurring_enrollment_id', 'recurring_enrollments.id')));
            });
    }

    public function hasActiveSubscription(): bool
    {
        return $this->activeSubscription()->exists() || (\Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments') && ($this->activeMagazineEnrollments()->exists() || $this->activeFoundersEnrollments()->exists()));
    }

    public function activeFoundersEnrollments()
    {
        return $this->hasMany(RecurringEnrollment::class)->where('kind', 'founders')
            ->where(function ($query) {
                $query->where(fn ($existing) => $existing->whereNotNull('stripe_subscription_id')->where(function ($states) {
                    $states->where(fn ($trial) => $trial->where('status', 'trialing')->where('cancel_requested', false)->where('trial_ends_at', '>', now()))
                        ->orWhere(fn ($paid) => $paid->whereIn('status', ['active', 'past_due'])->where('period_ends_at', '>', now())
                            ->whereExists(fn ($payments) => $payments->selectRaw('1')->from('recurring_payments')->whereColumn('recurring_payments.recurring_enrollment_id', 'recurring_enrollments.id')))
                        ->orWhere(fn ($canceled) => $canceled->where('status', 'canceled')->where('cancel_requested', true)->where('period_ends_at', '>', now()));
                }))->orWhere(fn ($prepaid) => $prepaid->where('status', 'prepaid')->where('starts_at', '<=', now())->where('period_ends_at', '>', now())
                    ->whereExists(fn ($payments) => $payments->selectRaw('1')->from('recurring_payments')->whereColumn('recurring_payments.recurring_enrollment_id', 'recurring_enrollments.id')));
            });
    }

    public function hasPaidSubscription(): bool
    {
        return $this->subscriptions()->nonTrial()->where('payment_status', 1)->where('amount_paid', '>', 0)->exists()
            || (\Illuminate\Support\Facades\Schema::hasTable('recurring_payments') && RecurringPayment::whereHas('enrollment', fn ($q) => $q->where('user_id', $this->id)->where('kind', 'magazine'))->exists());
    }

    public function hasCurrentPackage(int $planId, string $type): bool
    {
        return $this->subscriptions()->where('plan_id', $planId)
            ->where('delivery_type', $type)->where('status', 'active')->where('payment_status', 1)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->exists() || (\Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments') && $this->activeMagazineEnrollments()->blockingNewCheckout()->where('plan_id', $planId)->where('delivery_type', $type)->exists());
    }

    public function hasActiveDigitalSubscription(): bool
    {
        return $this->subscriptions()->where('status', 'active')->where('payment_status', 1)
            ->where('start_date', '<=', now())
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()))
            ->where('delivery_type', '!=', 'print')->exists() || (\Illuminate\Support\Facades\Schema::hasTable('recurring_enrollments') && ($this->activeMagazineEnrollments()->whereIn('delivery_type', ['digital', 'both'])->exists() || $this->activeFoundersEnrollments()->exists()));
    }

    public function hasPurchasedArticle(Article|int $article): bool
    {
        $articleId = $article instanceof Article ? $article->id : $article;

        return $this->articlePurchases()
            ->where('article_id', $articleId)
            ->where('payment_status', 1)
            ->exists();
    }

    public function canReadMagazine(MagazineIssue $issue): bool
    {
        return MagazineIssue::accessibleTo($this)->whereKey($issue->id)->exists();
    }

    public function canReadArticle(Article $article): bool
    {
        return $this->hasPurchasedArticle($article) || ($article->issue_id ? ($article->issue && $this->canReadMagazine($article->issue)) : $this->hasActiveDigitalSubscription());
    }

    public function region()
    {
        return $this->belongsTo(Region::class, 'region_id');

    }

    public function getRoleNameAttribute()
    {
        return optional($this->roles->first())->title;
    }

}
