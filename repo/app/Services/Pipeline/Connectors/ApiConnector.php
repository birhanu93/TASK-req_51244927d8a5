<?php

namespace App\Services\Pipeline\Connectors;

use Illuminate\Support\Facades\Http;

/**
 * Pulls rows from an approved internal JSON API. Endpoints must be listed in
 * config('ingestion.allowed_api_hosts'); outbound traffic to anything else is
 * rejected to prevent accidental exfiltration or unauthorised third-party
 * sourcing. Supports simple pagination via a configurable cursor key.
 */
class ApiConnector implements ConnectorContract
{
    public function __construct(
        private string $endpoint,
        private array $query = [],
        private array $headers = [],
        private string $rowsPath = 'data',
        private ?string $nextCursorPath = null,
        private string $cursorParam = 'cursor',
        private int $pageLimit = 50,
    ) {
        $host = parse_url($endpoint, PHP_URL_HOST) ?: '';
        $allowed = (array) config('ingestion.allowed_api_hosts', []);
        if (!in_array($host, $allowed, true)) {
            throw new \InvalidArgumentException("API host '{$host}' is not on the ingestion allow-list.");
        }
    }

    public function rows(): iterable
    {
        $cursor = null;
        $pages = 0;
        do {
            $params = $this->query;
            if ($cursor !== null) $params[$this->cursorParam] = $cursor;

            $resp = Http::withHeaders($this->headers)
                ->timeout(15)
                ->retry(2, 200)
                ->acceptJson()
                ->get($this->endpoint, $params)
                ->throw();

            $body = $resp->json();
            $batch = data_get($body, $this->rowsPath, []);
            if (!is_array($batch)) break;
            foreach ($batch as $row) {
                if (is_array($row)) yield $row;
            }
            $cursor = $this->nextCursorPath ? data_get($body, $this->nextCursorPath) : null;
            $pages++;
        } while ($cursor !== null && $pages < $this->pageLimit);
    }

    public function fingerprint(): string
    {
        return 'api:' . hash('sha256', $this->endpoint . '|' . json_encode($this->query));
    }

    public function origin(): string { return $this->endpoint; }
    public function source(): string { return 'api'; }
}
