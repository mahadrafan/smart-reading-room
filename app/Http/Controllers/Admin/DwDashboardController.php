<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard analitik data warehouse (hanya membaca koneksi 'dw' = basdat_dw).
 * Semua angka berasal dari view di sql/05_view_dashboard.sql.
 * Rata-rata dan persen selalu dihitung SUM / SUM, bukan rata-rata dari rata-rata.
 */
class DwDashboardController extends Controller
{
    private const FILTER = ['tahun', 'kuartal', 'kategori', 'tingkat', 'kelas'];

    // ---------- util ----------

    private function dw()
    {
        return DB::connection('dw');
    }

    private function filter(Request $r): array
    {
        $f = [];
        foreach (self::FILTER as $k) {
            $f[$k] = $r->query($k);
        }

        if (($f['kelas'] ?? '') !== '') {
            $tingkat = $this->opsiRingkasan()->where('kelas', $f['kelas'])->distinct()->pluck('tingkat');
            if ($tingkat->count() === 1) {
                $f['tingkat'] = $tingkat->first();
            }
        }

        return $f;
    }

    /** Query dasar ke satu view dengan filter global diterapkan. */
    private function dari(string $view, array $f)
    {
        $q = $this->dw()->table($view);
        foreach ($f as $k => $v) {
            if ($v !== null && $v !== '') {
                $q->where($k, $v);
            }
        }
        return $q;
    }

    private function opsiRingkasan()
    {
        return $this->dw()->table('v_ringkasan_bulanan')->where('tahun', '>', 0);
    }

    private function opsi(array $f): array
    {
        $v = fn () => $this->opsiRingkasan();

        return [
            'tahun'    => $v()->distinct()->orderBy('tahun')->pluck('tahun'),
            'kuartal'  => $v()->distinct()->orderBy('kuartal')->pluck('kuartal'),
            'kategori' => $v()->distinct()->orderBy('kategori')->pluck('kategori'),
            'tingkat'  => $v()->when($f['kelas'], fn ($q, $kelas) => $q->where('kelas', $kelas))
                ->distinct()->orderBy('tingkat')->pluck('tingkat'),
            'kelas'    => $v()->when($f['tingkat'], fn ($q, $tingkat) => $q->where('tingkat', $tingkat))
                ->distinct()->orderBy('kelas')->pluck('kelas'),
        ];
    }

    private function tampil(string $view, array $f, array $data)
    {
        return view($view, $data + [
            'f'    => $f,
            'opsi' => $this->opsi($f),
        ]);
    }

    private function ints($koleksi)
    {
        return $koleksi->map(fn ($v) => (int) $v)->values();
    }

    private function labelBulan($baris)
    {
        return $baris->map(fn ($b) => sprintf('%04d-%02d', $b->tahun, $b->bulan))->values();
    }

    private function persen($bagian, $total, int $desimal = 1)
    {
        return $total > 0 ? round(100 * $bagian / $total, $desimal) : 0;
    }

    // ---------- halaman ringkasan ----------

    public function index(Request $r)
    {
        $f = $this->filter($r);

        $t = $this->dari('v_ringkasan_bulanan', $f)->selectRaw(
            'COALESCE(SUM(pengajuan),0) pengajuan, COALESCE(SUM(berhasil),0) berhasil,
             COALESCE(SUM(jumlah_ulasan),0) ulasan, COALESCE(SUM(total_rating),0) rating,
             COALESCE(SUM(kewajiban),0) kewajiban, COALESCE(SUM(terlambat),0) terlambat,
             COALESCE(SUM(total_denda),0) denda'
        )->first();

        $kpi = [
            'berhasil'         => (int) $t->berhasil,
            'persen_berhasil'  => $this->persen($t->berhasil, $t->pengajuan),
            'rata_rating'      => $t->ulasan > 0 ? round($t->rating / $t->ulasan, 2) : 0,
            'total_rating'     => (int) $t->rating,
            'jumlah_ulasan'    => (int) $t->ulasan,
            'terlambat'        => (int) $t->terlambat,
            'dinilai'          => (int) $t->kewajiban,
            'persen_terlambat' => $this->persen($t->terlambat, $t->kewajiban),
            'denda'            => (int) $t->denda,
        ];

        return $this->tampil('admin.dw.ringkasan', $f, [
            'kpi'   => $kpi,
            'total' => [(int) $t->pengajuan, (int) $t->ulasan, (int) $t->terlambat],
        ]);
    }

    // ---------- DW 1: peminjaman ----------

