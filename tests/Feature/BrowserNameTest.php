<?php

namespace Tests\Feature;

use App\Support\BrowserName;
use Tests\TestCase;

class BrowserNameTest extends TestCase
{
    public function test_the_browser_of_a_form_entry_is_named_plainly(): void
    {
        $webkit = 'AppleWebKit/537.36 (KHTML, like Gecko)';
        $cases = [
            "Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) $webkit Chrome/150.0.0.0 Safari/537.36" => 'Chrome 150 on macOS',
            "Mozilla/5.0 (Windows NT 10.0; Win64; x64) $webkit Chrome/150.0.0.0 Safari/537.36 Edg/150.0.0.0" => 'Edge 150 on Windows',
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1' => 'Safari 18 on iPhone',
            "Mozilla/5.0 (Linux; Android 10; K) $webkit SamsungBrowser/28.0 Chrome/130.0.0.0 Mobile Safari/537.36" => 'Samsung Internet 28 on Android',
            'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0' => 'Firefox 140 on Linux',
            'curl/8.4.0' => 'curl/8.4.0',
        ];
        foreach ($cases as $agent => $name) {
            $this->assertSame($name, BrowserName::describe($agent), $agent);
        }
        $this->assertNull(BrowserName::describe(null));
    }
}
