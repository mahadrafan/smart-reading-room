@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

@php($warnaTeks = ['#e3b866', '#e08e6d', '#7fb08f', '#8fa6cf', '#c9c0b3'])

<style>
    .panel-ulasan .grafik-teks { max-width: 680px; margin: 0 auto 12px; }
    .panel-ulasan .filter-rating { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 12px; }
    .panel-ulasan .filter-rating label { display: inline-flex; align-items: center; gap: 5px; padding: 5px 7px; cursor: pointer; }
    .panel-ulasan .filter-rating input[type="checkbox"] { accent-color: #8b682e; }
    .panel-ulasan .filter-rating button { padding: 6px 12px; border: 1px solid var(--garis); border-radius: 4px;
                                          background: var(--kartu); color: inherit; font: inherit; cursor: pointer; }
    .panel-ulasan .filter-rating button:hover { background: #f5efe4; }
    .panel-ulasan td { overflow-wrap: anywhere; }
    .panel-ulasan .rincian-teks { margin-top: 6px; font-size: 13px; }
    .panel-ulasan .rincian-teks summary { width: fit-content; padding: 4px 0; color: #785c2c; cursor: pointer; }
    .panel-ulasan .rincian-teks summary:focus-visible { outline: 2px solid #a8833f; outline-offset: 2px; }
    .panel-ulasan .rincian-teks ul { max-width: 480px; margin: 4px 0 0; padding: 0 0 0 16px; list-style: none; }
    .panel-ulasan .rincian-teks li { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; padding: 4px 0; }
    .panel-ulasan .rincian-teks li span:last-child { flex: none; font-variant-numeric: tabular-nums; }
    .panel-ulasan .tabel-rincian-buku { margin-top: 4px; overflow-x: auto; }
    .panel-ulasan .tabel-rincian-buku table { font-size: inherit; }
    .panel-ulasan .tabel-rincian-buku th, .panel-ulasan .tabel-rincian-buku td { padding: 5px 8px; }
    .panel-ulasan .tabel-rincian-buku .n { white-space: nowrap; font-variant-numeric: tabular-nums; }
</style>

<div class="grid">
    <div class="panel">
        <h3>Rata-rata rating per {{ $perBuku ? 'buku' : 'kategori' }}</h3>
        @if ($ratingLabel->isNotEmpty())
            <div class="cv" style="height: {{ max(300, $ratingLabel->count() * 36 + 40) }}px">
                <canvas id="cRatingRata" role="img" aria-label="Rata-rata rating per {{ $perBuku ? 'buku' : 'kategori' }}"></canvas>
            </div>
        @else
            <p class="ket">Tidak ada ulasan untuk filter ini.</p>
        @endif
    </div>

    <div class="panel">
        <h3>Sebaran ulasan menurut skala rating</h3>
        <div class="cv"><canvas id="cSebaran"></canvas></div>
    </div>
</div>

<section class="panel panel-ulasan" aria-labelledby="judul-teks-teratas">
    <h3 id="judul-teks-teratas">Top 5 Teks Ulasan</h3>
    <form id="filter-rating-teks" class="filter-rating" method="GET" action="{{ route('admin.dw.kepuasan') }}#judul-teks-teratas" aria-label="Filter rating Top 5 Teks Ulasan">
        @foreach ($f as $nama => $nilai)
            @if ($nilai !== null && $nilai !== '')
                <input type="hidden" name="{{ $nama }}" value="{{ $nilai }}">
            @endif
        @endforeach
        <span>Rating</span>
        @foreach (range(1, 5) as $rating)
            <label>
                <input type="checkbox" name="rating_teks[]" value="{{ $rating }}" aria-label="Rating {{ $rating }}" @checked(in_array($rating, $ratingTeks, true))>
                {{ $rating }}
            </label>
        @endforeach
        <button type="submit">Terapkan</button>
        <button type="button" id="reset-rating-teks" hidden>Semua rating</button>
    </form>
    <p id="status-rating-teks" class="ket" role="status"></p>
    <div id="hasil-rating-teks">
        @php($labelRatingTeks = empty($ratingTeks) || count($ratingTeks) === 5 ? 'Semua rating' : 'Rating ' . implode(', ', $ratingTeks))
        <p class="ket">{{ $labelRatingTeks }}</p>
        @if ($teksTeratas->isNotEmpty())
            <div class="cv grafik-teks"><canvas id="cTeksUlasan" role="img" aria-label="Distribusi teks ulasan teratas · {{ $labelRatingTeks }}" data-teks="{{ $teksTeratas->toJson() }}"></canvas></div>
        @endif
        <table aria-labelledby="judul-teks-teratas">
            <tr><th scope="col">Teks ulasan</th><th scope="col" class="n">Jumlah</th><th scope="col" class="n">% dari ulasan rating terpilih</th></tr>
            @forelse ($teksTeratas as $teks)
                <tr>
                    <td>
                        <span aria-hidden="true" style="display:inline-block;width:10px;height:10px;margin-right:6px;background:{{ $warnaTeks[$loop->index] }}"></span>
                        <b>Teks {{ $loop->iteration }}:</b> {{ $teks['teks'] }}
                        <details class="rincian-teks">
                            <summary>Lihat rincian {{ $perBuku ? 'buku' : 'kategori' }}</summary>
                            @php($rincianUlasan = $rincianTeks->get(json_encode($teks['teks']), []))
                            @if ($perBuku)
                                <div class="tabel-rincian-buku">
                                    <table aria-label="Jumlah ulasan per buku dan rating untuk Teks {{ $loop->iteration }}">
                                        <thead>
                                            <tr>
                                                <th scope="col">Buku</th>
                                                @foreach ($ratingRincian as $rating)
                                                    <th scope="col" class="n">Rating {{ $rating }}</th>
                                                @endforeach
                                                <th scope="col" class="n">Total</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($rincianUlasan as $rincian)
                                                <tr>
                                                    <td>{{ $rincian->nama }}</td>
                                                    @foreach ($ratingRincian as $rating)
                                                        <td class="n">{{ number_format($rincian->{"rating_$rating"}, 0, ',', '.') }}</td>
                                                    @endforeach
                                                    <td class="n">{{ number_format($rincian->jumlah, 0, ',', '.') }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <ul>
                                    @foreach ($rincianUlasan as $rincian)
                                        <li>
                                            <span>{{ $rincian->nama }}</span>
                                            <span>{{ number_format($rincian->jumlah, 0, ',', '.') }} ulasan</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </details>
                    </td>
                    <td class="n">{{ $teks['n'] }}</td>
                    <td class="n">{{ number_format($teks['persen'], 1, ',', '.') }}%</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada ulasan untuk filter ini.</td></tr>
            @endforelse
        </table>
    </div>
</section>

@include('admin.dw._bawah')
<script>
const warnaTeks = @json($warnaTeks);
const formatRataRating = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const formatJumlahUlasan = new Intl.NumberFormat('id-ID');

@if ($ratingLabel->isNotEmpty())
const labelRating = @json($ratingLabel);
const paletRating = [...warnaTeks, '#c99bc1', '#a5b66d', '#78b8bd', '#c2a387'];
const warnaRating = labelRating.map((_, i) => paletRating[i] ?? `hsl(${(i * 137.508) % 360} 42% 65%)`);

new Chart(document.getElementById('cRatingRata'), {
    type: 'bar',
    data: {
        labels: labelRating,
        datasets: [{ label: 'Rata-rata rating', data: @json($ratingRata), backgroundColor: warnaRating }]
    },
    options: {
        indexAxis: 'y',
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { min: 0, max: 5 },
            y: {
                ticks: {
                    autoSkip: false,
                    callback(value) {
                        const judul = this.getLabelForValue(value);
                        return judul.length > 28 ? judul.slice(0, 27).trimEnd() + '…' : judul;
                    }
                }
            }
        }
    },
    plugins: [angkaDalamBatang(formatRataRating)]
});
@endif

new Chart(document.getElementById('cSebaran'), {
    type: 'bar',
    data: {
        labels: @json($sebaran->pluck('label_rating')->values()),
        datasets: [{
            label: 'Ulasan',
            data: @json($sebaran->pluck('n')->map(fn ($v) => (int) $v)->values()),
            backgroundColor: @json($sebaran->pluck('nilai')).map((nilai) => warnaTeks[nilai - 1])
        }]
    },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false } } },
    plugins: [angkaDalamBatang(formatJumlahUlasan)]
});

const formRating = document.getElementById('filter-rating-teks');
const statusRating = document.getElementById('status-rating-teks');
let hasilRating = document.getElementById('hasil-rating-teks');
let grafikTeks;
let permintaanRating;

function buatGrafikTeks() {
    const kanvas = hasilRating.querySelector('canvas');
    if (!kanvas) return;

    const teks = JSON.parse(kanvas.dataset.teks);
    grafikTeks = new Chart(kanvas, {
        type: 'pie',
        data: {
            labels: teks.map((_, i) => 'Teks ' + (i + 1)),
            datasets: [{ data: teks.map((item) => item.n), backgroundColor: warnaTeks, borderColor: '#fffdf9', borderWidth: 2 }]
        },
        options: {
            maintainAspectRatio: false,
            layout: { padding: 10 },
            plugins: {
                legend: {
                    position: 'right',
                    labels: {
                        boxWidth: 14,
                        boxHeight: 14,
                        generateLabels(chart) {
                            const total = teks.reduce((jumlah, item, i) => jumlah + (chart.getDataVisibility(i) ? item.n : 0), 0);
                            return teks.map((item, i) => {
                                const terlihat = chart.getDataVisibility(i);
                                const persen = terlihat ? 100 * item.n / total : item.persen;
                                return {
                                    text: 'Teks ' + (i + 1) + ' · ' + persen.toFixed(1).replace('.', ',') + '%',
                                    fillStyle: warnaTeks[i],
                                    strokeStyle: warnaTeks[i],
                                    hidden: !terlihat,
                                    index: i
                                };
                            });
                        }
                    }
                },
                tooltip: {
                    callbacks: {
                        title: ([titik]) => teks[titik.dataIndex].teks,
                        label: ({ raw }) => `${formatJumlahUlasan.format(raw)} ulasan`,
                        afterLabel: ({ dataIndex }) => [5, 4, 3, 2, 1].map((rating) =>
                            `Rating ${rating}: ${formatJumlahUlasan.format(teks[dataIndex].jumlahPerRating[rating])} ulasan`
                        )
                    }
                }
            }
        },
        plugins: [{
            id: 'jumlahDiIrisan',
            afterDatasetsDraw(chart) {
                const { ctx } = chart;
                ctx.save();
                ctx.fillStyle = '#2b2118';
                ctx.font = '600 16px sans-serif';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';

                chart.getDatasetMeta(0).data.forEach((irisan, i) => {
                    if (!chart.getDataVisibility(i) || irisan.circumference < 0.22) return;

                    const sudut = (irisan.startAngle + irisan.endAngle) / 2;
                    const jarak = irisan.outerRadius * 0.72;
                    ctx.fillText(teks[i].n, irisan.x + Math.cos(sudut) * jarak, irisan.y + Math.sin(sudut) * jarak);
                });

                ctx.restore();
            }
        }]
    });
}

formRating.addEventListener('submit', async (event) => {
    event.preventDefault();
    permintaanRating?.abort();
    const permintaan = new AbortController();
    permintaanRating = permintaan;
    const tujuan = new URL(formRating.action);
    tujuan.search = new URLSearchParams(new FormData(formRating));
    tujuan.hash = '';
    statusRating.textContent = '';
    hasilRating.setAttribute('aria-busy', 'true');

    try {
        const respons = await fetch(tujuan, { signal: permintaan.signal });
        if (permintaan.signal.aborted) return;
        if (respons.redirected) {
            window.location.assign(respons.url);
            return;
        }
        if (!respons.ok) throw new Error('Gagal memuat hasil');

        const halaman = new DOMParser().parseFromString(await respons.text(), 'text/html');
        if (permintaan.signal.aborted) return;
        const hasilBaru = halaman.getElementById('hasil-rating-teks');
        const ratingGlobal = halaman.getElementById('rating-teks-global');
        const resetGlobal = halaman.getElementById('reset-filter-dw');
        if (!hasilBaru || !ratingGlobal || !resetGlobal) throw new Error('Hasil filter tidak tersedia');

        grafikTeks?.destroy();
        grafikTeks = null;
        hasilRating.replaceWith(hasilBaru);
        hasilRating = hasilBaru;
        document.getElementById('rating-teks-global').replaceWith(ratingGlobal);
        document.getElementById('reset-filter-dw').href = resetGlobal.href;
        buatGrafikTeks();
        history.replaceState(history.state, '', tujuan);
    } catch (error) {
        if (!permintaan.signal.aborted) statusRating.textContent = 'Hasil gagal dimuat. Coba terapkan filter lagi.';
    } finally {
        if (permintaanRating === permintaan) {
            hasilRating.removeAttribute('aria-busy');
            permintaanRating = null;
        }
    }
});

const resetRating = document.getElementById('reset-rating-teks');
resetRating.hidden = false;
resetRating.addEventListener('click', () => {
    formRating.querySelectorAll('input[type="checkbox"]').forEach((pilihan) => { pilihan.checked = false; });
    formRating.requestSubmit();
});

buatGrafikTeks();
</script>
@endsection
