<div id="export-overlay" class="fixed inset-0 z-[100] hidden items-center justify-center bg-[#101820]/45 p-4 backdrop-blur-sm sm:p-6" role="dialog" aria-modal="true" aria-labelledby="export-overlay-title" aria-hidden="true">
    <div class="w-full max-w-md rounded-[1.75rem] border border-white/70 bg-white p-6 shadow-2xl sm:p-8">
        <div class="flex items-start gap-4">
            <span class="grid size-11 shrink-0 place-items-center rounded-full bg-[#e8f5e7] text-[#17651d]" aria-hidden="true">
                <svg id="export-spinner" class="size-5 animate-spin" viewBox="0 0 24 24" fill="none">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".2"></circle>
                    <path d="M21 12a9 9 0 0 1-9 9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path>
                </svg>
            </span>
            <div class="min-w-0">
                <p id="export-overlay-title" class="text-lg font-extrabold text-[#101820]">Menyiapkan ekspor...</p>
                <p id="export-overlay-subtitle" class="mt-1 text-sm leading-6 text-slate-500">Mohon tunggu, jangan tutup halaman ini.</p>
            </div>
        </div>
        <div class="mt-6 h-2 overflow-hidden rounded-full bg-slate-100">
            <div id="export-progress-bar" class="h-full w-0 rounded-full bg-[#00880d] transition-[width] duration-300"></div>
        </div>
        <div class="mt-2 flex items-center justify-between gap-3 text-xs text-slate-500">
            <span id="export-progress-text">0%</span>
            <span id="export-progress-status">Menyiapkan berkas...</span>
        </div>
        <p id="export-overlay-error" class="mt-4 hidden rounded-2xl border border-rose-200 bg-rose-50 p-3 text-sm leading-6 text-rose-800" role="alert"></p>
        <button id="export-overlay-close" type="button" class="mt-4 hidden min-h-11 w-full rounded-full bg-[#101820] px-5 text-sm font-bold text-white hover:bg-[#233441]">Tutup dan coba lagi</button>
    </div>
</div>