    public function peminjaman(Request $r)
    {
        $f = $this->filter($r);
        $perBuku = ($f['kategori'] ?? '') !== '';
        $ringkasanPerKelas = ($f['tingkat'] ?? '') !== '';

        $tren = $this->dari('v_peminjaman_bulanan', $f)->where('tahun', '>', 0)
            ->selectRaw('tahun, bulan, SUM(pengajuan) pengajuan, SUM(berhasil) berhasil, SUM(gagal) gagal')
            ->groupBy('tahun', 'bulan')->orderBy('tahun')->orderBy('bulan')->get();

        // pisahkan data per tahun, sumbu X = Januari sampai Desember
        $perTahun = [];
        foreach ($tren->groupBy('tahun') as $tahun => $baris) {
            $data = array_fill(0, 12, null);
            foreach ($baris as $b) {
                $data[$b->bulan - 1] = (int) $b->berhasil;
            }
            $perTahun[] = ['tahun' => $tahun, 'data' => $data];
        }

        $sumber = $perBuku ? 'v_buku_populer' : 'v_peminjaman_bulanan';
        $kolomBaris = $perBuku ? 'book_id' : 'kategori';
        $rincian = $this->dari($sumber, $f)
            ->selectRaw("{$kolomBaris} as baris, kelas, SUM(berhasil) as berhasil")
            ->groupBy($kolomBaris, 'kelas')->orderBy($kolomBaris)->get();

        if ($perBuku) {
            $labelPeminjaman = $this->dw()->table('dim_buku_pinjam')
                ->where('nama_kategori', $f['kategori'])
                ->orderBy('judul')->orderBy('book_id')->pluck('judul', 'book_id');
        } else {
            $labelPeminjaman = $rincian->pluck('baris', 'baris');
        }

        $totalPeminjamanPerBaris = $rincian->groupBy('baris')->map->sum('berhasil');
        $labelPeminjaman = $labelPeminjaman->sortByDesc(
            fn ($label, $id) => $totalPeminjamanPerBaris->get($id, 0)
        );

        $buku = $this->dari('v_buku_populer', $f)
            ->selectRaw('judul, kategori, CAST(SUM(berhasil) AS SIGNED) berhasil')
            ->groupBy('book_id', 'judul', 'kategori')
            ->when($perBuku, fn ($query) => $query->havingRaw('SUM(berhasil) > 0'))
            ->orderByDesc('berhasil')->orderBy('judul')->limit(10)->get();

        $daftarKelas = $this->dari('dim_peminjam_pinjam', [
            'tingkat' => $f['tingkat'],
            'kelas' => $f['kelas'],
        ])->distinct()->orderBy('kelas')->pluck('kelas');

        $stack = [];
        if ($rincian->isNotEmpty()) {
            $jumlahPerKelas = $rincian->groupBy('kelas')->map->pluck('berhasil', 'baris');

            $stack = $daftarKelas->map(function ($kelas) use ($jumlahPerKelas, $labelPeminjaman) {
                $jumlah = $jumlahPerKelas->get($kelas);

                return [
                    'label' => $kelas,
                    'data' => $labelPeminjaman->map(fn ($judul, $id) => (int) ($jumlah?->get($id) ?? 0))->values()->all(),
                ];
            })->all();
        }

        $kolomKelompok = $ringkasanPerKelas ? 'kelas' : 'tingkat';
        $jumlahKategori = $this->dari('v_peminjaman_bulanan', $f)
            ->selectRaw("{$kolomKelompok} as kelompok, kategori, CAST(SUM(berhasil) AS SIGNED) dipinjam")
            ->groupBy($kolomKelompok, 'kategori')
            ->when(! $perBuku, fn ($query) => $query->havingRaw('SUM(berhasil) > 0'))
            ->get();

        $ringkasanKategori = $perBuku
            ? $jumlahKategori->keyBy('kelompok')
            : $jumlahKategori->groupBy('kelompok')
                ->map(fn ($kategori) => $kategori->sortBy([['dipinjam', 'desc'], ['kategori', 'asc']])->first());

        if ($ringkasanPerKelas) {
            $ringkasanKategori = $daftarKelas->map(fn ($kelas) => $ringkasanKategori->get($kelas) ?? (object) [
                'kelompok' => $kelas,
                'kategori' => $f['kategori'] ?: null,
                'dipinjam' => 0,
            ]);
        }

        return $this->tampil('admin.dw.peminjaman', $f, [
            'perTahun'  => $perTahun,
            'perBuku'   => $perBuku,
            'labelPeminjaman' => $labelPeminjaman->values(),
            'stack'     => $stack,
            'buku'      => $buku,
            'ringkasanPerKelas' => $ringkasanPerKelas,
            'ringkasanKategori' => $ringkasanKategori->sortKeys()->values(),
        ]);
    }

