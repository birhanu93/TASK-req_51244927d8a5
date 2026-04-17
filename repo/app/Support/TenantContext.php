<?php

namespace App\Support;

use App\Models\Tenant;

class TenantContext
{
    private ?int $currentId = null;
    private ?Tenant $current = null;

    public function setId(?int $id): void
    {
        $this->currentId = $id;
        $this->current = null;
    }

    public function id(): ?int
    {
        return $this->currentId;
    }

    public function current(): ?Tenant
    {
        if ($this->current) return $this->current;
        if (!$this->currentId) return null;
        return $this->current = Tenant::find($this->currentId);
    }

    public function clear(): void
    {
        $this->currentId = null;
        $this->current = null;
    }
}
