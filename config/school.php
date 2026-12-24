<?php

return [
    'name' => env('SCHOOL_NAME', 'SMK Budi Bakti Ciwidey'),
    'npsn' => env('SCHOOL_NPSN', '20227934'),
    'level' => env('SCHOOL_LEVEL', 'SMK'),
    'tka_year' => (int) env('TKA_YEAR', 2026),
    'modify_data' => filter_var(env('MODIFY_DATA', false), FILTER_VALIDATE_BOOL),
    'source' => 'Daftar Kolektif Hasil Tes Kemampuan Akademik (DKHTKA) sekolah',
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),
];
