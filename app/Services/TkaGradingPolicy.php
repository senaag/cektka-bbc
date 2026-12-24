<?php

namespace App\Services;

class TkaGradingPolicy
{
    private const SCALES = [
        'SMA' => ['min' => 200.0, 'max' => 800.0, 'converted_min' => 25.0, 'converted_max' => 100.0],
        'SMK' => ['min' => 200.0, 'max' => 800.0, 'converted_min' => 25.0, 'converted_max' => 100.0],
    ];

    public function supportsConversion(?string $level = null): bool
    {
        $level = strtoupper($level ?? (string) config('school.level', 'SMK'));

        return array_key_exists($level, self::SCALES);
    }

    public function convert(mixed $score, ?string $level = null): ?float
    {
        if ($score === null || $score === '' || ! is_numeric($score) || ! $this->supportsConversion($level)) {
            return null;
        }

        $level = strtoupper($level ?? (string) config('school.level', 'SMK'));
        $scale = self::SCALES[$level];
        $value = max($scale['min'], min($scale['max'], (float) $score));
        $converted = $scale['converted_min'] + (($value - $scale['min']) / ($scale['max'] - $scale['min'])) * ($scale['converted_max'] - $scale['converted_min']);

        return round($converted, 2);
    }

    public function format(mixed $score, ?string $level = null): string
    {
        $converted = $this->convert($score, $level);

        return $converted === null ? '—' : number_format($converted, 2, ',', '.');
    }
}
