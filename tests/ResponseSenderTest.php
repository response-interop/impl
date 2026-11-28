<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use ResponseInterop\Interface\ResponseBodyHandler;
use ResponseInterop\Interface\ResponseBodySenderService;
use ResponseInterop\Interface\ResponseStruct;
use SplFileObject;

class ResponseSenderTest extends \PHPUnit\Framework\TestCase
{
    private FakeResponseSender $responseSender;

    /**
     * @var string[]
     */
    private array $tempFiles = [];

    protected function setUp() : void
    {
        $this->responseSender = new FakeResponseSender(
            output: fopen('php://memory', 'wb+'),
        );
    }

    protected function tearDown() : void
    {
        unset($this->responseSender);

        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        $this->tempFiles = [];
    }

    public function testHttp2Response() : void
    {
        $response = new Response();
        $response->httpVersion = '2';
        $response->statusCode = 404;
        $response->body = "Not found.";
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([['HTTP/2 404', true, 404]]);

        $this->assertBody('Not found.');
    }

    public function testStringResponse() : void
    {
        $response = new Response();
        $response->headers->setHeader('content-type', 'text/plain');
        $response->body = "Hello world!";
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([
            ['content-type: text/plain', true, 0],
            ['HTTP/1.1 200', true, 200],
        ]);

        $this->assertBody('Hello world!');
    }

    public function testStatusLineSentAfterHeaders() : void
    {
        $response = new Response();
        $response->statusCode = 202;
        $response->headers->setHeader('location', '/status/1');
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([
            ['location: /status/1', true, 0],
            ['HTTP/1.1 202', true, 202],
        ]);
    }

    public function testMultipleValuesAndCookies() : void
    {
        $response = new Response();
        $response->headers->setHeader('cache-control', 'no-cache');
        $response->headers->addHeader('cache-control', 'private');
        $response->headers->setCookie('foo', '1');
        $response->headers->setCookie('bar', '2');
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([
            ['cache-control: no-cache', true, 0],
            ['cache-control: private', false, 0],
            ['set-cookie: foo=1', false, 0],
            ['set-cookie: bar=2', false, 0],
            ['HTTP/1.1 200', true, 200],
        ]);
    }

    public function testJsonResponse() : void
    {
        $response = new Response();
        $response->body = new JsonResponseBody(['hello' => 'world']);
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([
            ['content-type: application/json', true, 0],
            ['HTTP/1.1 200', true, 200],
        ]);

        $this->assertBody('{"hello":"world"}');
    }

    public function testFileResponse() : void
    {
        $file = new SplFileObject(__DIR__ . '/hello.txt');
        $response = new Response();
        $response->body = new FileResponseBody($file);
        $this->responseSender->sendResponse($response);

        $this->assertHeaders([
            ['content-type: application/octet-stream', true, 0],
            ['content-transfer-encoding: binary', true, 0],
            ['content-disposition: attachment; filename="hello.txt"', true, 0],
            ['content-length: 14', true, 0],
            ['HTTP/1.1 200', true, 200],
        ]);

        $expect = (string) file_get_contents($file->getPathName());
        $this->assertBody($expect);
    }

    public function testPreparedBodyIsSentNotItsReplacement() : void
    {
        $response = new Response();

        $response->body = new class implements ResponseBodyHandler {
            public function prepareResponse(ResponseStruct $response) : void
            {
                $response->body = new JsonResponseBody(['swapped' => true]);
            }

            public function sendResponseBody(
                ResponseBodySenderService $bodySender,
            ) : void
            {
                $bodySender->sendResponseBodyString('original');
            }
        };

        $this->responseSender->sendResponse($response);
        $this->assertHeaders([['HTTP/1.1 200', true, 200]]);
        $this->assertBody('original');
    }

    public function testConstructorRejectsFalseOutput() : void
    {
        $this->expectException(ResponseException::class);
        new ResponseSender(false);
    }

    public function testConstructorRejectsClosedOutput() : void
    {
        $output = fopen('php://memory', 'wb+');

        if ($output === false) {
            $this->fail('Could not open php://memory.');
        }

        fclose($output);
        $this->expectException(ResponseException::class);
        new ResponseSender($output);
    }

    public function testShortStringWriteThrows() : void
    {
        ShortWriteStream::register();
        $output = fopen(ShortWriteStream::SCHEME . '://4', 'wb');
        $responseSender = new ResponseSender($output);
        $this->expectException(ResponseException::class);
        $responseSender->sendResponseBodyString('abcdefghij');
    }

