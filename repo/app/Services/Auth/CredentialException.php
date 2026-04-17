<?php

namespace App\Services\Auth;

class CredentialException extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly array $context = [])
    {
        parent::__construct($reason);
    }
}