    // ---------- DW 2: kepuasan ----------

    public function kepuasan(Request $r)
    {
        $f = $this->filter($r);
        $perBuku = ($f['kategori'] ?? '') !== '';

        $kolomRating = $perBuku ? 'judul' : 'kategori';
        $rataRating = $this->dari($perBuku ? 'v_ulasan_buku' : 'v_ulasan_bulanan', $f)
            ->select("$kolomRating as label")
            ->selectRaw('SUM(jumlah_ulasan) n, SUM(total_rating) r')
            ->groupBy($kolomRating)
            ->when($perBuku, fn ($q) => $q->groupBy('book_id'))
            ->orderBy($kolomRating)->get();

        $sebaran = $this->dari('v_rating_sebaran', $f)
            ->selectRaw('nilai, label_rating, SUM(jumlah_ulasan) n')
            ->groupBy('nilai', 'label_rating')->orderBy('nilai')->get();

        $ratingTeks = collect((array) $r->query('rating_teks'))
            ->filter(fn ($rating) => in_array($rating, ['1', '2', '3', '4', '5'], true))
            ->map(fn ($rating) => (int) $rating)->unique()->sort()->values()->all();
        $ratingRincian = $ratingTeks ?: range(1, 5);
        $ulasanTeks = $this->dari('v_ulasan_teks', $f)
            ->whereIn('v_ulasan_teks.rating', $ratingRincian);
        $semua = (clone $ulasanTeks)->count();
        $skalaRating = range(5, 1);
        $peringkatTeks = (clone $ulasanTeks)
            ->selectRaw('review_text, COUNT(*) n')
            ->groupBy('review_text')->orderByDesc('n')->orderBy('review_text')->limit(5);
        $peringkatDenganRating = clone $peringkatTeks;
        $kolomRincian = $perBuku ? 'v_ulasan_teks.judul' : 'v_ulasan_teks.kategori';
        $queryRincianTeks = $ulasanTeks
            ->joinSub($peringkatTeks, 'teratas', fn ($join) =>
                $join->whereRaw('v_ulasan_teks.review_text <=> teratas.review_text'))
            ->when($perBuku, fn ($q) => $q
                ->join('fact_ulasan as fakta', 'v_ulasan_teks.review_id', '=', 'fakta.review_id')
                ->groupBy('fakta.buku_ulasan_key'))
            ->select('teratas.review_text as teks', "$kolomRincian as nama")
            ->selectRaw('COUNT(*) AS jumlah')
            ->groupBy('teratas.review_text', $kolomRincian)
            ->orderByDesc('jumlah')->orderBy('nama');

        foreach ($skalaRating as $rating) {
            $jumlahUntukRating = "SUM(CASE WHEN v_ulasan_teks.rating = ? THEN 1 ELSE 0 END) AS rating_$rating";
            $peringkatDenganRating->selectRaw($jumlahUntukRating, [$rating]);
            if ($perBuku && in_array($rating, $ratingRincian, true)) {
                $queryRincianTeks->selectRaw($jumlahUntukRating, [$rating]);
            }
        }

        $teksTeratas = $peringkatDenganRating->get()
            ->map(fn ($x) => [
                'teks' => $x->review_text,
                'n' => (int) $x->n,
                'persen' => $this->persen($x->n, $semua),
                'jumlahPerRating' => array_combine($skalaRating, array_map(
                    fn ($rating) => (int) $x->{"rating_$rating"}, $skalaRating
                )),
            ]);
        $rincianTeks = $queryRincianTeks->get()
            ->groupBy(fn ($baris) => json_encode($baris->teks));

        return $this->tampil('admin.dw.kepuasan', $f, [
            'ratingLabel' => $rataRating->pluck('label'),
            'ratingRata'  => $rataRating->map(fn ($x) => round($x->r / $x->n, 2)),
            'sebaran'    => $sebaran,
            'teksTeratas' => $teksTeratas,
            'ratingTeks'  => $ratingTeks,
            'ratingRincian' => $ratingRincian,
            'rincianTeks' => $rincianTeks,
            'perBuku'     => $perBuku,
        ]);
    }

    // ---------- DW 3: keterlambatan ----------

