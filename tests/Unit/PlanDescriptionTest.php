<?php

namespace Tests\Unit;

use App\Support\PlanDescription;
use PHPUnit\Framework\TestCase;

class PlanDescriptionTest extends TestCase
{
    public function test_editor_formatting_is_preserved_and_unsafe_content_removed(): void
    {
        $html = PlanDescription::render('<ul><li onclick="alert(1)"><strong>Digital access</strong></li></ul><script>alert(1)</script><img src=x onerror=alert(1)>');
        $this->assertStringContainsString('<ul><li><strong>Digital access</strong></li></ul>', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('<img', $html);
    }
}
