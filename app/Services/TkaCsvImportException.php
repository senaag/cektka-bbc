<?php

namespace App\Services;

class TkaCsvImportException extends \RuntimeException
{
    public function __construct(public array $errors)
    {
        parent::__construct($errors[0] ?? 'Impor CSV gagal.');
    }
}