    public function keterlambatan(Request $r)
    {
        $f = $this->filter($r);
        $perBuku = ($f['kategori'] ?? '') !== '';

        $t = $this->dari('v_keterlambatan_bulanan', $f)->selectRaw(
            'COALESCE(SUM(kewajiban),0) k, COALESCE(SUM(terlambat),0) l,
             COALESCE(SUM(total_hari_terlambat),0) h, COALESCE(SUM(total_denda),0) d'
        )->first();
        $kpi = [
            'terlambat'        => (int) $t->l,
            'persen_terlambat' => $this->persen($t->l, $t->k),
            'rata_hari'        => $t->l > 0 ? round($t->h / $t->l, 1) : 0,
            'denda'            => (int) $t->d,
        ];

        $bulan = $this->dari('v_keterlambatan_bulanan', $f)->where('tahun', '>', 0)
            ->selectRaw('tahun, bulan, SUM(kewajiban) k, SUM(terlambat) l')
            ->groupBy('tahun', 'bulan')->orderBy('tahun')->orderBy('bulan')->get();

        $distribusi = $perBuku
            ? $this->keterlambatanPerBuku($f)
            : $this->dari('v_keterlambatan_bulanan', $f)
                ->selectRaw('kategori AS nama, SUM(kewajiban) k, SUM(terlambat) l')
                ->groupBy('kategori')->orderBy('kategori');

        $distribusi = $distribusi->get()
            ->map(fn ($x) => ['nama' => $x->nama, 'persen' => $this->persen($x->l, $x->k), 'k' => (int) $x->k, 'l' => (int) $x->l])
            ->sortByDesc('persen')->values();

        $kelompok = $this->dari('v_keterlambatan_bulanan', $f)
            ->selectRaw('tingkat, kelas, SUM(kewajiban) k, SUM(terlambat) l, SUM(total_hari_terlambat) h, SUM(total_denda) d')
            ->groupBy('tingkat', 'kelas')->orderBy('tingkat')->orderBy('kelas')->get()
            ->map(fn ($x) => [
                'nama'      => $x->tingkat . ' · ' . $x->kelas,
                'kewajiban' => (int) $x->k,
                'terlambat' => (int) $x->l,
                'persen'    => $this->persen($x->l, $x->k),
                'rata_hari' => $x->l > 0 ? round($x->h / $x->l, 1) : 0,
                'denda'     => (int) $x->d,
            ])->values();

        $status = $this->dari('v_keterlambatan_status', $f)
            ->selectRaw('status_pengembalian, posisi_buku, status_denda, SUM(kewajiban) k, SUM(total_denda) d')
            ->groupBy('status_pengembalian', 'posisi_buku', 'status_denda')
            ->orderBy('status_pengembalian', 'desc')->orderBy('posisi_buku')->orderBy('status_denda')->get();

        return $this->tampil('admin.dw.keterlambatan', $f, [
            'kpi'       => $kpi,
            'label'     => $this->labelBulan($bulan),
            'persenBln' => $bulan->map(fn ($x) => $this->persen($x->l, $x->k))->values(),
            'bulanK'    => $this->ints($bulan->pluck('k')),
            'bulanL'    => $this->ints($bulan->pluck('l')),
            'distribusi' => $distribusi,
            'perBuku'   => $perBuku,
            'kelompok'  => $kelompok,
            'status'    => $status,
        ]);
    }

    private function keterlambatanPerBuku(array $f)
    {
        // Gunakan loan_id untuk mengambil buku dari snapshot DW 1 dan tanggal jatuh tempo dari DW 3.
        return $this->dw()->table('fact_keterlambatan as kembali')
            ->join('fact_peminjaman as pinjam', 'pinjam.loan_id', '=', 'kembali.loan_id')
            ->join('dim_buku_pinjam as buku', 'buku.buku_pinjam_key', '=', 'pinjam.buku_pinjam_key')
            ->join('dim_kategori_buku as kategori', 'kategori.kategori_key', '=', 'kembali.kategori_key')
            ->join('dim_waktu as waktu', 'waktu.waktu_key', '=', 'kembali.waktu_jatuh_tempo_key')
            ->join('dim_peminjam_kembali as peminjam', 'peminjam.peminjam_kembali_key', '=', 'kembali.peminjam_kembali_key')
            ->where(array_filter([
                'kategori.nama_kategori' => $f['kategori'],
                'waktu.tahun' => $f['tahun'],
                'waktu.kuartal' => $f['kuartal'],
                'peminjam.tingkat' => $f['tingkat'],
                'peminjam.kelas' => $f['kelas'],
            ], fn ($nilai) => $nilai !== null && $nilai !== ''))
            ->selectRaw('buku.judul AS nama, COUNT(*) k, SUM(kembali.flag_terlambat) l')
            ->groupBy('buku.buku_pinjam_key', 'buku.judul')->orderBy('buku.judul')->orderBy('buku.buku_pinjam_key');
    }
}
