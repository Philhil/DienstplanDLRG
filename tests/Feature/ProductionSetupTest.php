<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use hisorange\BrowserDetect\Facade as Browser;
use Tests\TestCase;

class ProductionSetupTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/_test/request', function () {
            return response()->json(['url' => url('/login'), 'ip' => request()->ip()]);
        });
    }

    public function test_health_check_works_without_session()
    {
        $this->get('/up')->assertStatus(200)->assertSee('OK')->assertCookieMissing('laravel_session');
    }

    public function test_forwarded_headers_are_ignored_by_default()
    {
        config(['trustedproxy.proxies' => []]);

        $this->get('/_test/request', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.7'])
            ->assertJson(['url' => 'http://localhost/login', 'ip' => '127.0.0.1']);
    }

    public function test_trusted_proxy_sets_https_and_client_ip_but_not_host()
    {
        config(['trustedproxy.proxies' => '*']);

        $this->get('/_test/request', [
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-For' => '203.0.113.7',
            'X-Forwarded-Host' => 'evil.example',
        ])->assertJson(['url' => 'https://localhost/login', 'ip' => '203.0.113.7']);
    }

    public function test_client_can_not_fake_its_ip_through_the_trusted_proxy()
    {
        config(['trustedproxy.proxies' => '127.0.0.1']);

        //the proxy appends the real address to whatever the client has sent
        $this->get('/_test/request', ['X-Forwarded-For' => '198.51.100.1, 203.0.113.7'])
            ->assertJson(['ip' => '203.0.113.7']);
    }

    /** Classes missing in cache.serializable_classes come back from the cache as broken objects. */
    public function test_mobile_check_works_with_a_result_from_the_cache()
    {
        config(['cache.stores.array.serialize' => true]);
        Cache::forgetDriver('array');
        $agent = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Mobile/15E148 Safari/604.1';

        foreach (['calculated', 'cached'] as $source) {
            Browser::clearResolvedInstances();
            $this->assertTrue(Browser::parse($agent)->isMobile(), $source);
        }
    }
}