<script>
(() => {
    const overlay = document.getElementById('export-overlay');
    if (!overlay) return;

    const title = document.getElementById('export-overlay-title');
    const subtitle = document.getElementById('export-overlay-subtitle');
    const bar = document.getElementById('export-progress-bar');
    const percent = document.getElementById('export-progress-text');
    const status = document.getElementById('export-progress-status');
    const errorBox = document.getElementById('export-overlay-error');
    const closeButton = document.getElementById('export-overlay-close');
    const spinner = document.getElementById('export-spinner');
    let active = false;
    let timer = null;
    let startedAt = 0;
    let currentKind = '';

    const setProgress = value => {
        const safe = Math.max(0, Math.min(100, Math.round(value)));
        bar.style.width = `${safe}%`;
        percent.textContent = `${safe}%`;
    };

    const resetOverlay = () => {
        if (timer) window.clearInterval(timer);
        timer = null;
        active = false;
        currentKind = '';
        overlay.classList.add('hidden');
        overlay.classList.remove('flex');
        overlay.setAttribute('aria-hidden', 'true');
        document.body.style.overflow = '';
        bar.style.backgroundColor = '#00880d';
        spinner.style.display = '';
        errorBox.classList.add('hidden');
        errorBox.textContent = '';
        closeButton.classList.add('hidden');
        setProgress(0);
    };

    const showOverlay = kind => {
        active = true;
        currentKind = kind;
        startedAt = Date.now();
        overlay.classList.remove('hidden');
        overlay.classList.add('flex');
        overlay.setAttribute('aria-hidden', 'false');
        document.body.style.overflow = 'hidden';
        title.textContent = kind === 'pdf' ? 'Menyiapkan laporan PDF...' : 'Menyiapkan berkas CSV...';
        subtitle.textContent = kind === 'pdf'
            ? 'Laporan portofolio sedang disusun. Jangan tutup halaman ini.'
            : 'Data sedang dikemas untuk diunduh. Jangan tutup halaman ini.';
        status.textContent = kind === 'pdf' ? 'Menyusun halaman portofolio...' : 'Menyiapkan data...';
        bar.style.backgroundColor = '#00880d';
        spinner.style.display = '';
        errorBox.classList.add('hidden');
        closeButton.classList.add('hidden');
        setProgress(6);

        timer = window.setInterval(() => {
            if (!active) return;
            const elapsed = Math.floor((Date.now() - startedAt) / 1000);
            const next = Math.min(94, 6 + (94 - 6) * (1 - Math.exp(-elapsed / 22)));
            setProgress(next);
            status.textContent = currentKind === 'pdf'
                ? (elapsed >= 1 ? `Menyusun laporan... ${elapsed} detik` : 'Menyusun halaman portofolio...')
                : 'Mengemas data...';
        }, 450);
    };

    const showError = message => {
        if (timer) window.clearInterval(timer);
        timer = null;
        active = false;
        spinner.style.display = 'none';
        bar.style.backgroundColor = '#e11d48';
        setProgress(100);
        title.textContent = 'Ekspor belum berhasil';
        subtitle.textContent = 'Berkas tidak dapat dibuat. Silakan coba lagi.';
        status.textContent = 'Gagal';
        errorBox.textContent = message;
        errorBox.classList.remove('hidden');
        closeButton.classList.remove('hidden');
    };

    const filenameFrom = (disposition, kind) => {
        if (!disposition) return `rekap-tka-${kind === 'pdf' ? 'portofolio' : 'data'}.${kind}`;
        const utf8 = disposition.match(/filename\*=UTF-8''([^;]+)/i);
        if (utf8) return decodeURIComponent(utf8[1].trim().replace(/^"|"$/g, ''));
        const plain = disposition.match(/filename="?([^";]+)"?/i);
        return plain ? plain[1].trim() : `rekap-tka-${kind === 'pdf' ? 'portofolio' : 'data'}.${kind}`;
    };

    const saveBlob = (blob, filename) => {
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        window.setTimeout(() => URL.revokeObjectURL(url), 5000);
    };

    const finish = async (url, kind) => {
        try {
            const response = await fetch(url.toString(), {
                method: 'GET',
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': '*/*' },
            });

            if (!response.ok) {
                let message = 'Server mengembalikan status ' + response.status + '. Coba lagi beberapa saat.';
                try {
                    const payload = await response.json();
                    if (payload && payload.message) message = payload.message;
                } catch (_) {}
                throw new Error(message);
            }

            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            const expected = kind === 'pdf' ? 'application/pdf' : 'text/csv';
            if (!contentType.includes(expected)) {
                if (response.redirected && response.url.includes('/admin/login')) {
                    throw new Error('Sesi admin sudah berakhir. Muat ulang halaman lalu login kembali.');
                }
                throw new Error('Berkas ekspor tidak dapat dibuat. Periksa kembali pilihan data lalu coba lagi.');
            }

            const blob = await response.blob();
            const filename = filenameFrom(response.headers.get('content-disposition'), kind);
            setProgress(100);
            status.textContent = 'Mengunduh berkas...';
            title.textContent = 'Ekspor siap';
            subtitle.textContent = 'Berkas sedang diunduh oleh browser.';
            saveBlob(blob, filename);
            window.setTimeout(resetOverlay, 700);
        } catch (error) {
            const message = error instanceof TypeError
                ? 'Koneksi ke server terputus. Periksa koneksi lalu tutup dan coba lagi.'
                : (error instanceof Error ? error.message : 'Terjadi kendala saat menyiapkan berkas ekspor.');
            showError(message);
        }
    };

    const buildUrl = element => {
        if (element.tagName === 'A') {
            return new URL(element.href, window.location.href);
        }
        const form = element.form;
        if (!form) return new URL(element.getAttribute('formaction') || window.location.href, window.location.href);
        const url = new URL(element.getAttribute('formaction') || form.action, window.location.href);
        const params = new URLSearchParams();
        new FormData(form).forEach((value, key) => params.append(key, value));
        url.search = params.toString();
        return url;
    };

    closeButton?.addEventListener('click', resetOverlay);
    overlay.addEventListener('click', event => {
        if (event.target === overlay && !active) resetOverlay();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !overlay.classList.contains('hidden') && !active) resetOverlay();
    });

    document.querySelectorAll('[data-export]').forEach(element => {
        element.addEventListener('click', event => {
            if (active || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) return;
            event.preventDefault();

            const kind = element.getAttribute('data-export') === 'pdf' ? 'pdf' : 'csv';
            const url = buildUrl(element);
            showOverlay(kind);

            if (kind === 'pdf' && url.searchParams.get('all') === '1') {
                subtitle.textContent = 'Ekspor seluruh siswa dibuat satu halaman per siswa. Proses ini dapat memerlukan waktu sekitar satu menit.';
            }

            finish(url, kind);
        });
    });
})();
</script>
