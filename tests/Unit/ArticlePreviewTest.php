<?php

namespace Tests\Unit;

use App\Support\ArticlePreview;
use PHPUnit\Framework\TestCase;

class ArticlePreviewTest extends TestCase
{
    public function test_preview_preserves_formatting_across_the_forty_percent_boundary(): void
    {
        [$preview, $remaining] = ArticlePreview::split('<p><span style="font-size:36px">Hello world</span></p>');

        $this->assertStringContainsString('style="font-size:36px"', $preview);
        $this->assertStringContainsString('Hell</span>', $preview);
        $this->assertStringContainsString('style="font-size:36px"', $remaining);
        $this->assertStringContainsString('o world</span>', $remaining);
    }

    public function test_images_follow_their_position_in_the_article(): void
    {
        [$preview, $remaining] = ArticlePreview::split('<p>1234</p><figure><img src="/issue.jpg" alt="Issue"></figure><p>567890</p>');

        $this->assertStringNotContainsString('/issue.jpg', $preview);
        $this->assertStringContainsString('/issue.jpg', $remaining);

        [$preview] = ArticlePreview::split('<p>12</p><figure><img src="/issue.jpg" alt="Issue"></figure><p>34567890</p>');
        $this->assertStringContainsString('/issue.jpg', $preview);
    }
}
