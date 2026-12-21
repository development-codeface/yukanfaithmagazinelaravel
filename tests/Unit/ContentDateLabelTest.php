<?php

namespace Tests\Unit;

use App\Models\Article;
use App\Models\MagazineIssue;
use Tests\TestCase;

class ContentDateLabelTest extends TestCase
{
    public function test_issue_label_only_uses_display_date(): void
    {
        $issue = new MagazineIssue(['display_date' => 'OCT/NOV 2025', 'issue_date' => '2025-10-01']);
        $this->assertSame('OCT/NOV 2025', $issue->date_label);
        $issue->display_date = null;
        $this->assertNull($issue->date_label);
        $issue->display_date = '   ';
        $this->assertNull($issue->date_label);
    }

    public function test_article_label_only_uses_its_own_display_date(): void
    {
        $article = new Article(['display_date' => 'SPECIAL EDITION', 'published_at' => '2025-12-01']);
        $article->setRelation('issue', new MagazineIssue(['display_date' => 'OCT/NOV 2025']));
        $this->assertSame('SPECIAL EDITION', $article->date_label);
        $article->display_date = null;
        $this->assertNull($article->date_label);
        $article->setRelation('issue', null);
        $this->assertNull($article->date_label);
    }
}
