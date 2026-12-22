<?php

declare(strict_types=1);

namespace NineRadius\Laravel\Tests;

use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/** PSR-18 client answering from a queue (the last response repeats); records requests. */
final class FakeHttp implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var list<ResponseInterface> */
    private array $responses;

    public function __construct(ResponseInterface ...$responses)
    {
        $this->responses = array_values($responses);
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $n = count($this->requests);

        return $this->responses[min($n, count($this->responses)) - 1];
    }

    /** @param array<string, mixed> $body */
    public static function json(int $status, array $body): Response
    {
        return new Response($status, ['Content-Type' => 'application/json', 'ETag' => '"v3"'], (string) json_encode($body));
    }

    public static function problem(int $status, string $code): Response
    {
        return new Response($status, ['Content-Type' => 'application/problem+json', 'X-Request-Id' => 'req_t'], (string) json_encode([
            'type' => 'about:blank', 'title' => $code, 'status' => $status, 'code' => $code, 'request_id' => 'req_t',
        ]));
    }
}
