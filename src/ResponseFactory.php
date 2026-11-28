<?php
declare(strict_types=1);

namespace ResponseInterop\Impl;

use ResponseInterop\Interface\ResponseStruct;
use ResponseInterop\Interface\ResponseStructFactory;

class ResponseFactory implements ResponseStructFactory
{
    /**
     * @inheritdoc
     * @return Response
     */
    public function newResponse() : ResponseStruct
    {
        return new Response();
    }
}
