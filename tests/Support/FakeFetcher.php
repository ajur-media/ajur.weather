<?php

namespace Tests\Support;

use AJUR\OpenWeatherMap\Fetcher\FetcherInterface;

final class FakeFetcher implements FetcherInterface
{
    public function __construct(private string $response)
    {
    }

    public function fetch($url)
    {
        return $this->response;
    }
}
