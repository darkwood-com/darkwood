<?php

declare(strict_types=1);

namespace Http\Message;

// Payum discovers php-http/message factories under these legacy contracts.
// PSR-17 has different signatures, so aliases to its interfaces would be invalid.
interface RequestFactory
{
    public function createRequest($method, $uri, array $headers = [], $body = null, $protocolVersion = '1.1');
}

interface ResponseFactory
{
    public function createResponse($statusCode = 200, $reasonPhrase = null, array $headers = [], $body = null, $protocolVersion = '1.1');
}

interface MessageFactory extends RequestFactory, ResponseFactory
{
}

interface StreamFactory
{
    public function createStream($body = null);
}

interface UriFactory
{
    public function createUri($uri);
}
