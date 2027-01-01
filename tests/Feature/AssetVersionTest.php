<?php

namespace Tests\Feature;

use App\Assets;
use Tests\TestCase;

class AssetVersionTest extends TestCase
{
    public function test_every_own_css_and_javascript_file_of_a_page_has_the_version_of_the_file()
    {
        $html = $this->get('/login')->assertStatus(200)->getContent();

        preg_match_all('~(?:href|src)="(/?(?:css|js|plugins)/[^"?]+)(?:\?v=(\d+))?"~', $html, $links, PREG_SET_ORDER);
        $this->assertNotEmpty($links);
        foreach ($links as $link) {
            $this->assertSame((string) filemtime(public_path($link[1])), $link[2] ?? null, $link[1]);
        }
    }

    public function test_other_links_stay_as_they_are()
    {
        $template = '<a href="/service"></a><link href="https://example.com/css/a.css"><script src="{{$url}}"></script>';

        $this->assertSame($template, Assets::addVersions($template));
    }
}
