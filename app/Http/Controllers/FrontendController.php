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
        if ($articleSearch !== '') return redirect()->route('frontend.article-search', ['search' => $articleSearch]);

        $latestIssue = \App\Models\MagazineIssue::where('homepage_section', 'latest')
            ->with('homepageArticle')->homepageOrder()->first();

        $featuredArticles = Article::where('status', 'published')->where('is_featured', true)
            ->where('title', 'not like', '[TEST] %')->with('issue')->latest('published_at')->get();

        $banners = \App\Models\Banner::where('status',1)
            ->latest()
            ->get();

        $pastIssues = \App\Models\MagazineIssue::where('homepage_section', 'past')
            ->with('homepageArticle')
            ->homepageOrder()
            ->get();

        $events = \App\Models\Event::where('status',1)
            ->latest()
            ->get();

        $adBanners = \App\Models\AdBanner::active()->get();

        return view('frontend.home',
            compact('featuredArticles','latestIssue','pastIssues','banners','events','adBanners')
        );
    }

    public function searchArticles(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:255']);
        $search = trim((string) $request->query('search', ''));
        $articles = Article::query()->where('status', 'published')->with('issue')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")
                        ->orWhere('summary', 'like', "%{$search}%")
                        ->orWhere('content', 'like', "%{$search}%")
                        ->orWhereHas('blocks', fn ($blocks) => $blocks->where('block_data', 'like', "%{$search}%"))
                        ->orWhereHas('category', fn ($category) => $category->where('category_name', 'like', "%{$search}%"))
                        ->orWhereHas('categories', fn ($categories) => $categories->where('category_name', 'like', "%{$search}%"));
                });
            }, fn ($query) => $query->whereRaw('1 = 0'))
            ->orderByDesc('published_at')->orderByDesc('id')->paginate(12)->withQueryString();

        return view('frontend.article-search', compact('search', 'articles'));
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
