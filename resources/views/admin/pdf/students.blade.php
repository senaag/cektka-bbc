<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28px 32px 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; color: #101820; font-size: 9px; line-height: 1.42; }
        .topbar { padding: 14px 17px; background: #101820; color: #ffffff; }
        .school { font-size: 9px; font-weight: bold; letter-spacing: 1px; color: #9bd88f; }
        .title { margin-top: 4px; font-size: 19px; font-weight: bold; }
        .year { margin-top: 3px; font-size: 9px; color: #dce8dc; }
        .hero { margin-top: 12px; padding: 13px 15px; background: #eef5ec; border: 1px solid #d5e5d1; }
        .name { font-size: 18px; font-weight: bold; }
        .sub { margin-top: 2px; color: #4d5a50; font-size: 8px; }
        .identity { margin-top: 8px; color: #36443a; }
        .metrics { margin-top: 10px; }
        .metric { display: inline-block; width: 31%; margin-right: 2%; padding: 9px 10px; background: #ffffff; border: 1px solid #d8e2d6; vertical-align: top; }
        .metric.last { margin-right: 0; }
        .metric-label { color: #5b6760; font-size: 7.5px; text-transform: uppercase; letter-spacing: .4px; }
        .metric-value { font-size: 17px; font-weight: bold; }
        .metric-hint { color: #6b776f; font-size: 7px; }
        .section-title { margin: 15px 0 7px 0; font-size: 12px; font-weight: bold; }
        .section-hint { color: #5b6760; font-size: 8px; font-weight: normal; }
        .score-card { margin-bottom: 6px; padding: 8px 10px; background: #ffffff; border: 1px solid #d8e2d6; border-left: 4px solid #00880d; }
        .score-card.optional { border-left-color: #8aa0b5; }
        .subject { font-size: 10px; font-weight: bold; }
        .type { margin-left: 5px; color: #5b6760; font-size: 7px; text-transform: uppercase; letter-spacing: .3px; }
        .result { margin-top: 2px; }
        .value { font-size: 14px; font-weight: bold; }
        .badge { margin-left: 5px; padding: 2px 6px; font-size: 7.5px; font-weight: bold; }
        .converted { margin-left: 6px; color: #5b6760; font-size: 8px; font-weight: bold; }
        .empty-score { color: #6b776f; font-size: 8px; }
        .notes { margin-top: 11px; padding: 9px 11px; background: #f7f9f6; border: 1px solid #e0e8de; color: #4d5a50; font-size: 7.5px; line-height: 1.5; }
        .footer { margin-top: 11px; padding-top: 6px; border-top: 1px solid #d3d9d3; color: #5b6760; font-size: 7.5px; }
    </style>
</head>
<body>
@php $displayYear = $tkaYear ?? (int) config('school.tka_year', 2026); $conversionSupported = app(\App\Services\TkaGradingPolicy::class)->supportsConversion(); @endphp
@foreach($students as $student)
    @php
        $sortedScores = $student->scores->sortBy('source_order')->values();
        $availableScores = $student->scores->pluck('score')->filter(fn ($value) => $value !== null);
        $average = $availableScores->isNotEmpty() ? number_format($availableScores->avg(), 2, ',', '.') : '-';
        $specialCount = $student->scores->filter(fn ($score) => $score->isIstimewa())->count();
        $birth = collect([$student->birth_place, $student->birth_date?->format('d/m/Y')])->filter()->implode(', ');
        $categoryStyles = [
            'Istimewa' => ['bg' => '#ede9fe', 'fg' => '#5b21b6'],
            'Baik' => ['bg' => '#dcfce7', 'fg' => '#166534'],
            'Memadai' => ['bg' => '#fef9c3', 'fg' => '#854d0e'],
            'Kurang' => ['bg' => '#fee2e2', 'fg' => '#991b1b'],
        ];
    @endphp
    <div class="student-page" @if(! $loop->last) style="page-break-after: always;" @endif>
        <div class="topbar">
            <div class="school">{{ config('school.name') }}</div>
            <div class="title">Portofolio Hasil Tes Kemampuan Akademik</div>
            <div class="year">TKA {{ $displayYear }} · Jenjang {{ config('school.level') }} · NPSN {{ config('school.npsn') }}</div>
        </div>

        <div class="hero">
            <div class="name">{{ $student->name }}</div>
            <div class="sub">Profil capaian individu · {{ $scope }}</div>
            <div class="identity">NISN: <strong>{{ $student->nisn }}</strong> &nbsp;|&nbsp; Nomor Peserta: <strong>{{ $student->participant_number ?: '-' }}</strong> &nbsp;|&nbsp; Tempat, Tanggal Lahir: <strong>{{ $birth ?: '-' }}</strong></div>
        </div>

        <div class="metrics">
            <div class="metric"><div class="metric-label">Rata-rata aplikasi</div><div class="metric-value">{{ $average }}</div><div class="metric-hint">bukan skor total resmi TKA</div></div>
            <div class="metric"><div class="metric-label">Predikat Istimewa</div><div class="metric-value">{{ $specialCount }} <span style="font-size: 9px; font-weight: normal;">mata uji</span></div><div class="metric-hint">skor minimal 725,00</div></div>
            <div class="metric last"><div class="metric-label">Mata uji tersedia</div><div class="metric-value">{{ $availableScores->count() }} <span style="font-size: 9px; font-weight: normal;">dari {{ $student->scores->count() }}</span></div><div class="metric-hint">{{ config('school.level') }} · TKA {{ $displayYear }}</div></div>
        </div>

        <div class="section-title">Capaian per Mata Uji <span class="section-hint">· predikat mengikuti data sumber</span></div>

        @forelse($sortedScores as $score)
            @php
                if ($score->score === null) {
                    $badgeLabel = 'Tidak tersedia';
                    $style = ['bg' => '#eef0ee', 'fg' => '#5b6760'];
                } elseif ($score->isIstimewa()) {
                    $badgeLabel = 'Istimewa';
                    $style = $categoryStyles['Istimewa'];
                } else {
                    $badgeLabel = $score->source_category ?: 'Kategori tidak tersedia';
                    $style = $categoryStyles[$badgeLabel] ?? ['bg' => '#eef0ee', 'fg' => '#5b6760'];
                }
            @endphp
            <div class="score-card {{ $score->is_required ? '' : 'optional' }}">
                <strong class="subject">{{ $score->subject->name }}</strong><span class="type">{{ $score->is_required ? 'Mata uji wajib' : 'Mata uji pilihan' }}</span><br>
                @if($score->score !== null)
                    <span class="value">{{ number_format((float) $score->score, 2, ',', '.') }}</span><span class="badge" style="background: {{ $style['bg'] }}; color: {{ $style['fg'] }};">{{ $badgeLabel }}</span>@if($conversionSupported)<span class="converted">Konversi: {{ $score->convertedScoreLabel() }}</span>@endif
                @else
                    <span class="empty-score">Tidak tersedia — nilai tidak dihitung sebagai nol.</span>
                @endif
            </div>
        @empty
            <div class="empty-score">Belum ada data nilai untuk siswa ini.</div>
        @endforelse

        <div class="notes"><strong>Catatan:</strong> Nilai kosong atau tanda “-” ditampilkan sebagai tidak tersedia dan tidak dihitung sebagai nol. Penanda Istimewa dihitung aplikasi untuk skor ≥ 725,00 per mata uji; predikat lainnya mengikuti data sumber. Rata-rata merupakan hitungan aplikasi, bukan skor total resmi TKA. @if($conversionSupported)Nilai konversi dihitung linier dari skala TKA 200–800 dengan rumus 25 + (nilai − 200) / 600 × 75.@else Konversi belum diatur untuk jenjang {{ config('school.level') }}.@endif Sumber data: {{ config('school.source') }}.</div>

        <div class="footer">{{ config('school.name') }} · NPSN {{ config('school.npsn') }} · Dokumen internal administrasi sekolah · Dibuat {{ now()->format('d/m/Y H:i') }}<br>Halaman {{ $loop->iteration }} / {{ $students->count() }}</div>
    </div>
@endforeach
</body>
</html>
