<?php

namespace App\Services\Pipeline\Connectors;

use Illuminate\Support\Facades\Storage;

class CsvConnector implements ConnectorContract
{
    public function __construct(private string $path) {}

    public function rows(): iterable
    {
        $absolute = Storage::path($this->path);
        if (!is_file($absolute)) {
            throw new \RuntimeException("Missing import file: {$this->path}");
        }
        $fh = fopen($absolute, 'r');
        $header = array_map('trim', fgetcsv($fh) ?: []);
        while (($r = fgetcsv($fh)) !== false) {
            if (count($r) < count($header)) $r = array_pad($r, count($header), '');
            yield array_combine($header, array_slice($r, 0, count($header)));
        }
        fclose($fh);
    }

    public function fingerprint(): string
    {
        return 'csv:' . hash_file('sha256', Storage::path($this->path));
    }

    public function origin(): string { return $this->path; }
    public function source(): string { return 'csv'; }
}
