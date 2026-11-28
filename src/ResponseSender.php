<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use ResponseInterop\Interface\ResponseBodyHandler;
use ResponseInterop\Interface\ResponseBodySenderService;
use ResponseInterop\Interface\ResponseSenderService;
use ResponseInterop\Interface\ResponseStruct;
use Stringable;

class ResponseSender implements ResponseSenderService, ResponseBodySenderService
{
    use SilencedCall;

    /**
     * @var resource
     */
    protected mixed $output;

    /**
     * @param null|false|resource $output
     */
    public function __construct(mixed $output = null)
    {
        $output ??= fopen('php://output', 'wb');

        if (! $this->isStream($output)) {
            throw new ResponseException("Output must be an open stream resource.");
        }

        $this->output = $output;
    }

    /**
     * @inheritdoc
     */
    public function sendResponse(ResponseStruct $response) : void
    {
        // Send the body that was prepared, even if prepareResponse() replaces
        // the response body; a replacement would go out unprepared.
        $body = $response->body;

        if ($body instanceof ResponseBodyHandler) {
            $body->prepareResponse($response);
        }

        foreach ($response->headers->getHeaders() as $field => $values) {
            $replace = $field !== 'set-cookie';

            foreach ((array) $values as $value) {
                $this->sendResponseHeader("{$field}: {$value}", $replace);
                $replace = false;
            }
        }

        // Send the status line last: header() rewrites the status code when
        // it sees `location` (to 302) or `www-authenticate` (to 401).
        $this->sendResponseHeader(
            "HTTP/{$response->httpVersion} {$response->statusCode}",
            statusCode: $response->statusCode,
        );

        if ($body instanceof ResponseBodyHandler) {
            $body->sendResponseBody($this);
        } else {
            $this->sendResponseBodyString($body);
        }
    }

    /**
     * @inheritdoc
     */
    protected function sendResponseHeader(
        string $header,
        bool $replace = true,
        int $statusCode = 0,
    ) : void
    {
        header($header, $replace, $statusCode);
    }

    /**
     * @inheritdoc
     */
    public function sendResponseBodyString(string|Stringable $content) : void
    {
        $this->assertStream($this->output, 'Output');
        $string = (string) $content;

        // fwrite() retries on its own, so a short count means the output
        // stopped accepting data.
        [
            $bytes,
            $error,
        ] = $this->silencedCall(fn () => fwrite($this->output, $string));

        if ($bytes !== strlen($string)) {
            throw new ResponseException(
                "Could not write content string to response resource"
                    . $this->reason($error),
            );
        }
    }

    /**
     * @inheritdoc
     */
    public function sendResponseBodyResource(
        mixed $content,
        ?int $length = null,
        ?int $offset = null,
    ) : int
    {
        $this->assertStream($content, 'Content');
        $this->assertStream($this->output, 'Output');

        if ($length !== null && $length < 0) {
            throw new ResponseException(
                "Length must not be negative, actually {$length}.",
            );
        }

        if ($offset !== null) {
            if ($offset < 0) {
                throw new ResponseException(
                    "Offset must not be negative, actually {$offset}.",
                );
            }

            $this->seek($content, $offset);
        }

        [$bytes, $error] = $this->silencedCall(
            fn () => stream_copy_to_stream($content, $this->output, $length),
        );

        if ($bytes === false) {
            throw new ResponseException(
                "Could not write content resource to response resource"
                    . $this->reason($error),
            );
        }

        return $bytes;
    }

    /**
     * Throws a ResponseException, rather than letting a stream function throw
     * a TypeError, when the resource is closed or is not a stream.
     */
    protected function assertStream(mixed $resource, string $label) : void
    {
        if (! $this->isStream($resource)) {
            throw new ResponseException(
                "{$label} must be an open stream resource.",
            );
        }
    }

    /**
     * @phpstan-assert-if-true resource $resource
     */
    protected function isStream(mixed $resource) : bool
    {
        return is_resource($resource) && get_resource_type($resource) === 'stream';
    }

    /**
     * @param resource $content
     */
    protected function seek(mixed $content, int $offset) : void
    {
        $position = ftell($content);

        if ($position === $offset) {
            return;
        }

        $seekable = stream_get_meta_data($content)['seekable'];

        if ($seekable && fseek($content, $offset) === 0) {
            return;
        }

        if ($position !== false && $position < $offset) {
            $this->skip($content, $offset - $position);
            return;
        }

        throw new ResponseException(
            "Could not seek to {$offset} on content resource.",
        );
    }

    /**
     * Skips forward by reading and discarding, for resources that cannot
     * seek; stops early at the end of the resource.
     *
     * @param resource $content
     */
    protected function skip(mixed $content, int $bytes) : void
    {
        while ($bytes > 0 && ! feof($content)) {
            [
                $chunk,
                $error,
            ] = $this->silencedCall(
                fn () => fread($content, max(1, min($bytes, 8192))),
            );

            if ($chunk === false) {
                throw new ResponseException(
                    "Could not read content resource" . $this->reason($error),
                );
            }

            if ($chunk === '') {
                break;
            }

            $bytes -= strlen($chunk);
        }
    }

    /**
     * @inheritdoc
     */
    public function flushResponse() : void
    {
        // Move PHP's own output buffer down first, so that flush() sends the
        // entire chunk; but only when writing through PHP's output, and only
        // when the topmost buffer can be flushed (ob_flush() raises a notice
        // when there is no buffer, or when it is not flushable).
        if ($this->writesToPhpOutput() && $this->topBufferIsFlushable()) {
            ob_flush();
        }

        flush();
    }

    protected function writesToPhpOutput() : bool
    {
        return is_resource($this->output)
            && (stream_get_meta_data($this->output)['uri'] ?? null)
                === 'php://output';
    }

    protected function topBufferIsFlushable() : bool
    {
        if (ob_get_level() === 0) {
            return false;
        }

        $flags = ob_get_status()['flags'] ?? 0;
        return is_int($flags) && ($flags & PHP_OUTPUT_HANDLER_FLUSHABLE) !== 0;
    }
}
