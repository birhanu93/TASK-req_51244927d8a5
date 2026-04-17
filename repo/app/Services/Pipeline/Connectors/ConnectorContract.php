<?php

namespace App\Services\Pipeline\Connectors;

/**
 * A connector yields associative-array rows to the ImportProcessor. The
 * processor remains agnostic to the ingestion source, preserving dedup,
 * imputation, versioning, and retention semantics for every kind of
 * connector.
 */
interface ConnectorContract
{
    /** @return iterable<int, array<string, mixed>> */
    public function rows(): iterable;

    /**
     * Stable identifier used to dedup import runs. For CSVs this is a file
     * hash; for DB/API connectors it is the query/endpoint plus a window hash.
     */
    public function fingerprint(): string;

    /** Human-readable origin string stored on the DataImport row. */
    public function origin(): string;

    /** Source type stored on the DataImport row: csv | database | api */
    public function source(): string;
}
