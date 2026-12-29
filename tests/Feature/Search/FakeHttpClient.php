<?php

declare(strict_types=1);

namespace Tests\Feature\Search;

use BatteryIncludedSdk\Client\HttpClientInterface;
use BatteryIncludedSdk\Exception\NetworkException;
use BatteryIncludedSdk\Service\Response;

/**
 * Answers BatteryIncluded requests by the first registered url fragment they contain and records every request.
 */
final class FakeHttpClient implements HttpClientInterface
{
    /** @var array<int, array{url: string, method: string, data: string}> */
    public array $requests = [];

    /** @var array<string, array<int, Response|NetworkException>> */
    private array $responses = [];

    /**
     * @param array<mixed>|string $body
     */
    public function respond(string $urlFragment, array|string $body, int $status = 200): self
    {
        $this->responses[$urlFragment][] = new Response(is_array($body) ? json_encode($body, JSON_THROW_ON_ERROR) : $body, $status);

        return $this;
    }

    public function fail(string $urlFragment): self
    {
        $this->responses[$urlFragment][] = new NetworkException('Connection timed out');

        return $this;
    }

    public function send(string $url, string $method, array $header, string $data): Response
    {
        $url = urldecode($url);
        $this->requests[] = ['url' => $url, 'method' => $method, 'data' => $data];

        foreach ($this->responses as $urlFragment => $responses) {
            if (!str_contains($url, $urlFragment)) {
                continue;
            }

            $response = count($responses) > 1 ? array_shift($this->responses[$urlFragment]) : $responses[0];

            if ($response instanceof NetworkException) {
                throw $response;
            }

            return $response;
        }

        return new Response('{"message":"Not found"}', 404);
    }
}
