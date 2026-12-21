<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MagazineIssueResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canRead = (bool) $request->user()?->canReadMagazine($this->resource);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'display_date' => $this->resource->date_label,
            'description' => $this->description,
            'issue_date' => $this->issue_date,
            'published_at' => $this->published_at,
            'has_reader' => true,
            'has_pdf' => !empty($this->pdf_url),
            'pdf_url' => $canRead ? $this->absoluteAssetUrl($this->pdf_url) : null,
            'price' => $this->price,
            'prices' => $this->resource->prices(),
            'available_types' => array_keys($this->resource->prices()),
            'formats' => collect($this->resource->prices())->map(fn ($price, $type) => [
                'type' => $type, 'label' => ['digital' => 'Digital', 'print' => 'Print', 'both' => 'Digital + Print'][$type], 'price' => $price, 'includes_digital' => $type !== 'print',
                'includes_print' => $type !== 'digital', 'requires_delivery_address' => $type !== 'digital',
            ])->values(),
            'can_read' => $canRead,
            'reader_type' => $this->pdf_url ? 'pdf' : 'article',
            'cover_image' => $this->resource->getAttribute('cover_image')
                ? $this->absoluteAssetUrl($this->resource->getAttribute('cover_image'))
                : ($this->cover_media_id && class_exists(\App\Models\Media::class) && $this->coverMedia?->file_path
                    ? asset($this->coverMedia->file_path) : null),
            'homepage_section' => $this->homepage_section,
            'homepage_article' => $this->whenLoaded('homepageArticle', function () {
                $article = $this->homepageArticle;
                if (!$article || $article->status !== 'published') return null;
                return [
                    'id' => $article->id,
                    'title' => $article->title,
                    'endpoint' => route('api.articles.show', $article->id),
                    'web_url' => route('frontend.article', $article),
                ];
            }),
            'total_articles' => $this->articles_count ?? ($this->relationLoaded('articles') ? $this->articles->count() : $this->articles()->count()),
            'articles' => ArticleResource::collection($this->whenLoaded('articles')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function absoluteAssetUrl(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        return asset(ltrim($path, '/'));
    }
}
