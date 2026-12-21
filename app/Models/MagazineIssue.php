<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MagazineIssue extends Model
{
    protected $table = 'magazine_issues';

    protected $fillable = [
        'title',
        'display_date',
        'price',
        'digital_price', 'print_price', 'both_price',
        'cover_media_id', 'cover_image', 'homepage_section', 'homepage_article_id',
        'issue_date',
        'description',
        'pdf_url',
        'published_at',
    ];

    protected $casts = ['issue_date' => 'date', 'published_at' => 'datetime', 'digital_price' => 'decimal:2', 'print_price' => 'decimal:2', 'both_price' => 'decimal:2'];

    public function getDateLabelAttribute(): ?string
    {
        return $this->display_date ?: $this->issue_date?->format('M Y');
    }

    public function prices(): array
    {
        return $this->print_price !== null ? ['print' => $this->print_price] : [];
    }

    public function scopeAccessibleTo($query, User $user)
    {
        if ($user->hasActiveDigitalSubscription()) {
            return $query;
        }

        return $query->whereRaw('1 = 0');
    }
    /* ================= Relationships ================= */

    public function purchases() { return $this->hasMany(MagazinePurchase::class); }

    public function homepageArticle() { return $this->belongsTo(Article::class, 'homepage_article_id'); }

    public function scopeHomepageOrder($query)
    {
        return $query->orderByDesc('issue_date')->orderByDesc('id');
    }

    // One issue has many articles
    public function articles()
    {
        return $this->hasMany(Article::class, 'issue_id');
    }

    // Optional: cover image
    public function coverMedia()
    {
        return $this->belongsTo(Media::class, 'cover_media_id');
    }
}
