<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use RuntimeException;
use SplFileObject;

class FileResponseBodyTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function dispositions() : array
    {
        return [
            'plain' => ['plain.txt', 'attachment; filename="plain.txt"'],
            'space' => ['my report.txt', 'attachment; filename="my report.txt"'],
            'non-ascii' => [
                'my report ü.txt',
                'attachment; filename="my report _.txt"; '
                    . "filename*=UTF-8''my%20report%20%C3%BC.txt",
            ],
            'percent, quote, backslash' => [
                'a "b" 100%\\c.txt',
                'attachment; filename="a _b_ 100__c.txt"; '
                    . "filename*=UTF-8''a%20%22b%22%20100%25%5Cc.txt",
            ],
            'control characters' => [
                "a\r\n\tb.txt",
                'attachment; filename="a___b.txt"; '
                    . "filename*=UTF-8''a%0D%0A%09b.txt",
            ],
            'not utf-8' => ["caf\xE9.txt", 'attachment; filename="caf_.txt"'],
        ];
    }

    /**
     * @var string[]
     */
    private array $tempFiles = [];

    #[\PHPUnit\Framework\Attributes\DataProvider('dispositions')]
    public function testDisposition(string $filename, string $expect) : void
    {
        $file = new SplFileObject(__DIR__ . '/hello.txt');
        $body = new FileResponseBody($file, filename: $filename);
        $response = new Response();
        $body->prepareResponse($response);

        $this->assertSame(
            $expect,
            $response->headers->getHeader('content-disposition'),
        );
    }

    public function testDefaultDispositionIsNotPercentEncoded() : void
    {
        $dir = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'response-interop-'
            . bin2hex(random_bytes(4));

        $path = $dir . DIRECTORY_SEPARATOR . 'my report ü.txt';
        mkdir($dir);
        file_put_contents($path, 'hello');

        try {
            $response = new Response();

            (new FileResponseBody(new SplFileObject($path)))
                ->prepareResponse($response);

            $this->assertSame(
                'attachment; filename="my report _.txt"; '
                    . "filename*=UTF-8''my%20report%20%C3%BC.txt",
                $response->headers->getHeader('content-disposition'),
            );
        } finally {
            unlink($path);
            rmdir($dir);
        }
    }

    public function testUnknownSizeThrows() : void
    {
        // php://memory cannot be stat'ed, so its size is unknown.
        $body = new FileResponseBody(new SplFileObject('php://memory', 'wb+'));
        $response = new Response();

        try {
            $body->prepareResponse($response);
            $this->fail('Expected ResponseException.');
        } catch (ResponseException $e) {
            $this->assertInstanceOf(RuntimeException::class, $e->getPrevious());
        }

        $this->assertFalse($response->headers->hasHeaders());
    }

    public function testGrownFileSendsOnlyAnnouncedLength() : void
    {
        $path = $this->makeTempFile('ABC');
        $body = new FileResponseBody(new SplFileObject($path));
        $response = new Response();
        $body->prepareResponse($response);
        $this->assertSame('3', $response->headers->getHeader('content-length'));

        file_put_contents($path, 'ABCDEFGH');
        $output = fopen('php://memory', 'wb+');
        $this->assertIsResource($output);
        $body->sendResponseBody(new FakeResponseSender($output));
        rewind($output);

        $this->assertSame('ABC', stream_get_contents($output));
    }

    public function testShrunkFileThrows() : void
    {
        $path = $this->makeTempFile('ABCDEFGH');
        $body = new FileResponseBody(new SplFileObject($path));
        $response = new Response();
        $body->prepareResponse($response);
        $this->assertSame('8', $response->headers->getHeader('content-length'));

        file_put_contents($path, 'ABC');
        $output = fopen('php://memory', 'wb+');
        $this->assertIsResource($output);

        $this->expectException(ResponseException::class);
        $body->sendResponseBody(new FakeResponseSender($output));
    }

    public function testUnchangedFileSendsWholeFile() : void
    {
        $path = $this->makeTempFile('ABCDEFGH');
        $body = new FileResponseBody(new SplFileObject($path));
        $body->prepareResponse(new Response());
        $output = fopen('php://memory', 'wb+');
        $this->assertIsResource($output);
        $body->sendResponseBody(new FakeResponseSender($output));
        rewind($output);

        $this->assertSame('ABCDEFGH', stream_get_contents($output));
    }

    public function testUnpreparedBodySendsWholeFile() : void
    {
        $path = $this->makeTempFile('ABCDEFGH');
        $body = new FileResponseBody(new SplFileObject($path));
        $output = fopen('php://memory', 'wb+');
        $this->assertIsResource($output);
        $body->sendResponseBody(new FakeResponseSender($output));
        rewind($output);

        $this->assertSame('ABCDEFGH', stream_get_contents($output));
    }

    protected function makeTempFile(string $contents) : string
    {
        $path = tempnam(sys_get_temp_dir(), 'response-interop-');
        $this->assertIsString($path);
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;
        return $path;
    }

    protected function tearDown() : void
    {
        foreach ($this->tempFiles as $path) {
            @unlink($path);
        }

        $this->tempFiles = [];
    }

    public function testUnopenableFileThrows() : void
    {
        // Stands in for a file removed after the response was prepared.
        $file = new class (__DIR__ . '/hello.txt') extends SplFileObject {
            public function getPathname() : string
            {
                return __DIR__ . '/no-such-file.txt';
            }
        };

        $body = new FileResponseBody($file);
        $sender = new FakeResponseSender(fopen('php://memory', 'wb+'));
        $this->expectException(ResponseException::class);
        $body->sendResponseBody($sender);
    }

    public function testUnopenableFileThrowsDespiteThrowingErrorHandler() : void
    {
        $file = new class (__DIR__ . '/hello.txt') extends SplFileObject {
            public function getPathname() : string
            {
                return __DIR__ . '/no-such-file.txt';
            }
        };

        $body = new FileResponseBody($file);
        $sender = new FakeResponseSender(fopen('php://memory', 'wb+'));

        // A handler that ignores error_reporting(), and so is not stopped by
        // the `@` operator or by error_reporting(0).
        set_error_handler(
            function (int $errno, string $errstr) : bool {
                throw new \ErrorException($errstr, 0, $errno);
            },
        );

        try {
            $body->sendResponseBody($sender);
            $this->fail('Expected ResponseException.');
        } catch (ResponseException $e) {
            $this->assertStringContainsString('fopen(', $e->getMessage());
        } finally {
            restore_error_handler();
        }
    }
}
