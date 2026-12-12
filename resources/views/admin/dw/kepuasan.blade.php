@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

@php($warnaKeluhan = ['#e3b866', '#e08e6d', '#7fb08f', '#8fa6cf', '#c9c0b3'])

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
                    <td>
                        <span style="display:inline-block;width:10px;height:10px;margin-right:6px;background:{{ $warnaKeluhan[$loop->index] ?? '#c9c0b3' }}"></span>
                        <b>Keluhan {{ $loop->iteration }}:</b> {{ $x['teks'] }}
                    </td>
                    <td class="n">{{ $x['n'] }}</td>
                    <td class="n">{{ number_format($x['persen'], 1, ',', '.') }}%</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada keluhan untuk filter ini.</td></tr>
            @endforelse
        </table>

        @if ($keluhan->isNotEmpty())
            @php($atas = $keluhan->first())
            <p class="ket">
                <b>Evaluasi:</b> keluhan terbanyak adalah "{{ $atas['teks'] }}" ({{ number_format($atas['persen'], 1, ',', '.') }}% dari seluruh ulasan rating 1 dan 2).
                @if ($keluhan->count() > 1)
                    Disusul "{{ $keluhan[1]['teks'] }}" ({{ number_format($keluhan[1]['persen'], 1, ',', '.') }}%).
                @endif
                Keluhan yang paling sering muncul perlu diprioritaskan untuk perbaikan koleksi atau layanan.
            </p>
        @endif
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
const warna = @json($warnaKeluhan);

// angka jumlah ulasan di dalam irisan
const jumlahDiIrisan = {
    id: 'jumlahDiIrisan',
    afterDatasetsDraw(chart) {
        const ctx = chart.ctx;

        chart.getDatasetMeta(0).data.forEach((irisan, i) => {
            if (!chart.getDataVisibility(i)) return;

            const sudut = (irisan.startAngle + irisan.endAngle) / 2;
            const jarak = irisan.outerRadius * 0.72;
            const x = irisan.x + Math.cos(sudut) * jarak;
            const y = irisan.y + Math.sin(sudut) * jarak;

            ctx.save();
            ctx.fillStyle = '#2b2118';
            ctx.font = '13px sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            ctx.fillText(keluhan[i].n, x, y);
            ctx.restore();
        });
    }
};

// keterangan kanan: "Keluhan 1 : 45,0%"
function labelPersen(chart) {
    let total = 0;
    keluhan.forEach((k, i) => {
        if (chart.getDataVisibility(i)) total += Number(k.n);
    });

    return keluhan.map((k, i) => {
        const tampil = chart.getDataVisibility(i);
        const persen = tampil ? 100 * k.n / total : Number(k.persen);

        return {
            text: 'Keluhan ' + (i + 1) + ' : ' + persen.toFixed(1).replace('.', ',') + '%',
            fillStyle: warna[i],
            strokeStyle: warna[i],
            hidden: !tampil,
            index: i
        };
    });
}

new Chart(document.getElementById('cKeluhan'), {
    type: 'pie',
    data: {
        labels: keluhan.map((k) => k.teks),
        datasets: [{
            data: keluhan.map((k) => Number(k.n)),
            backgroundColor: warna,
            borderColor: '#fffdf9',
            borderWidth: 2
        }]
    },
    options: {
        maintainAspectRatio: false,
        layout: { padding: 10 },
        plugins: {
            legend: {
                position: 'right',
                labels: { boxWidth: 14, boxHeight: 14, generateLabels: labelPersen }
            },
            tooltip: {
                callbacks: {
                    title: (c) => keluhan[c[0].dataIndex].teks,
                    label: (c) => c.raw + ' ulasan'
                }
            }
        }
    },
    plugins: [jumlahDiIrisan]
});
</script>
@endsection