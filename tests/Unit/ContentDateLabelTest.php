<?php

namespace Tests\Unit;

use App\Models\Article;
use App\Models\MagazineIssue;
use Tests\TestCase;

class ContentDateLabelTest extends TestCase
{
    public function test_issue_label_uses_custom_text_then_issue_month(): void
    {
        $issue = new MagazineIssue(['display_date' => 'OCT/NOV 2025', 'issue_date' => '2025-10-01']);
        $this->assertSame('OCT/NOV 2025', $issue->date_label);
        $issue->display_date = null;
        $this->assertSame('Oct 2025', $issue->date_label);
    }

    public function test_article_uses_custom_label_then_issue_then_publication_month(): void
    {
        $article = new Article(['display_date' => 'SPECIAL EDITION', 'published_at' => '2025-12-01']);
        $article->setRelation('issue', new MagazineIssue(['display_date' => 'OCT/NOV 2025']));
        $this->assertSame('SPECIAL EDITION', $article->date_label);
        $article->display_date = null;
        $this->assertSame('OCT/NOV 2025', $article->date_label);
        $article->setRelation('issue', null);
        $this->assertSame('Dec 2025', $article->date_label);
    }
}
