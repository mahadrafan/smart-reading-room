@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

<div class="grid">
    <div class="panel">
        <h3>Rata-rata rating per kategori</h3>
        <div class="cv"><canvas id="cKategori"></canvas></div>
    </div>

    <div class="panel">
        <h3>Sebaran ulasan menurut skala rating</h3>
        <div class="cv"><canvas id="cSebaran"></canvas></div>
    </div>
</div>

<div class="grid">
    <div class="panel">
        <h3>Top 5 keluhan (rating 1 dan 2)</h3>
        <div class="cv"><canvas id="cKeluhan"></canvas></div>
        <table style="margin-top:12px">
            <tr><th>Keluhan</th><th class="n">Jumlah</th><th class="n">Persentase</th></tr>
            @forelse ($keluhan as $x)
                <tr>
                    <td>{{ $x['teks'] }}</td>
                    <td class="n">{{ $x['n'] }}</td>
                    <td class="n">{{ number_format($x['persen'], 1, ',', '.') }}%</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada keluhan untuk filter ini.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="panel">
        <h3>Contoh ulasan</h3>
        <table>
            <tr><th>Buku</th><th class="n">Rating</th><th>Ulasan</th></tr>
            @forelse ($contoh as $u)
                <tr>
                    <td>{{ $u->judul }}</td>
                    <td class="n">{{ $u->rating }}</td>
                    <td>{{ $u->review_text }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada ulasan untuk filter ini.</td></tr>
            @endforelse
        </table>
    </div>
</div>

@include('admin.dw._bawah')
<script>
new Chart(document.getElementById('cKategori'), {
    type: 'bar',
    data: { labels: @json($katLabel), datasets: [ds('Rata-rata rating', @json($katRata), 0)] },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { min: 0, max: 5 } } }
});

new Chart(document.getElementById('cSebaran'), {
    type: 'bar',
    data: {
        labels: @json($sebaran->map(fn ($s) => $s->nilai . ' · ' . $s->label_rating)->values()),
        datasets: [ds('Ulasan', @json($sebaran->pluck('n')->map(fn ($v) => (int) $v)->values()), 1)]
    },
    options: { maintainAspectRatio: false, plugins: { legend: { display: false } } }
});

const keluhan = @json($keluhan->values());
new Chart(document.getElementById('cKeluhan'), {
    type: 'pie',
    data: {
        labels: keluhan.map((k, i) => 'Keluhan ' + (i + 1) + ' (' + k.persen + '%)'),
        datasets: [{ data: keluhan.map((k) => k.n), backgroundColor: [PAL[3], PAL[1], PAL[0], PAL[4], PAL[2]] }]
    },
    options: {
        maintainAspectRatio: false,
        plugins: {
            legend: { position: 'right' },
            tooltip: { callbacks: { title: (c) => keluhan[c[0].dataIndex].teks } }
        }
    }
});
</script>
@endsection