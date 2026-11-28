<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

class ResponseFactoryTest extends \PHPUnit\Framework\TestCase
{
    protected ResponseFactory $responseFactory;

    protected function setUp() : void
    {
        $this->responseFactory = new ResponseFactory();
    }

    public function testNewResponse() : void
    {
        $response = $this->responseFactory->newResponse();
        $this->assertInstanceOf(Response::class, $response);
        $this->assertSame('1.1', $response->httpVersion);
        $this->assertSame(200, $response->statusCode);
        $this->assertFalse($response->headers->hasHeaders());
        $this->assertFalse($response->headers->hasCookies());
        $this->assertSame('', $response->body);
    }

    public function testNewInstanceEveryCall() : void
    {
        $response1 = $this->responseFactory->newResponse();
        $response2 = $this->responseFactory->newResponse();
        $this->assertNotSame($response1, $response2);
    }

    public function testHeadersIndependent() : void
    {
        $response1 = $this->responseFactory->newResponse();
        $response2 = $this->responseFactory->newResponse();
        $this->assertNotSame($response1->headers, $response2->headers);

        $response1->headers->setHeader('foo', 'bar');
        $response1->headers->setCookie('baz', 'dib');
        $this->assertFalse($response2->headers->hasHeaders());
        $this->assertFalse($response2->headers->hasCookies());
    }

    public function testBodyIndependent() : void
    {
        $response1 = $this->responseFactory->newResponse();
        $response2 = $this->responseFactory->newResponse();
        $response1->body = new JsonResponseBody(['foo' => 'bar']);
        $this->assertSame('', $response2->body);
    }
}
