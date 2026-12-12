@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

@php
    $totalTerlambat = $distribusi->sum('l');
    $paletIrisan = ['#e3b866', '#e08e6d', '#7fb08f', '#8fa6cf', '#c9c0b3', '#c99bc1', '#a5b66d', '#78b8bd', '#c2a387'];
    $warnaIrisan = $distribusi->map(fn ($item, $index) => $paletIrisan[$index % count($paletIrisan)]);
@endphp

<style>
    .kategori-pie { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; }
    .kategori-pie .cv { flex: 1 1 195px; min-width: 0; }
    .kategori-pie ul { flex: 1 1 185px; min-width: 0; margin: 0; padding: 0; list-style: none; }
    .kategori-pie button { display: grid; grid-template-columns: 12px minmax(0, 1fr) auto; align-items: baseline; gap: 8px;
                           width: 100%; padding: 4px 2px; border: 0; background: transparent; color: inherit;
                           font: inherit; font-size: 13px; text-align: left; cursor: pointer; }
    .kategori-pie button:hover { background: #f5efe4; }
    .kategori-pie button:focus-visible { outline: 2px solid #a8833f; outline-offset: 2px; }
    .kategori-pie button[aria-pressed="false"] { text-decoration: line-through; }
    .kategori-pie button[aria-pressed="false"] span:first-child { opacity: .45; }
    .kategori-pie button span:first-child { display: inline-block; width: 12px; height: 12px; }
    .kategori-pie button span:nth-child(2) { overflow-wrap: anywhere; }
    .kategori-pie button span:last-child { font-variant-numeric: tabular-nums; }
</style>

<div class="kpi">
    <div>
        <span>Terlambat</span>
        <b>{{ number_format($kpi['terlambat'], 0, ',', '.') }}</b>
        <small>{{ number_format($kpi['persen_terlambat'], 1, ',', '.') }}% dari peminjaman yang dihitung</small>
    </div>
    <div>
        <span>Rata-rata hari terlambat</span>
        <b>{{ number_format($kpi['rata_hari'], 1, ',', '.') }}</b>
        <small>hanya untuk yang terlambat</small>
    </div>
    <div>
        <span>Total denda</span>
        <b>Rp {{ number_format($kpi['denda'], 0, ',', '.') }}</b>
        <small>hari terlambat × Rp1.000</small>
    </div>
</div>

<div class="grid">
    <div class="panel">
        <h3>Persentase terlambat per bulan jatuh tempo</h3>
        <div class="cv"><canvas id="cBulan"></canvas></div>
    </div>

    <div class="panel">
        <h3>{{ $perBuku ? 'Distribusi keterlambatan per buku di kategori ' . $f['kategori'] : 'Distribusi keterlambatan per kategori buku' }}</h3>
        @if ($totalTerlambat > 0)
            <div class="kategori-pie">
                <div class="cv"><canvas id="cKategori" role="img" aria-label="Jumlah kasus keterlambatan per {{ $perBuku ? 'buku' : 'kategori buku' }}"></canvas></div>
                <ul aria-label="Persentase dari seluruh kasus keterlambatan">
                    @foreach ($distribusi as $item)
                        <li>
                            <button type="button" aria-controls="cKategori" aria-pressed="true">
                                <span aria-hidden="true" style="background-color: {{ $warnaIrisan[$loop->index] }}"></span>
                                <span>{{ $item['nama'] }}</span>
                                <span data-persen>{{ number_format(100 * $item['l'] / $totalTerlambat, 1, ',', '.') }}%</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>
        @elseif ($distribusi->isEmpty())
            <p class="ket">Tidak ada data untuk filter ini.</p>
        @else
            <p class="ket">Tidak ada peminjaman terlambat untuk filter ini.</p>
        @endif
    </div>
</div>

<div class="panel">
    <h3>Keterlambatan per tingkat dan kelas</h3>
    <table>
        <tr>
            <th>Tingkat · kelas</th><th class="n">Peminjaman yang dihitung</th><th class="n">Terlambat</th>
            <th class="n">% terlambat</th><th class="n">Rata-rata hari</th><th class="n">Denda</th>
        </tr>
        @forelse ($kelompok as $x)
            <tr>
                <td>{{ $x['nama'] }}</td>
                <td class="n">{{ $x['kewajiban'] }}</td>
                <td class="n">{{ $x['terlambat'] }}</td>
                <td class="n">{{ number_format($x['persen'], 1, ',', '.') }}</td>
                <td class="n">{{ number_format($x['rata_hari'], 1, ',', '.') }}</td>
                <td class="n">Rp {{ number_format($x['denda'], 0, ',', '.') }}</td>
            </tr>
        @empty
            <tr><td colspan="6">Tidak ada data untuk filter ini.</td></tr>
        @endforelse
    </table>
</div>

<div class="panel">
    <h3>Status pengembalian dan denda</h3>
    <table>
        <tr>
            <th>Status</th><th>Posisi buku</th><th>Status denda</th>
            <th class="n">Jumlah peminjaman</th><th class="n">Total denda</th>
        </tr>
        @forelse ($status as $s)
            <tr>
                <td>{{ $s->status_pengembalian }}</td>
                <td>{{ $s->posisi_buku }}</td>
                <td>{{ $s->status_denda }}</td>
                <td class="n">{{ $s->k }}</td>
                <td class="n">Rp {{ number_format($s->d, 0, ',', '.') }}</td>
            </tr>
        @empty
            <tr><td colspan="5">Tidak ada data untuk filter ini.</td></tr>
        @endforelse
    </table>
</div>

@include('admin.dw._bawah')
<script>
const namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const kodeBulan = @json($label);
const labelBulan = kodeBulan.map((s) => namaBulan[parseInt(s.slice(5, 7)) - 1] + ' ' + s.slice(0, 4));

const bulanTerlambat = @json($bulanL);
const bulanDihitung = @json($bulanK);
const formatBulan = new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric', timeZone: 'UTC' });
const formatJumlah = new Intl.NumberFormat('id-ID');
const formatPersen = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

// sumbu Y: 0 sampai 100%, garis tiap 20%
const sumbuPersen = {
    min: 0,
    max: 100,
    title: { display: true, text: 'Persentase terlambat (%)' },
    ticks: { stepSize: 20, callback: (v) => v + '%' }
};

new Chart(document.getElementById('cBulan'), {
    type: 'line',
    data: { labels: labelBulan, datasets: [ds('% terlambat', @json($persenBln), 3)] },
    options: {
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    title: ([titik]) => formatBulan.format(new Date(`${kodeBulan[titik.dataIndex]}-01T00:00:00Z`)),
                    label: ({ dataIndex, parsed }) => {
                        const terlambat = formatJumlah.format(bulanTerlambat[dataIndex]);
                        const dihitung = formatJumlah.format(bulanDihitung[dataIndex]);
                        const persen = formatPersen.format(parsed.y);
                        return `${terlambat} dari ${dihitung} peminjaman terlambat (${persen}%)`;
                    }
                }
            }
        },
        scales: {
            x: {
                title: {
                    display: true,
                    text: labelBulan.length
                        ? 'Bulan jatuh tempo (' + labelBulan[0] + ' – ' + labelBulan[labelBulan.length - 1] + ')'
                        : 'Bulan jatuh tempo'
                },
                ticks: { display: false }
            },
            y: sumbuPersen
        }
    }
});

