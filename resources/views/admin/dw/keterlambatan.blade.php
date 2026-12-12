@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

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
        <h3>Persentase terlambat per kategori buku</h3>
        <div class="cv"><canvas id="cKategori"></canvas></div>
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
const labelBulan = @json($label).map((s) => namaBulan[parseInt(s.slice(5, 7)) - 1] + ' ' + s.slice(0, 4));

const bulanTerlambat = @json($bulanL);
const bulanDihitung = @json($bulanK);
const kategoriTerlambat = @json($kat->pluck('l'));
const kategoriDihitung = @json($kat->pluck('k'));

// sumbu Y: 0 sampai 100%, garis tiap 20%
const sumbuPersen = {
    min: 0,
    max: 100,
    title: { display: true, text: 'Persentase terlambat (%)' },
    ticks: { stepSize: 20, callback: (v) => v + '%' }
};

// tooltip: persen + angka dasarnya
function tooltipPersen(terlambat, dihitung) {
    return {
        callbacks: {
            label: (c) => '% terlambat: ' + String(c.parsed.y).replace('.', ',') + '%',
            afterLabel: (c) => terlambat[c.dataIndex] + ' terlambat dari ' + dihitung[c.dataIndex] + ' peminjaman'
        }
    };
}

new Chart(document.getElementById('cBulan'), {
    type: 'line',
    data: { labels: labelBulan, datasets: [ds('% terlambat', @json($persenBln), 3)] },
    options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: tooltipPersen(bulanTerlambat, bulanDihitung) },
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

new Chart(document.getElementById('cKategori'), {
    type: 'bar',
    data: {
        labels: @json($kat->pluck('kategori')),
        datasets: [ds('% terlambat', @json($kat->pluck('persen')), 1)]
    },
    options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false }, tooltip: tooltipPersen(kategoriTerlambat, kategoriDihitung) },
        scales: {
            x: { title: { display: true, text: 'Kategori buku' } },
            y: sumbuPersen
        }
    }
});
</script>
@endsection