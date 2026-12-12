@extends('layouts.admin')

@section('title', 'Dashboard Data Warehouse')

@section('content')
@include('admin.dw._atas')

<div class="panel">
    <h3>Tren Peminjaman Berhasil per Bulan</h3>
    <div class="cv"><canvas id="cTren"></canvas></div>
</div>

<div class="panel">
    <h3>
        @if ($perBuku)
            Peminjaman per judul dan kelas di kategori {{ $f['kategori'] }}
        @else
            Data peminjaman per kategori buku dan kelas
        @endif
        @if (count($stack) === 1)
            ({{ $stack[0]['label'] }})
        @endif
    </h3>
    @if ($stack)
        <div style="overflow-x: auto">
            <div class="cv" style="min-width: 600px; height: {{ max(270, 56 * $labelPeminjaman->count() + 112) }}px">
                <canvas id="cKategori"></canvas>
            </div>
        </div>
    @else
        <p class="ket">Tidak ada data peminjaman untuk filter ini.</p>
    @endif
</div>

<div class="panel">
    <section aria-labelledby="judul-buku-terpopuler">
        <h3 id="judul-buku-terpopuler">
            @if ($perBuku)
                10 buku terpopuler di kategori {{ $f['kategori'] }}
            @else
                10 buku terpopuler
            @endif
        </h3>
        <table aria-labelledby="judul-buku-terpopuler">
            <tr><th scope="col">#</th><th scope="col">Judul</th><th scope="col">Kategori</th><th scope="col" class="n">Dipinjam</th></tr>
            @forelse ($buku as $i => $b)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $b->judul }}</td>
                    <td>{{ $b->kategori }}</td>
                    <td class="n">{{ number_format($b->berhasil, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Tidak ada data untuk filter ini.</td></tr>
            @endforelse
        </table>
    </section>

    <section aria-labelledby="judul-ringkasan-kategori" style="margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--garis)">
        <h3 id="judul-ringkasan-kategori">
            @if ($perBuku)
                Peminjaman kategori terpilih ({{ $f['kategori'] }}) per {{ $ringkasanPerKelas ? 'kelas di ' . $f['tingkat'] : 'tingkat' }}
            @elseif ($ringkasanPerKelas)
                Kategori favorit tiap kelas di {{ $f['tingkat'] }}
            @else
                Kategori favorit tiap tingkat
            @endif
        </h3>
        <table aria-labelledby="judul-ringkasan-kategori">
            <tr><th scope="col">{{ $ringkasanPerKelas ? 'Kelas' : 'Tingkat' }}</th><th scope="col">{{ $perBuku ? 'Kategori' : 'Kategori favorit' }}</th><th scope="col" class="n">Dipinjam</th></tr>
            @forelse ($ringkasanKategori as $x)
                <tr>
                    <td>{{ $x->kelompok }}</td>
                    <td>{{ $x->kategori ?? '—' }}</td>
                    <td class="n">{{ number_format($x->dipinjam, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Tidak ada data untuk filter ini.</td></tr>
            @endforelse
        </table>
    </section>
</div>

@include('admin.dw._bawah')
<script>
new Chart(document.getElementById('cTren'), {
    type: 'bar',
    data: {
        labels: ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'],
        datasets: @json($perTahun).map((t, i) => ds(String(t.tahun), t.data, i))
    },
    options: { maintainAspectRatio: false, scales: { y: { beginAtZero: true, title: { display: true, text: 'Jumlah peminjaman' } } } }
});

@if ($stack)
const formatJumlahPeminjaman = new Intl.NumberFormat('id-ID');
const seriPeminjaman = @json($stack);
const kelasTunggal = seriPeminjaman.length === 1;
const datasetPeminjaman = seriPeminjaman.map((seri, i) => {
    if (!kelasTunggal) return ds(seri.label, seri.data, i);

    const warnaBatang = seri.data.map((_, indeks) =>
        PAL[indeks] ?? `hsl(${(indeks * 137.508) % 360} 42% 74%)`
    );
    return ds(seri.label, seri.data, i, { backgroundColor: warnaBatang, borderColor: warnaBatang });
});

const jumlahDalamSegmen = {
    id: 'jumlahDalamSegmen',
    afterDatasetsDraw(chart) {
        const { ctx } = chart;
        ctx.save();
        ctx.font = '600 13px sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';

        chart.getSortedVisibleDatasetMetas().forEach(({ index, data }) => {
            const dataset = chart.data.datasets[index];

            data.forEach(({ x, y, base, height }, i) => {
                const nilai = dataset.data[i];
                if (nilai <= 0 || height < 15) return;

                const angka = formatJumlahPeminjaman.format(nilai);
                if (Math.abs(x - base) >= ctx.measureText(angka).width + 6) {
                    const warna = kelasTunggal ? dataset.backgroundColor[i] : dataset.backgroundColor;
                    ctx.fillStyle = [PAL[2], PAL[8]].includes(warna) ? '#fff' : '#211a12';
                    ctx.fillText(angka, (x + base) / 2, y);
                }
            });
        });

        ctx.restore();
    }
};

new Chart(document.getElementById('cKategori'), {
    type: 'bar',
    data: {
        labels: @json($labelPeminjaman),
        datasets: datasetPeminjaman
    },
    options: {
        indexAxis: 'y',
        maintainAspectRatio: false,
        plugins: { legend: { display: !kelasTunggal } },
        datasets: { bar: { categoryPercentage: 0.9, barPercentage: 1, maxBarThickness: 44 } },
        scales: {
            x: { stacked: true, beginAtZero: true, ticks: { precision: 0 } },
            y: {
                stacked: true,
                grid: { display: false },
                ticks: {
                    autoSkip: false,
                    callback(value) {
                        const label = this.getLabelForValue(value);
                        return label.length > 36 ? `${label.slice(0, 35).trimEnd()}…` : label;
                    }
                }
            }
        }
    },
    plugins: [jumlahDalamSegmen]
});
@endif
</script>
@endsection
