@props(['score'])

@php
    $label = $score->score === null
        ? 'Tidak tersedia'
        : ($score->isIstimewa() ? 'Istimewa' : ($score->source_category ?: 'Kategori tidak tersedia'));

    $classes = match ($label) {
        'Istimewa' => 'bg-purple-100 text-purple-800',
        'Baik' => 'bg-emerald-100 text-emerald-800',
        'Memadai' => 'bg-yellow-100 text-yellow-800',
        'Kurang' => 'bg-red-100 text-red-800',
        default => 'bg-slate-100 text-slate-600',
    };
@endphp

<span {{ $attributes->merge(['class' => 'rounded-full px-3 py-1.5 text-xs font-bold '.$classes]) }}>{{ $label }}</span>
