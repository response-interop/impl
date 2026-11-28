<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

class ResponseHeadersTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function invalidCookieNames() : array
    {
        return [
            'empty' => [''],
            'equals' => ['a=b'],
            'comma' => ['a,b'],
            'semicolon' => ['a;b'],
            'space' => ['a b'],
            'tab' => ["a\tb"],
            'nul' => ["a\0b"],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidSetCookieHeaderNames() : array
    {
        return [
            'space' => ['a b=1'],
            'comma' => ['a,b=1'],
            'tab' => ["a\tb=1"],
            'vertical tab' => ["a\x0Bb=1"],
            'form feed' => ["a\x0Cb=1"],
        ];
    }

    /**
     * @return array<string, array{array<string, string|true>}>
     */
    public static function mistypedCookieAttributes() : array
    {
        return [
            'flag with a value' => [['secure' => 'no']],
            'flag with a value, mixed case' => [['Secure' => 'no']],
            'non-integer max-age' => [['max-age' => 'abc']],
            'valued attribute as a flag' => [['path' => true]],
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function paddedCookieAttributes() : array
    {
        return [
            'path, both sides' => ['path', ' /x '],
            'domain, leading tab' => ['domain', "\texample.com"],
            'samesite, trailing space' => ['samesite', 'Lax '],
            'only spaces' => ['path', '  '],
        ];
    }

    protected ResponseHeaders $headers;

    protected function setUp() : void
    {
        $this->headers = new ResponseHeaders();
    }

    public function testSetHeaderEtc() : void
    {
        $this->assertFalse($this->headers->hasHeader('foo'));
        $this->assertNull($this->headers->getHeader('foo'));
        $this->headers->setHeader('foo', 'bar');
        $this->assertTrue($this->headers->hasHeader('foo'));
        $this->assertSame('bar', $this->headers->getHeader('foo'));
        $this->assertSame(['foo' => 'bar'], $this->headers->getHeaders());
        $this->headers->unsetHeader('foo');
        $this->assertFalse($this->headers->hasHeader('foo'));
    }

    public function testAddHeaderEtc() : void
    {
        $this->assertFalse($this->headers->hasHeaders());
        $this->headers->addHeader('foo', 'bar');
        $this->headers->addHeader('foo', 'baz');
        $this->assertTrue($this->headers->hasHeaders());
        $this->assertSame(['bar', 'baz'], $this->headers->getHeader('foo'));
        $this->assertSame(['foo' => ['bar', 'baz']], $this->headers->getHeaders());
        $this->headers->unsetHeaders();
        $this->assertFalse($this->headers->hasHeaders());
    }

    // split these up:
    // - set/has/getCookie, replace cookie, unset cookie;
    // - hasCookies, unsetCookies
    public function testSetCookiesViaCookies() : void
    {
        $this->assertFalse($this->headers->hasCookies());
        $this->assertFalse($this->headers->hasCookie('foo'));

        $this->headers
            ->setCookie(
                name: 'foo',
                value: 'bar',
                attributes: ['secure' => true, 'samesite' => 'lax'],
            );

        $this->assertTrue($this->headers->hasCookies());
        $this->assertTrue($this->headers->hasCookie('foo'));

        $expectArray = [
            'name' => 'foo',
            'value' => 'bar',
            'attributes' => ['secure' => true, 'samesite' => 'lax'],
        ];

        $this->assertSame($expectArray, $this->headers->getCookieAsArray('foo'));

        $this->assertSame(
            ['foo' => $expectArray],
            $this->headers->getCookiesAsArrays(),
        );

        $expectString = 'foo=bar; secure; samesite=lax';

        $this->assertSame($expectString, $this->headers->getCookieAsString('foo'));

        $this->assertSame(
            ['foo' => $expectString],
            $this->headers->getCookiesAsStrings(),
        );

        $this->assertSame($expectString, $this->headers->getHeader('set-cookie'));

        $this->assertSame(
            ['set-cookie' => $expectString],
            $this->headers->getHeaders(),
        );

        $this->headers->unsetCookie('foo');
        $this->assertFalse($this->headers->hasCookie('foo'));
    }

    public function testSetCookiesViaHeaders() : void
    {
        $this->assertFalse($this->headers->hasHeaders());
        $this->assertFalse($this->headers->hasHeader('set-cookie'));
        $this->assertFalse($this->headers->hasCookies());
        $this->assertFalse($this->headers->hasCookie('foo'));

        $this->headers->setHeader('set-cookie', 'foo=bar; secure; samesite=lax');

        $this->assertTrue($this->headers->hasCookies());
        $this->assertTrue($this->headers->hasCookie('foo'));

        $expectArray = [
            'name' => 'foo',
            'value' => 'bar',
            'attributes' => ['secure' => true, 'samesite' => 'lax'],
        ];

        $this->assertSame($expectArray, $this->headers->getCookieAsArray('foo'));

        $this->assertSame(
            ['foo' => $expectArray],
            $this->headers->getCookiesAsArrays(),
        );

        $expectString = 'foo=bar; secure; samesite=lax';

        $this->assertSame($expectString, $this->headers->getCookieAsString('foo'));

        $this->assertSame(
            ['foo' => $expectString],
            $this->headers->getCookiesAsStrings(),
        );

        $this->assertSame($expectString, $this->headers->getHeader('set-cookie'));

        $this->assertSame(
            ['set-cookie' => $expectString],
            $this->headers->getHeaders(),
        );

        $this->headers->addHeader('set-cookie', 'bar=baz');

        $this->assertSame(
            ['foo' => $expectString, 'bar' => 'bar=baz'],
            $this->headers->getCookiesAsStrings(),
        );

        $this->assertTrue($this->headers->hasCookie('bar'));
    }

    public function testAddHeaderSetCookieReplacesSameName() : void
    {
        $this->headers->addHeader('set-cookie', 'foo=1');
        $this->headers->addHeader('set-cookie', 'bar=1');
        $this->headers->addHeader('set-cookie', 'foo=2');

        $this->assertSame(
            ['foo' => 'foo=2', 'bar' => 'bar=1'],
            $this->headers->getCookiesAsStrings(),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidCookieNames')]
    public function testSetCookieRejectsInvalidName(string $name) : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setCookie($name, 'x');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSetCookieHeaderNames')]
    public function testSetHeaderRejectsInvalidCookieName(string $value) : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('set-cookie', $value);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidSetCookieHeaderNames')]
    public function testAddHeaderRejectsInvalidCookieName(string $value) : void
    {
        $this->headers->setCookie('keep', '1');

        try {
            $this->headers->addHeader('set-cookie', $value);
            $this->fail('Expected ResponseException.');
        } catch (ResponseException) {
            // expected
        }

        $this->assertSame(
            ['keep' => 'keep=1'],
            $this->headers->getCookiesAsStrings(),
        );
    }

    public function testSetCookieLowercasesAttributeNames() : void
    {
        $this->headers
            ->setCookie(
                'a',
                'x y',
                ['Secure' => true, 'Path' => '/', 'SameSite' => 'Lax'],
            );

        $array = $this->headers->getCookieAsArray('a');
        $string = (string) $this->headers->getCookieAsString('a');

        $this->assertSame(
            [
                'name' => 'a',
                'value' => 'x y',
                'attributes' => [
                    'secure' => true,
                    'path' => '/',
                    'samesite' => 'Lax',
                ],
            ],
            $array,
        );

        $this->assertSame('a=x%20y; secure; path=/; samesite=Lax', $string);

        $this->assertSame(
            $array,
            (new ResponseCookieHelper())->parseResponseCookieString($string),
        );
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('paddedCookieAttributes')]
    public function testSetCookieRejectsPaddedAttributeValue(
        string $name,
        string $value,
    ) : void
    {
        try {
            /** @phpstan-ignore argument.type */
            $this->headers->setCookie('a', '1', [$name => $value]);
            $this->fail('Expected ResponseException.');
        } catch (ResponseException) {
            // expected
        }

        $this->assertFalse($this->headers->hasCookie('a'));
    }

    public function testSetCookieAcceptsInteriorSpaceInAttributeValue() : void
    {
        $this->headers->setCookie('a', '1', ['path' => '/x y']);
        $array = $this->headers->getCookieAsArray('a');

        $this->assertSame(
            $array,
            (new ResponseCookieHelper())
                ->parseResponseCookieString(
                    (string) $this->headers->getCookieAsString('a'),
                ),
        );
    }

    public function testSetHeaderRejectsStatusField() : void
    {
        try {
            $this->headers->setHeader('Status', '404 Not Found');
            $this->fail('Expected ResponseException.');
        } catch (ResponseException) {
            // expected
        }

        $this->assertFalse($this->headers->hasHeader('status'));
    }

    public function testAddHeaderRejectsStatusField() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->addHeader('status', '404 Not Found');
    }

    public function testUnsetHeadersClearsCookies() : void
    {
        $this->headers->setCookie('foo', 'bar');
        $this->headers->setHeader('content-type', 'text/plain');
        $this->assertTrue($this->headers->hasCookies());
        $this->assertTrue($this->headers->hasHeader('content-type'));

        $this->headers->unsetHeaders();

        $this->assertFalse($this->headers->hasCookies());
        $this->assertFalse($this->headers->hasHeader('content-type'));
        $this->assertFalse($this->headers->hasHeader('set-cookie'));
    }

    public function testGetHeadersIncludesCookiesAsStrings() : void
    {
        $this->headers->setCookie('foo', 'bar');
        $this->headers->setCookie('baz', 'qux');

        $headers = $this->headers->getHeaders();
        $this->assertArrayHasKey('set-cookie', $headers);

        $this->assertSame(
            $this->headers->getCookiesAsStrings(),
            $headers['set-cookie'],
        );
    }

    public function testGetHeaderSetCookieReturnsNameKeyedArrayForMultiple() : void
    {
        $this->headers->setCookie('foo', 'bar');
        $this->headers->setCookie('baz', 'qux');

        $this->assertSame(
            $this->headers->getCookiesAsStrings(),
            $this->headers->getHeader('set-cookie'),
        );
    }

    public function testHasHeaderSetCookieReturnsTrueWhenCookiesSet() : void
    {
        $this->assertFalse($this->headers->hasHeader('set-cookie'));
        $this->headers->setCookie('foo', 'bar');
        $this->assertTrue($this->headers->hasHeader('set-cookie'));
    }

    public function testInvalidField() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('has spaces', 'invalid field');
    }

    public function testPseudoHeaderFieldRejected() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader(':status', '200');
    }

    public function testBlankNotAllowed() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('foo', '    ');
    }

    public function testSetHeaderRejectsLineBreak() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('x-a', "one\r\nx-b: two");
    }

    public function testAddHeaderRejectsNul() : void
    {
        $this->headers->setHeader('x-a', 'one');
        $this->expectException(ResponseException::class);
        $this->headers->addHeader('x-a', "two\0three");
    }

    public function testSetCookieHeaderRejectsLineBreak() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('set-cookie', "foo=1\r\nx: y");
    }

    public function testSetCookieRejectsFalseAttribute() : void
    {
        $this->expectException(ResponseException::class);

        /** @phpstan-ignore argument.type */
        $this->headers->setCookie('a', '1', ['secure' => false]);
    }

    public function testSetCookieRejectsInjectedAttributeValue() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setCookie('a', '1', ['path' => '/; domain=evil.example']);
    }

    public function testSetCookieRejectsLineBreakInAttributeValue() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setCookie('a', '1', ['path' => "/\r\nx-b: 2"]);
    }

    public function testSetCookieRejectsInvalidAttributeName() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setCookie('a', '1', ['bad name' => 'x']);
    }

    /**
     * @param array<string, string|true> $attributes
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('mistypedCookieAttributes')]
    public function testSetCookieRejectsMistypedAttribute(array $attributes) : void
    {
        $this->expectException(ResponseException::class);

        /** @phpstan-ignore argument.type */
        $this->headers->setCookie('a', '1', $attributes);
    }

    public function testFieldWithTrailingNewlineRejected() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader("set-cookie\n", 'foo=bar');
    }

    public function testUnsetLastCookieLeavesNoHeader() : void
    {
        $this->headers->setCookie('foo', 'bar');
        $this->headers->unsetCookie('foo');
        $this->assertFalse($this->headers->hasHeaders());
        $this->assertFalse($this->headers->hasHeader('set-cookie'));
        $this->assertNull($this->headers->getHeader('set-cookie'));
        $this->assertSame([], $this->headers->getHeaders());
    }

    public function testSetCookieAcceptsValidAttributes() : void
    {
        $this->headers
            ->setCookie(
                'a',
                '1',
                ['path' => '/', 'secure' => true, 'samesite' => 'Lax'],
            );

        $this->assertSame(
            'a=1; path=/; secure; samesite=Lax',
            $this->headers->getCookieAsString('a'),
        );
    }

    public function testFailedSetCookieHeaderKeepsExistingCookies() : void
    {
        $this->headers->setCookie('keep', '1');

        try {
            $this->headers->setHeader('set-cookie', 'invalid-no-equals');
            $this->fail('Expected ResponseException.');
        } catch (ResponseException) {
            // expected
        }

        $this->assertTrue($this->headers->hasCookie('keep'));
    }

    public function testInvalidCookieString() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('set-cookie', 'invalid-cookie');
    }

    public function testInvalidCookieName() : void
    {
        $this->expectException(ResponseException::class);
        $this->headers->setHeader('set-cookie', '=bar');
    }
}
