<?php

namespace App\Console\Commands;

use App\Models\DataImport;
use Illuminate\Console\Command;

class PurgeExpiredImports extends Command
{
    protected $signature = 'imports:purge';
    protected $description = 'Purge import data versions past their 18-month retention window';

    public function handle(): int
    {
        $cutoff = now();
        $expired = DataImport::where('retained_until', '<', $cutoff)->get();
        foreach ($expired as $imp) {
            $imp->records()->delete();
            $imp->delete();
        }
        $this->info("Purged {$expired->count()} expired import version(s)");
        return self::SUCCESS;
    }
}
