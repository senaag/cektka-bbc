<?php

namespace App\Services;

class StudentBiodataImportException extends \RuntimeException
{
    public function __construct(public array $errors)
    {
        parent::__construct($errors[0] ?? 'Impor biodata CSV gagal.');
    }
}
