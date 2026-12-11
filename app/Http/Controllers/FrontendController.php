<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use Illuminate\Http\Request;

class FrontendController extends Controller
{

    public function home(Request $request)
    {
        $articleSearch = trim((string) $request->query('search', ''));

        $latestIssue = \App\Models\MagazineIssue::where('homepage_section', 'latest')
            ->with('homepageArticle')->orderByDesc('issue_date')->orderByDesc('id')->first();

        $featuredArticles = Article::where('status', 'published')->where('is_featured', true)
            ->where('title', 'not like', '[TEST] %')->with('issue')->latest('published_at')->get();

        $banners = \App\Models\Banner::where('status',1)
            ->latest()
            ->get();

        $pastIssues = \App\Models\MagazineIssue::where('homepage_section', 'past')
            ->with('homepageArticle')
            ->when($articleSearch !== '', function ($query) use ($articleSearch) {
                $query->where(function ($query) use ($articleSearch) {
                    $query->where('title', 'like', "%{$articleSearch}%")
                        ->orWhereHas('homepageArticle', function ($query) use ($articleSearch) {
                            $query->where('title', 'like', "%{$articleSearch}%")
                                ->orWhere('summary', 'like', "%{$articleSearch}%")
                                ->orWhere('content', 'like', "%{$articleSearch}%");
                        });
                });
            })
            ->orderByDesc('issue_date')->orderByDesc('id')
            ->get();

        $events = \App\Models\Event::where('status',1)
            ->latest()
            ->get();

        $adBanners = \App\Models\AdBanner::active()->get();

        return view('frontend.home',
            compact('featuredArticles','latestIssue','pastIssues','banners','events','articleSearch','adBanners')
        );
    }


    // ================= CATEGORY PAGE =================
    public function category(Category $category)
    {
        $category->load('bannerSliders');

        // 🔥 IMPORTANT CHANGE HERE
        $articles = Article::where('status','published')
            ->with('issue')
            ->where(function ($query) use ($category) {
                $query->where('category_id', $category->id)
                    ->orWhereHas('categories', function($q) use ($category){
                        $q->where('categories.id', $category->id);
                    });
            })
            ->orderByIssueTitleDate()
            ->paginate(10);

        return view('frontend.category', compact('category','articles'));
    }


    // ================= ARTICLE DETAILS =================
    public function article(Article $article)
    {
        abort_if($article->status !== 'published', 404);

        $article->load('issue');
        $canReadArticle = (bool) auth()->user()?->canReadArticle($article);
        if ($canReadArticle) app(\App\Services\ReadingHistoryService::class)->record(auth()->user(), $article);

        return view('frontend.article', compact('article', 'canReadArticle'));
    }

    // ================= EVENT DETAILS =================
    public function event($id)
    {
        $event = \App\Models\Event::findOrFail($id);

        return view('frontend.event', compact('event'));
    }

}
