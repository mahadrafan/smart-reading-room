<div class="kepala">
    <h1>Dashboard Data Warehouse</h1>
    <p class="ket">Analisis peminjaman, ulasan pembaca, dan keterlambatan pengembalian.</p>
</div>

<style>
    .dw { --kartu: #fffdf9; --garis: #efe6d6; --redup: #8a8074; --coklat: #c9a35c; --pasir: #dcc08a; }

    .dw .tabs { display: flex; flex-wrap: wrap; gap: 24px; margin: 0 0 16px; border-bottom: 1px solid var(--garis); }
    .dw .tabs a { padding: 8px 2px; margin-bottom: -1px; color: var(--redup); text-decoration: none; font-size: 15px; border-bottom: 2px solid transparent; }
    .dw .tabs a:hover { color: #4a3728; }
    .dw .tabs a.aktif { color: #4a3728; font-weight: 600; border-bottom-color: var(--coklat); }

    .dw .filter { display: flex; flex-wrap: wrap; gap: 14px; align-items: flex-end; background: var(--kartu);
                  padding: 14px 18px; border: 1px solid var(--garis); border-radius: 4px; }
    .dw .filter label { display: flex; flex-direction: column; font-size: 12px; color: var(--redup); font-weight: 600; }
    .dw .filter select { margin-top: 4px; padding: 7px 10px; min-width: 120px; border: 1px solid var(--garis);
                         border-radius: 4px; background: #fff; color: inherit; font-family: inherit; }
    .dw .filter a { font-size: 13px; color: #a8833f; font-weight: 600; text-decoration: none; padding-bottom: 8px; }

    .dw .kpi { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 14px; margin-top: 18px; }
    .dw .kpi div { background: var(--kartu); border: 1px solid var(--garis); border-radius: 4px; padding: 20px 12px; text-align: center; }
    .dw .kpi span { display: block; font-size: 11px; color: var(--redup); text-transform: uppercase; letter-spacing: .08em; }
    .dw .kpi b { display: block; font-size: 28px; font-weight: 700; margin-top: 10px; }
    .dw .kpi small { display: block; font-size: 12px; color: var(--redup); margin-top: 6px; }

    .dw .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(420px, 1fr)); gap: 18px; }
    .dw .panel { background: var(--kartu); border: 1px solid var(--garis); border-radius: 4px; padding: 20px;
                 margin-top: 18px; overflow-x: auto; }
    .dw .panel h3 { margin: 0 0 10px; font-size: 18px; font-weight: 700; }
    .dw .cv { position: relative; height: 300px; }
    .dw .ket { color: var(--redup); font-size: 12px; margin: 10px 0 0; line-height: 1.5; }
    .dw .ket a { color: #a8833f; font-weight: 600; }

    .dw table { width: 100%; border-collapse: collapse; font-size: 14px; }
    .dw th { font-size: 11px; letter-spacing: .04em; color: var(--redup); text-transform: uppercase; }
    .dw th, .dw td { padding: 9px 10px; border-bottom: 1px solid var(--garis); text-align: left; }
    .dw th.n, .dw td.n { text-align: right; }
    .dw tr:last-child td { border-bottom: 0; }

    @media (max-width: 900px) { .dw .grid { grid-template-columns: 1fr; } }
</style>

<div class="dw">
    @php($q = array_filter($f, fn ($nilai) => $nilai !== null && $nilai !== ''))
    <nav class="tabs">
        <a href="{{ route('admin.dw.index', $q) }}" class="{{ request()->routeIs('admin.dw.index') ? 'aktif' : '' }}">Ringkasan</a>
        <a href="{{ route('admin.dw.peminjaman', $q) }}" class="{{ request()->routeIs('admin.dw.peminjaman') ? 'aktif' : '' }}">Peminjaman</a>
        <a href="{{ route('admin.dw.kepuasan', $q) }}" class="{{ request()->routeIs('admin.dw.kepuasan') ? 'aktif' : '' }}">Ulasan</a>
        <a href="{{ route('admin.dw.keterlambatan', $q) }}" class="{{ request()->routeIs('admin.dw.keterlambatan') ? 'aktif' : '' }}">Keterlambatan</a>
    </nav>

    <form method="GET" class="filter" id="filter-dw">
        @isset($ratingTeks)
            <div id="rating-teks-global" hidden>
                @foreach ($ratingTeks as $rating)
                    <input type="hidden" name="rating_teks[]" value="{{ $rating }}">
                @endforeach
            </div>
        @endisset
        @foreach (['tahun' => 'Tahun', 'kuartal' => 'Kuartal', 'kategori' => 'Kategori', 'tingkat' => 'Tingkat', 'kelas' => 'Kelas'] as $k => $judulFilter)
            <label>{{ $judulFilter }}
                <select name="{{ $k }}">
                    <option value="">Semua</option>
                    @foreach ($opsi[$k] as $o)
                        <option value="{{ $o }}" @selected((string) ($f[$k] ?? '') === (string) $o)>{{ $o }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <a id="reset-filter-dw" href="{{ !empty($ratingTeks) ? route('admin.dw.kepuasan', ['rating_teks' => $ratingTeks]) : url()->current() }}">Reset filter</a>
    </form>

    <script>
        const filterDw = document.getElementById('filter-dw');
        filterDw.addEventListener('change', ({ target }) => {
            if (target.name === 'tingkat' && target.value === '') {
                filterDw.elements.namedItem('kelas').value = '';
            }
            filterDw.requestSubmit();
        });
    </script>
