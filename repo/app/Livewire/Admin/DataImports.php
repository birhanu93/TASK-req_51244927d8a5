<?php

namespace App\Livewire\Admin;

use App\Jobs\ImportDataJob;
use App\Models\DataImport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class DataImports extends Component
{
    use WithFileUploads;

    public $csv;
    public string $source = 'csv';

    public function mount() { $this->authorize('access-admin'); }

    public function submit()
    {
        $this->validate([
            'csv' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $path = $this->csv->store('imports', 'local');
        $fingerprint = hash_file('sha256', storage_path('app/private/' . $path)) ?: hash_file('sha256', Storage::path($path));

        $existing = DataImport::where('fingerprint', $fingerprint)->first();
        if ($existing) {
            session()->flash('status', 'This file is identical to an earlier import (version ' . $existing->version_tag . ').');
            return;
        }

        $import = DataImport::create([
            'user_id' => Auth::id(),
            'source' => $this->source,
            'origin' => $this->csv->getClientOriginalName(),
            'fingerprint' => $fingerprint,
            'status' => 'pending',
            'version_tag' => 'v-' . now()->format('YmdHis'),
            'retained_until' => now()->addMonths(18),
        ]);

        ImportDataJob::dispatch($import->id, ['type' => 'csv', 'path' => $path]);
        session()->flash('status', 'Import queued (version ' . $import->version_tag . ').');
    }

    public function render()
    {
        return view('livewire.admin.data-imports', [
            'imports' => DataImport::orderByDesc('id')->limit(30)->get(),
        ]);
    }
}