    public function testStringWriteFailureThrowsDespiteThrowingErrorHandler() : void
    {
        $output = $this->openReadOnlyFile();
        $sender = new ResponseSender($output);

        $this->expectResponseExceptionUnderThrowingHandler(
            fn () => $sender->sendResponseBodyString('abc'),
        );
    }

    public function testResourceWriteFailureThrowsDespiteThrowingErrorHandler() : void
    {
        $output = $this->openReadOnlyFile();
        $sender = new ResponseSender($output);
        $content = fopen('php://memory', 'rb+');
        $this->assertIsResource($content);
        fwrite($content, 'abc');
        rewind($content);

        $this->expectResponseExceptionUnderThrowingHandler(
            fn () => $sender->sendResponseBodyResource($content),
        );
    }

    public function testResourceReadFailureThrowsDespiteThrowingErrorHandler() : void
    {
        $content = fopen($this->makeTempFile(), 'wb');
        $this->assertIsResource($content);

        $this->expectResponseExceptionUnderThrowingHandler(
            fn () => $this->responseSender->sendResponseBodyResource($content),
        );
    }

    #[\PHPUnit\Framework\Attributes\RequiresOperatingSystem('Linux|Darwin')]
    public function testSkipReadFailureThrowsDespiteThrowingErrorHandler() : void
    {
        // A pipe opened for writing can neither seek nor be read.
        $content = popen('cat > /dev/null', 'w');
        $this->assertIsResource($content);

        try {
            $this->expectResponseExceptionUnderThrowingHandler(
                fn ()
                    => $this->responseSender
                        ->sendResponseBodyResource($content, offset: 5),
            );
        } finally {
            pclose($content);
        }
    }

    public function testWriteFailureMessageIncludesPhpReason() : void
    {
        $sender = new ResponseSender($this->openReadOnlyFile());

        try {
            $sender->sendResponseBodyString('abc');
            $this->fail('Expected ResponseException.');
        } catch (ResponseException $e) {
            $this->assertStringContainsString('fwrite()', $e->getMessage());
        }
    }

    public function testErrorHandlerIsRestoredAfterWriteFailure() : void
    {
        $sender = new ResponseSender($this->openReadOnlyFile());
        $mine = fn () : bool => true;
        set_error_handler($mine);

        try {
            try {
                $sender->sendResponseBodyString('abc');
            } catch (ResponseException) {
                // expected
            }

            $current = set_error_handler(fn () : bool => true);
            restore_error_handler();
            $this->assertSame($mine, $current);
        } finally {
            restore_error_handler();
        }
    }

    protected function expectResponseExceptionUnderThrowingHandler(
        callable $call,
    ) : void
    {
        // A handler that turns every warning and notice into an exception,
        // ignoring error_reporting(), and so is not stopped by the `@`
        // operator or by error_reporting(0). One that honors
        // error_reporting(), as framework handlers do, is the easier case.
        $reporting = error_reporting(E_ALL);

        set_error_handler(
            function (int $errno, string $errstr) : bool {
                throw new \ErrorException($errstr, 0, $errno);
            },
        );

        try {
            $call();
            $this->fail('Expected ResponseException.');
        } catch (ResponseException) {
            $this->addToAssertionCount(1);
        } finally {
            restore_error_handler();
            error_reporting($reporting);
        }
    }

    /**
     * @return resource
     */
    protected function openReadOnlyFile() : mixed
    {
        $resource = fopen($this->makeTempFile(), 'rb');
        $this->assertIsResource($resource);
        return $resource;
    }

    protected function makeTempFile() : string
    {
        $path = tempnam(sys_get_temp_dir(), 'response-interop-');
        $this->assertIsString($path);
        file_put_contents($path, 'abc');
        $this->tempFiles[] = $path;
        return $path;
    }

    public function testNegativeLengthThrows() : void
    {
        $resource = fopen('php://memory', 'rb+');

        if ($resource === false) {
            $this->fail('Could not open php://memory.');
        }

        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource($resource, length: -1);
    }

    public function testClosedResourceThrows() : void
    {
        $resource = fopen('php://memory', 'rb+');

        if ($resource === false) {
            $this->fail('Could not open php://memory.');
        }

        fclose($resource);
        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource($resource);
    }

    public function testNonStreamResourceThrows() : void
    {
        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource(stream_context_create());
    }

    public function testFlushResponseFlushesOutputBuffer() : void
    {
        // PHPUnit's own output buffer sits below the one opened here.
        $sender = new ResponseSender(fopen('php://output', 'wb'));
        $this->expectOutputString('chunk');
        ob_start();
        echo 'chunk';
        $sender->flushResponse();
        $left = ob_get_contents();
        ob_end_clean();
        $this->assertSame('', $left);
    }

