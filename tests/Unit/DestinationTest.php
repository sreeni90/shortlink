<?php

namespace Tests\Unit;

use App\ShortLinks\Alias;
use App\ShortLinks\Destination;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DestinationTest extends TestCase
{
    public static function refused(): array
    {
        return [
            'empty' => [''], 'javascript' => ['javascript:alert(1)'], 'mailto' => ['mailto:a@example.com'],
            'file' => ['file:///etc/passwd'], 'relative' => ['/r/x'], 'scheme-relative' => ['//example.com'],
            'no scheme' => ['example.com/x'], 'credentials' => ['https://a:b@example.com'], 'user only' => ['https://a@example.com'],
            'backslash' => ['https://example.com\\@evil.org'], 'tab' => ["https://exa\tmple.com"], 'newline' => ["https://example.com/\nx"],
            'single label' => ['https://intranet/'], 'numeric tld' => ['https://127.1/'], 'decimal ip' => ['https://2130706433/'],
            'hex ip' => ['https://0x7f.0.0.1/'], 'bad label' => ['https://-x.example.com/'], 'underscore' => ['https://a_b.example.com/'],
            'bad ipv6' => ['https://[::zz]/'], 'own host' => ['https://links.example.test/r/abc'], 'own host other path' => ['https://links.example.test/login'],
            'too long' => ['https://example.com/'.str_repeat('a', 2048)],
        ];
    }

    #[DataProvider('refused')]
    public function test_unsafe_destinations_are_refused(string $url): void
    {
        config(['app.url' => 'https://links.example.test']);
        $this->assertNotNull(Destination::problem($url));
    }

    public function test_ordinary_destinations_are_accepted(): void
    {
        config(['app.url' => 'https://links.example.test']);
        foreach (['https://example.com', 'HTTPS://Example.COM/Menu.pdf?a=1&b=2#x', 'http://192.0.2.1:8080/', 'https://[2001:db8::1]/', 'https://xn--bcher-kva.example/', 'https://bücher.example/', 'https://sub.links.example.test/'] as $url) {
            $this->assertNull(Destination::problem($url), $url);
        }
    }

    public function test_alias_rules(): void
    {
        foreach (['lunch', 'a1b2', 'spring-sale-2026', str_repeat('a', 40)] as $alias) {
            $this->assertTrue(Alias::isValid($alias), $alias);
        }
        foreach (['abc', '-abc', 'abc-', 'ABCD', 'ab_cd', 'ab cd', str_repeat('a', 41), ''] as $alias) {
            $this->assertFalse(Alias::isValid($alias), $alias);
        }
        $this->assertMatchesRegularExpression('/^[a-hj-km-np-z2-9]{7}$/', Alias::random());
    }
}
