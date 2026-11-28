<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use ResponseInterop\Interface\ResponseBodyHandler;
use ResponseInterop\Interface\ResponseBodySenderService;
use ResponseInterop\Interface\ResponseStruct;
use ResponseInterop\Interface\ResponseTypeAliases;
use RuntimeException;
use SplFileObject;

/**
 * @phpstan-import-type response_header_value_string from ResponseTypeAliases
 */
class FileResponseBody implements ResponseBodyHandler
{
    use SilencedCall;

    /**
     * The size announced in `content-length`, which is how much to send.
     */
    protected ?int $size = null;

    /**
     * @param ?response_header_value_string $type
     * @param ?response_header_value_string $encoding
     * @param ?response_header_value_string $disposition
     * @param ?response_header_value_string $filename
     */
    public function __construct(
        public SplFileObject $file,
        public ?string $type = null,
        public ?string $encoding = null,
        public ?string $disposition = null,
        public ?string $filename = null,
    ) {
    }

    /**
     * @inheritdoc
     */
    public function prepareResponse(ResponseStruct $response) : void
    {
        // Get the size first, so that a failure leaves the response as it was.
        $size = $this->getSize();
        $this->size = $size;

        $response->headers
            ->setHeader('content-type', $this->type ?? 'application/octet-stream');

        $response->headers
            ->setHeader('content-transfer-encoding', $this->encoding ?? 'binary');

        $response->headers
            ->setHeader(
                'content-disposition',
                $this->composeDisposition(
                    $this->disposition ?? 'attachment',
                    $this->filename ?? $this->file->getFilename(),
                ),
            );

        $response->headers->setHeader('content-length', (string) $size);
    }

    /**
     * @inheritdoc
     */
    public function sendResponseBody(ResponseBodySenderService $bodySender) : void
    {
        $path = $this->file->getPathName();
        [$content, $error] = $this->silencedCall(fn () => fopen($path, 'rb'));

        if ($content === false) {
            throw new ResponseException(
                "Could not open file '{$path}' for reading" . $this->reason($error),
            );
        }

        try {
            $sent = $bodySender->sendResponseBodyResource(
                $content,
                length: $this->size,
            );
        } finally {
            fclose($content);
        }

        if ($this->size !== null && $sent < $this->size) {
            throw new ResponseException(
                "File '{$path}' shrank after its size was announced; "
                    . "sent {$sent} of {$this->size} bytes.",
            );
        }
    }

    /**
     * Returns the file size, throwing a ResponseException in place of the
     * RuntimeException that SplFileObject throws when it cannot stat the file.
     */
    protected function getSize() : int
    {
        $previous = null;

        try {
            $size = $this->file->getSize();
        } catch (RuntimeException $e) {
            $size = false;
            $previous = $e;
        }

        if ($size === false) {
            throw new ResponseException(
                "Could not get the size of file '{$this->file->getPathName()}'.",
                previous: $previous,
            );
        }

        return $size;
    }

    /**
     * Composes a content-disposition value as RFC 6266 recommends. The
     * `filename` parameter is not decoded by user agents, so it gets an ASCII
     * fallback, with `_` in place of each other character and of `%`, `"`,
     * and `\`. When the fallback differs from the name, a `filename*`
     * parameter carries the name itself, if it is UTF-8.
     */
    protected function composeDisposition(
        string $disposition,
        string $filename,
    ) : string
    {
        $unsafe = '/[^\x20-\x7E]|["%\\\\]/';

        // Replace by character when the name is UTF-8.
        $fallback = preg_replace($unsafe . 'u', '_', $filename);

        if ($fallback === null) {
            // Not UTF-8, so replace by byte, and leave out `filename*`.
            $fallback = (string) preg_replace($unsafe, '_', $filename);
            return "{$disposition}; filename=\"{$fallback}\"";
        }

        $value = "{$disposition}; filename=\"{$fallback}\"";

        if ($fallback !== $filename) {
            $value .= "; filename*=UTF-8''" . rawurlencode($filename);
        }

        return $value;
    }
}
