<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

class ResponseCookieHelperTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{string, array<string, string|true>}>
     */
    public static function attributesFittedToType() : array
    {
        return [
            'flag with a value' => ['foo=1; secure=yes', ['secure' => true]],
            'flag with an empty value' => [
                'foo=1; httponly=',
                ['httponly' => true],
            ],
            'bare valued attribute' => ['foo=1; path; expires', []],
            'empty valued attribute' => ['foo=1; expires=', ['expires' => '']],
            'non-integer max-age' => ['foo=1; max-age=abc', []],
            'negative max-age' => ['foo=1; max-age=-5', ['max-age' => '-5']],
            'invalid repeat' => [
                'foo=1; max-age=60; max-age=abc',
                ['max-age' => '60'],
            ],
            'integer-like name' => ['foo=1; 123=x', []],
            'bare unknown attribute' => ['foo=1; flavor', ['flavor' => true]],
        ];
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function uncomposableCookies() : array
    {
        return [
            'equals in name' => ['foo=bar', []],
            'attribute injection via name' => ['x=1; Domain=evil.example; y', []],
            'empty name' => ['', []],
            'line break in name' => ["a\nb", []],
            'semicolon in attribute value' => [
                'a',
                ['path' => '/; domain=evil.example'],
            ],
            'invalid attribute name' => ['a', ['bad name' => 'x']],
            'false flag' => ['a', ['secure' => false]],
            'integer value' => ['a', ['max-age' => 0]],
            'null value' => ['a', ['domain' => null]],
        ];
    }

    protected ResponseCookieHelper $helper;

    protected function setUp() : void
    {
        $this->helper = new ResponseCookieHelper();
    }

    public function testParseComposeRoundTrip() : void
    {
        $cookie = [
            'name' => 'session',
            'value' => 'abc123',
            'attributes' => [
                'expires' => 'Wed, 21 Oct 2026 07:28:00 GMT',
                'max-age' => '3600',
                'path' => '/',
                'domain' => 'example.com',
                'secure' => true,
                'httponly' => true,
                'samesite' => 'Lax',
                'partitioned' => true,
            ],
        ];

        $string = $this->helper->composeResponseCookieString($cookie);
        $parsed = $this->helper->parseResponseCookieString($string);
        $this->assertSame($cookie, $parsed);
    }

    public function testParseBooleanFlagAttributes() : void
    {
        $parsed = $this->helper
            ->parseResponseCookieString('foo=bar; secure; httponly; partitioned');

        $this->assertNotNull($parsed);

        $this->assertSame(
            ['secure' => true, 'httponly' => true, 'partitioned' => true],
            $parsed['attributes'],
        );
    }

    public function testParseLowercasesAttributeNames() : void
    {
        $parsed = $this->helper
            ->parseResponseCookieString(
                'foo=bar; Max-Age=3600; SameSite=Strict; Secure',
            );

        $this->assertNotNull($parsed);

        $this->assertSame(
            ['max-age' => '3600', 'samesite' => 'Strict', 'secure' => true],
            $parsed['attributes'],
        );
    }

    public function testParseHandlesAdjacentSemicolons() : void
    {
        $parsed = $this->helper->parseResponseCookieString('foo=bar;; secure');

        $this->assertNotNull($parsed);

        $this->assertSame(['secure' => true], $parsed['attributes']);
    }

    /**
     * @param array<string, string|true> $expect
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('attributesFittedToType')]
    public function testParseFitsAttributesToType(
        string $string,
        array $expect,
    ) : void
    {
        $parsed = $this->helper->parseResponseCookieString($string);
        $this->assertNotNull($parsed);
        $this->assertSame($expect, $parsed['attributes']);
    }

    public function testParseReturnsNullForMissingEquals() : void
    {
        $this->assertNull(
            $this->helper->parseResponseCookieString('no-equals-here'),
        );
    }

    public function testParseReturnsNullForEmptyName() : void
    {
        $this->assertNull($this->helper->parseResponseCookieString('=value'));
    }

    public function testComposeOmitsEqualsForBooleanTrue() : void
    {
        $cookie = [
            'name' => 'foo',
            'value' => 'bar',
            'attributes' => ['secure' => true],
        ];

        $this->assertSame(
            'foo=bar; secure',
            $this->helper->composeResponseCookieString($cookie),
        );
    }

    public function testEncodingRoundTrip() : void
    {
        $cookie = [
            'name' => 'foo',
            'value' => 'has;semi=eq and%percent',
            'attributes' => [],
        ];

        $string = $this->helper->composeResponseCookieString($cookie);
        $parsed = $this->helper->parseResponseCookieString($string);
        $this->assertSame($cookie, $parsed);
    }

    public function testComposeEncodesSpaceAsPercent20() : void
    {
        $cookie = ['name' => 'v', 'value' => 'a b', 'attributes' => []];

        $this->assertSame(
            'v=a%20b',
            $this->helper->composeResponseCookieString($cookie),
        );
    }

    public function testComposeLowercasesAttributeNames() : void
    {
        $cookie = [
            'name' => 'c',
            'value' => '1',
            'attributes' => [
                'HttpOnly' => true,
                'Path' => '/',
                'SameSite' => 'Lax',
            ],
        ];

        $this->assertSame(
            'c=1; httponly; path=/; samesite=Lax',
            $this->helper->composeResponseCookieString($cookie),
        );
    }

    public function testComposeKeepsLastOfAttributeNamesDifferingInCase() : void
    {
        $cookie = [
            'name' => 'b',
            'value' => '1',
            'attributes' => ['Max-Age' => '60', 'max-age' => '0'],
        ];

        $this->assertSame(
            'b=1; max-age=0',
            $this->helper->composeResponseCookieString($cookie),
        );
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('uncomposableCookies')]
    public function testComposeRejects(string $name, array $attributes) : void
    {
        $cookie = ['name' => $name, 'value' => 'v', 'attributes' => $attributes];
        $this->expectException(ResponseException::class);

        /** @phpstan-ignore argument.type */
        $this->helper->composeResponseCookieString($cookie);
    }

    public function testComposeLeavesNameAsIs() : void
    {
        $cookie = ['name' => 'foo[bar]', 'value' => 'x', 'attributes' => []];

        $this->assertSame(
            'foo[bar]=x',
            $this->helper->composeResponseCookieString($cookie),
        );
    }

    public function testParseTrimsOnlySpaceAndTab() : void
    {
        $parsed = $this->helper
            ->parseResponseCookieString("foo= bar\x0B\t; path= /\t");

        $this->assertNotNull($parsed);
        $this->assertSame("bar\x0B", $parsed['value']);
        $this->assertSame(['path' => '/'], $parsed['attributes']);
    }

    public function testParseLeavesNameAsIs() : void
    {
        $parsed = $this->helper->parseResponseCookieString('a%20b=1');
        $this->assertNotNull($parsed);
        $this->assertSame('a%20b', $parsed['name']);
    }

    public function testParseKeepsPlus() : void
    {
        $parsed = $this->helper->parseResponseCookieString('token=abc+def/ghi=');
        $this->assertNotNull($parsed);
        $this->assertSame('abc+def/ghi=', $parsed['value']);
    }
}
