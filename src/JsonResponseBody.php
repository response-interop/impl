<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use JsonException;
use ResponseInterop\Interface\ResponseBodyHandler;
use ResponseInterop\Interface\ResponseBodySenderService;
use ResponseInterop\Interface\ResponseStruct;

class JsonResponseBody implements ResponseBodyHandler
{
    public const int DEFAULT_FLAGS = JSON_HEX_TAG
        | JSON_HEX_APOS
        | JSON_HEX_AMP
        | JSON_HEX_QUOT
        | JSON_THROW_ON_ERROR;

    /**
     * The JSON encoded by prepareResponse(), for sendResponseBody() to send.
     */
    protected ?string $encoded = null;

    /**
     * @param ?non-empty-string $type
     * @param mixed[]|object $data
     * @param int<1,max> $depth
     */
    public function __construct(
        public array|object $data,
        public ?string $type = null,
        public ?int $flags = null,
        public ?int $depth = null,
    ) {
    }

    /**
     * @inheritdoc
     */
    public function prepareResponse(ResponseStruct $response) : void
    {
        // Encode now, so that a failure comes before any header is sent.
        $this->encoded = $this->encode();

        $response->headers
            ->setHeader('content-type', $this->type ?? 'application/json');
    }

    /**
     * @inheritdoc
     */
    public function sendResponseBody(ResponseBodySenderService $bodySender) : void
    {
        $encoded = $this->encoded ?? $this->encode();
        $this->encoded = null;
        $bodySender->sendResponseBodyString($encoded);
    }

    /**
     * Encodes the data, throwing a ResponseException in place of a
     * JsonException.
     */
    protected function encode() : string
    {
        try {
            return (string) json_encode(
                $this->data,
                $this->flags ?? static::DEFAULT_FLAGS,
                $this->depth ?? 512,
            );
        } catch (JsonException $e) {
            throw new ResponseException(
                "Could not encode JSON body: {$e->getMessage()}",
                $e->getCode(),
                $e,
            );
        }
    }
}
