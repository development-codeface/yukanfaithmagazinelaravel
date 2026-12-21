<?php

namespace Tests\Unit;

use App\Support\VersionedAsset;
use Tests\TestCase;

class VersionedAssetTest extends TestCase
{
    public function test_local_asset_uses_its_modification_time_as_version(): void
    {
        $this->assertSame(asset('css/site-design.css').'?v='.filemtime(public_path('css/site-design.css')), VersionedAsset::url('css/site-design.css'));
        $this->assertSame(asset('css/site-design.css?x=1').'&v='.filemtime(public_path('css/site-design.css')), VersionedAsset::url('css/site-design.css?x=1'));
    }

    public function test_external_and_missing_assets_keep_their_original_urls(): void
    {
        $this->assertSame('https://example.com/image.png', VersionedAsset::url('https://example.com/image.png'));
        $this->assertSame(asset('images/does-not-exist.png'), VersionedAsset::url('images/does-not-exist.png'));
    }
}
