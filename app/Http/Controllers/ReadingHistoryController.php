<?php
namespace App\Http\Controllers;
use App\Services\ReadingHistoryService;
use Illuminate\Http\Request;
use App\Models\Article;
use App\Models\ReadingHistory;
use Illuminate\Support\Facades\DB;
class ReadingHistoryController extends Controller
{
    public function index(Request $request, ReadingHistoryService $history)
    {
        return response()->json($history->forUser($request->user()));
    }

    public function updateArticle(Request $request, Article $article)
    {
        abort_unless($article->status === 'published' && $request->user()->canReadArticle($article), 403);
        $data = $request->validate(['progress_percent' => 'required|integer|min:0|max:100', 'reading_seconds' => 'required|integer|min:0|max:20']);
        DB::transaction(function () use ($request, $article, $data) {
            $history = ReadingHistory::where('user_id', $request->user()->id)->where('readable_type', $article->getMorphClass())
                ->where('readable_id', $article->id)->lockForUpdate()->first();
            if (!$history) return;
            $history->progress_percent = max($history->progress_percent ?? 0, $data['progress_percent']);
            $history->reading_seconds = min(4294967295, ($history->reading_seconds ?? 0) + $data['reading_seconds']);
            $history->last_read_at = now();
            $history->save();
        });
        return response()->noContent();
    }
}
