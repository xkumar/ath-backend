<?php

namespace Tests\Unit;

use App\Support\FrontendUrl;
use PHPUnit\Framework\TestCase;

class FrontendUrlTest extends TestCase
{
    public function test_a_real_address_is_kept(): void
    {
        $this->assertSame('https://www.acethehimalaya.com', FrontendUrl::resolve('https://www.acethehimalaya.com/', 'https://admin.example.com/backend', 'production'));
        $this->assertSame('http://localhost:3000', FrontendUrl::resolve('http://localhost:3000', 'http://localhost:8000', 'local'));
    }

    public function test_on_a_live_server_localhost_or_nothing_becomes_the_main_domain(): void
    {
        $this->assertSame('https://www.acethehimalaya.com', FrontendUrl::resolve('http://localhost:3000', 'https://www.acethehimalaya.com/backend', 'production'));
        $this->assertSame('https://www.acethehimalaya.com', FrontendUrl::resolve(null, 'https://www.acethehimalaya.com/backend', 'production'));
        $this->assertSame('https://www.acethehimalaya.com', FrontendUrl::resolve('', 'https://www.acethehimalaya.com', 'production'));
    }

    public function test_on_a_developer_computer_the_default_is_the_local_site(): void
    {
        $this->assertSame('http://localhost:3000', FrontendUrl::resolve(null, 'http://localhost:8000', 'local'));
        $this->assertSame('http://localhost:3000', FrontendUrl::resolve('', 'http://localhost:8000', 'production'));   // nothing better is known
    }
}
