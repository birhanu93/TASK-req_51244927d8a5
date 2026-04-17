<?php

namespace App\Services\Pipeline\Connectors;

use Illuminate\Support\Facades\DB;

/**
 * Pulls rows from an approved internal database (a named connection in
 * config/database.php) using a read-only SELECT query. Bindings are required
 * — no string interpolation into SQL. Rows are streamed via PDO to avoid
 * loading the full result set into memory.
 *
 * Callers must set source=database on DataImports and the connection must be
 * whitelisted in config('ingestion.allowed_db_connections') before use.
 */
class DatabaseConnector implements ConnectorContract
{
    public function __construct(
        private string $connection,
        private string $query,
        private array $bindings = [],
        private ?string $label = null,
    ) {
        $allowed = (array) config('ingestion.allowed_db_connections', []);
        if (!in_array($connection, $allowed, true)) {
            throw new \InvalidArgumentException("DB connection '{$connection}' is not on the ingestion allow-list.");
        }
        if (!preg_match('/^\s*select\s/i', $query)) {
            throw new \InvalidArgumentException('DatabaseConnector only accepts SELECT queries.');
        }
    }

    public function rows(): iterable
    {
        $pdo = DB::connection($this->connection)->getPdo();
        $stmt = $pdo->prepare($this->query);
        $stmt->execute($this->bindings);
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            yield $row;
        }
    }

    public function fingerprint(): string
    {
        return 'db:' . hash('sha256', $this->connection . '|' . $this->query . '|' . json_encode($this->bindings));
    }

    public function origin(): string
    {
        return $this->label ?? ($this->connection . ': ' . substr(preg_replace('/\s+/', ' ', $this->query), 0, 120));
    }

    public function source(): string { return 'database'; }
}