    public function testFlushResponseLeavesBuffersAloneForOtherOutput() : void
    {
        // This sender writes to php://memory, not through PHP's output.
        ob_start();
        echo 'chunk';
        $this->responseSender->flushResponse();
        $left = ob_get_contents();
        ob_end_clean();
        $this->assertSame('chunk', $left);
    }

    public function testFlushResponseSkipsUnflushableBuffer() : void
    {
        $sender = new ResponseSender(fopen('php://output', 'wb'));
        $errors = [];

        set_error_handler(function (
            int $errno,
            string $errstr,
        ) use (&$errors) : bool {
            $errors[] = $errstr;

            return true;
        });

        ob_start(
            null,
            0,
            PHP_OUTPUT_HANDLER_CLEANABLE | PHP_OUTPUT_HANDLER_REMOVABLE,
        );

        echo 'chunk';
        $sender->flushResponse();
        $left = ob_get_contents();
        ob_end_clean();
        restore_error_handler();

        $this->assertSame([], $errors);
        $this->assertSame('chunk', $left);
    }

    public function testClosedOutputThrows() : void
    {
        $content = fopen('php://memory', 'rb+');

        if ($content === false) {
            $this->fail('Could not open php://memory.');
        }

        fclose($this->responseSender->output);

        try {
            $this->responseSender->sendResponseBodyString('x');
            $this->fail('Expected ResponseException for the string.');
        } catch (ResponseException) {
            // expected
        }

        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource($content);
    }

    public function testNegativeOffsetThrows() : void
    {
        $resource = fopen('php://memory', 'rb+');

        if ($resource === false) {
            $this->fail('Could not open php://memory.');
        }

        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource($resource, offset: -1);
    }

    public function testZeroLengthSendsNothing() : void
    {
        $resource = fopen('php://memory', 'rb+');

        if ($resource === false) {
            $this->fail('Could not open php://memory.');
        }

        fwrite($resource, 'HELLO WORLD');
        rewind($resource);

        $bytes = $this->responseSender
            ->sendResponseBodyResource($resource, length: 0);

        $this->assertSame(0, $bytes);
        $this->assertBody('');
    }

    public function testOffsetAndLengthSendPartial() : void
    {
        $resource = fopen('php://memory', 'rb+');

        if ($resource === false) {
            $this->fail('Could not open php://memory.');
        }

        fwrite($resource, 'HELLO WORLD');
        rewind($resource);

        $bytes = $this->responseSender
            ->sendResponseBodyResource($resource, length: 5, offset: 6);

        $this->assertSame(5, $bytes);
        $this->assertBody('WORLD');
    }

    public function testNonSeekableOffsetAtCurrentPosition() : void
    {
        $resource = $this->openNonSeekable('abcdef');

        $bytes = $this->responseSender
            ->sendResponseBodyResource($resource, offset: 0);

        $this->assertSame(6, $bytes);
        $this->assertBody('abcdef');
    }

    public function testNonSeekableOffsetAheadSkipsForward() : void
    {
        $resource = $this->openNonSeekable('abcdef');

        $bytes = $this->responseSender
            ->sendResponseBodyResource($resource, offset: 4);

        $this->assertSame(2, $bytes);
        $this->assertBody('ef');
    }

    public function testNonSeekableOffsetBehindThrows() : void
    {
        $resource = $this->openNonSeekable('abcdef');
        fread($resource, 4);

        $this->expectException(ResponseException::class);
        $this->responseSender->sendResponseBodyResource($resource, offset: 1);
    }

    public function testNonSeekableOffsetPastEndSendsNothing() : void
    {
        $resource = $this->openNonSeekable('abcdef');

        $bytes = $this->responseSender
            ->sendResponseBodyResource($resource, offset: 100);

        $this->assertSame(0, $bytes);
        $this->assertBody('');
    }

    /**
     * @return resource
     */
    protected function openNonSeekable(string $data) : mixed
    {
        NonSeekableStream::register();
        $resource = fopen(NonSeekableStream::SCHEME . '://' . $data, 'rb');

        if ($resource === false) {
            $this->fail('Could not open non-seekable stream.');
        }

        return $resource;
    }

    /**
     * @param mixed[] $expect
     */
    protected function assertHeaders(array $expect) : void
    {
        $this->assertSame($this->responseSender->headersSent, $expect);
    }

    protected function assertBody(string $expect) : void
    {
        $output = $this->responseSender->output;
        rewind($output);
        $actual = (string) stream_get_contents($output);
        $this->assertSame($expect, $actual);
    }
}