@if ($totalTerlambat > 0)
const distribusiTerlambat = @json($distribusi);
const warnaIrisan = @json($warnaIrisan);

const jumlahDiIrisan = {
    id: 'jumlahDiIrisan',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.fillStyle = '#2b2118';
        ctx.font = '13px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        chart.getDatasetMeta(0).data.forEach((irisan, i) => {
            if (!chart.getDataVisibility(i) || irisan.circumference < 0.22) return;

            const sudut = (irisan.startAngle + irisan.endAngle) / 2;
            const jarak = irisan.outerRadius * 0.72;
            ctx.fillText(formatJumlah.format(distribusiTerlambat[i].l),
                irisan.x + Math.cos(sudut) * jarak, irisan.y + Math.sin(sudut) * jarak);
        });

        ctx.restore();
    }
};

const grafikDistribusi = new Chart(document.getElementById('cKategori'), {
    type: 'pie',
    data: {
        labels: distribusiTerlambat.map((k) => k.nama),
        datasets: [{
            data: distribusiTerlambat.map((k) => k.l),
            backgroundColor: warnaIrisan,
            borderColor: '#fffdf9',
            borderWidth: 2
        }]
    },
    options: {
        maintainAspectRatio: false,
        layout: { padding: 10 },
        plugins: {
            legend: { display: false },
            tooltip: {
                displayColors: false,
                callbacks: {
                    label: ({ dataIndex }) => {
                        const item = distribusiTerlambat[dataIndex];
                        return [
                            `${formatJumlah.format(item.l)} dari ${formatJumlah.format(item.k)} peminjaman`,
                            `Terlambat: ${formatPersen.format(item.persen)}%`
                        ];
                    }
                }
            }
        }
    },
    plugins: [jumlahDiIrisan]
});

const tombolDistribusi = document.querySelectorAll('.kategori-pie button');
tombolDistribusi.forEach((tombol, i) => {
    tombol.addEventListener('click', () => {
        grafikDistribusi.toggleDataVisibility(i);
        grafikDistribusi.update();

        const totalTampil = distribusiTerlambat.reduce((total, item, index) =>
            total + (grafikDistribusi.getDataVisibility(index) ? item.l : 0), 0);

        tombolDistribusi.forEach((item, index) => {
            const tampil = grafikDistribusi.getDataVisibility(index);
            const persen = tampil && totalTampil > 0 ? 100 * distribusiTerlambat[index].l / totalTampil : null;
            item.setAttribute('aria-pressed', String(tampil));
            item.querySelector('[data-persen]').textContent = persen === null ? '—' : `${formatPersen.format(persen)}%`;
        });
    });
});
@endif
</script>
@endsection
