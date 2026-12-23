@php
    $schoolName = config('school.name', 'SMK Budi Bakti Ciwidey');
    $tkaYear = config('school.tka_year', 2026);
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Kendala halaman') · {{ $schoolName }}</title>
    <style>
        * { box-sizing: border-box; }
        html { min-height: 100%; background: #f5f7f4; }
        body { margin: 0; min-height: 100vh; font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #101820; background: #f5f7f4; }
        a { color: inherit; }
        .page { position: relative; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 34px 20px; overflow: hidden; }
        .glow { position: absolute; border-radius: 999px; pointer-events: none; filter: blur(4px); }
        .glow-a { width: 430px; height: 430px; top: -210px; right: -150px; background: #dff2dc; opacity: .9; }
        .glow-b { width: 340px; height: 340px; bottom: -190px; left: -140px; background: #ffe0ec; opacity: .6; }
        .shell { position: relative; width: 100%; max-width: 960px; }
        .brand { display: inline-flex; align-items: center; gap: 12px; margin-bottom: 24px; text-decoration: none; }
        .brand-mark { display: grid; place-items: center; width: 44px; height: 44px; border-radius: 14px; background: #00880d; color: #ffffff; font-size: 17px; font-weight: 800; letter-spacing: .3px; }
        .brand strong { display: block; font-size: 14px; font-weight: 800; letter-spacing: .01em; }
        .brand small { display: block; margin-top: 2px; color: #6b7280; font-size: 12px; }
        .card { display: grid; grid-template-columns: .85fr 1.15fr; overflow: hidden; background: #ffffff; border: 1px solid #dfe7de; border-radius: 34px; box-shadow: 0 35px 90px -55px rgba(16, 24, 32, .55); }
        .art { position: relative; min-height: 390px; display: flex; flex-direction: column; justify-content: space-between; padding: 34px; overflow: hidden; background: #101820; color: #ffffff; }
        .art::before { content: ""; position: absolute; width: 260px; height: 260px; right: -100px; top: -110px; border: 34px solid rgba(124, 204, 108, .35); border-radius: 50%; }
        .art::after { content: ""; position: absolute; width: 170px; height: 170px; left: -80px; bottom: -70px; border: 26px solid rgba(212, 139, 200, .28); border-radius: 50%; }
        .art-label { position: relative; z-index: 1; color: #9bd88f; font-size: 11px; font-weight: 800; letter-spacing: .16em; text-transform: uppercase; }
        .code { position: relative; z-index: 1; font-size: clamp(90px, 16vw, 154px); font-weight: 800; line-height: .88; letter-spacing: -.06em; font-variant-numeric: tabular-nums; }
        .art-note { position: relative; z-index: 1; color: rgba(255, 255, 255, .68); font-size: 12px; letter-spacing: .04em; }
        .copy { padding: 44px 46px; }
        .eyebrow { margin: 0 0 12px; color: #00880d; font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; }
        h1 { margin: 0 0 14px; font-size: clamp(30px, 4vw, 42px); line-height: 1.08; letter-spacing: -.035em; }
        .message { margin: 0 0 26px; max-width: 48ch; color: #4b5563; font-size: 16px; line-height: 1.7; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; min-height: 48px; padding: 0 22px; border: 1px solid transparent; border-radius: 999px; font-size: 14px; font-weight: 800; text-decoration: none; transition: background .15s ease, border-color .15s ease, transform .15s ease; }
        .btn:hover { transform: translateY(-1px); }
        .btn:focus-visible { outline: 2px solid #101820; outline-offset: 3px; }
        .btn-primary { background: #00880d; color: #ffffff; }
        .btn-primary:hover { background: #087719; }
        .btn-secondary { background: #ffffff; border-color: #d3ded2; color: #101820; }
        .btn-secondary:hover { background: #f1f7f0; }
        .help { margin: 22px 0 0; color: #6b7280; font-size: 12px; line-height: 1.6; }
        .footer { display: flex; justify-content: space-between; gap: 16px; margin-top: 20px; padding: 0 4px; color: #6b7280; font-size: 12px; }
        @media (max-width: 760px) {
            .page { align-items: flex-start; padding: 24px 16px; }
            .brand { margin-bottom: 18px; }
            .card { grid-template-columns: 1fr; border-radius: 26px; }
            .art { min-height: 200px; padding: 26px 26px 22px; }
            .art::before { width: 190px; height: 190px; right: -80px; top: -90px; border-width: 26px; }
            .art::after { width: 120px; height: 120px; left: -60px; bottom: -55px; border-width: 18px; }
            .code { font-size: 82px; }
            .copy { padding: 28px 24px 30px; }
            .message { font-size: 15px; }
            .actions { align-items: stretch; }
            .btn { flex: 1 1 auto; }
            .footer { flex-direction: column; gap: 4px; padding-bottom: 12px; }
        }
    </style>
</head>
<body>
<div class="page">
    <div class="glow glow-a"></div>
    <div class="glow glow-b"></div>
    <div class="shell">
        <a class="brand" href="{{ url('/') }}" aria-label="Kembali ke beranda {{ $schoolName }}">
            <span class="brand-mark" aria-hidden="true">BB</span>
            <span>
                <strong>{{ $schoolName }}</strong>
                <small>Portal Hasil TKA {{ $tkaYear }}</small>
            </span>
        </a>

        <main class="card">
            <div class="art" aria-hidden="true">
                <span class="art-label">@yield('eyebrow', 'Kendala halaman')</span>
                <div class="code">@yield('code', 'Oops')</div>
                <div class="art-note">Portal Hasil TKA {{ $tkaYear }}</div>
            </div>
            <div class="copy">
                <p class="eyebrow">@yield('eyebrow', 'Kendala halaman')</p>
                <h1>@yield('heading', 'Ada yang tidak beres')</h1>
                <p class="message">@yield('message', 'Silakan kembali ke beranda dan coba lagi.')</p>
                <div class="actions">
                    @hasSection('actions')
                        @yield('actions')
                    @else
                        <a class="btn btn-primary" href="{{ url('/') }}">Kembali ke beranda</a>
                        <a class="btn btn-secondary" href="{{ url('/rekapitulasi') }}">Lihat rekapitulasi</a>
                    @endif
                </div>
                <p class="help">@yield('help', 'Jika kendala berlanjut, hubungi admin sekolah.')</p>
            </div>
        </main>

        <footer class="footer">
            <span>{{ $schoolName }}</span>
            <span>Portal Hasil TKA {{ $tkaYear }}</span>
        </footer>
    </div>
</div>
</body>
</html>
