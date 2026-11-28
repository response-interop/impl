<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use JsonException;
use ResponseInterop\Interface\ResponseThrowable;

class JsonResponseBodyTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{JsonResponseBody}>
     */
    public static function unencodableBodies() : array
    {
        return [
            'malformed utf-8' => [new JsonResponseBody(['x' => "\xB1"])],
            'nan' => [new JsonResponseBody([NAN])],
            'too deep' => [new JsonResponseBody([[[1]]], depth: 1)],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unencodableBodies')]
    public function testEncodingFailureThrowsBeforeHeaders(
        JsonResponseBody $body,
    ) : void
    {
        $sender = new FakeResponseSender(fopen('php://memory', 'wb+'));
        $response = new Response(body: $body);

        try {
            $sender->sendResponse($response);
            $this->fail('Expected ResponseThrowable.');
        } catch (ResponseThrowable $e) {
            $this->assertInstanceOf(ResponseException::class, $e);
            $this->assertInstanceOf(JsonException::class, $e->getPrevious());
        }

        $this->assertSame([], $sender->headersSent);
        $this->assertFalse($response->headers->hasHeaders());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unencodableBodies')]
    public function testEncodingFailureThrowsWhenSentUnprepared(
        JsonResponseBody $body,
    ) : void
    {
        $sender = new FakeResponseSender(fopen('php://memory', 'wb+'));
        $this->expectException(ResponseException::class);
        $body->sendResponseBody($sender);
    }
}
