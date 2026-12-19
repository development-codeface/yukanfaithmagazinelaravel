<?php
namespace App\Services;
use App\Models\{Article, MagazineIssue, ReadingHistory, User};
use Illuminate\Database\Eloquent\Model;
class ReadingHistoryService
{
    public function record(User $user, Model $item): void
    {
        $allowed = $item instanceof Article
            ? $item->status === 'published' && $user->canReadArticle($item)
            : $item instanceof MagazineIssue && $user->canReadMagazine($item);
        if (!$allowed) return;
        ReadingHistory::updateOrCreate([
            'user_id' => $user->id, 'readable_type' => $item->getMorphClass(), 'readable_id' => $item->id,
        ], ['last_read_at' => now()]);
    }
    public function forUser(User $user)
    {
        return ReadingHistory::where('user_id', $user->id)->where(function ($query) {
            $query->whereHasMorph('readable', [Article::class], fn ($article) => $article->where('status', 'published'))
                ->orWhereHasMorph('readable', [MagazineIssue::class]);
        })->with('readable')->orderByDesc('last_read_at')->orderByDesc('id')
            ->paginate(12, ['*'], 'library_page')->withQueryString()->through(function ($history) use ($user) {
                $item = $history->readable;
                $article = $item instanceof Article;
                $canRead = $article ? $user->canReadArticle($item) : $user->canReadMagazine($item);
                return [
                    'id' => $item->id, 'type' => $article ? 'article' : 'magazine', 'title' => $item->title, 'date_label' => $item->date_label,
                    'image_url' => ($path = $article ? ($item->article_featured_image_url ?: $item->featured_image_url) : $item->cover_image) ? asset($path) : null,
                    'last_read_at' => $history->last_read_at->toIso8601String(), 'can_read' => $canRead,
                    'progress_percent' => $article ? $history->progress_percent : null,
                    'reading_seconds' => $article ? ($history->reading_seconds ?? 0) : null,
                    'url' => $canRead ? ($article ? route('user.article', $item) : route('user.magazine.reader', $item)) : route('user.subscriptions'),
                ];
            });
    }
}
