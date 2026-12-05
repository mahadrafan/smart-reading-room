-- Revisi dashboard DW. Jalankan sekali setelah 05_view_dashboard.sql.
USE basdat_dw;

-- DW 2: view teks ulasan (untuk top keluhan dan contoh ulasan)
CREATE OR REPLACE VIEW v_ulasan_teks AS
SELECT f.review_id, r.review_text, f.rating, r.created_at AS tanggal, b.judul,
       b.nama_kategori AS kategori, w.tahun, w.kuartal, p.tingkat, p.kelas
FROM fact_ulasan f
JOIN basdat_sumber.reviews r ON r.review_id = f.review_id
JOIN dim_waktu       w ON w.waktu_key       = f.waktu_ulasan_key
JOIN dim_buku_ulasan b ON b.buku_ulasan_key = f.buku_ulasan_key
JOIN dim_pengulas    p ON p.pengulas_key    = f.pengulas_key;

-- DW 3: buku yang sudah dikembalikan dianggap dendanya sudah lunas
UPDATE basdat_sumber.loans
SET fine_paid_at = TIMESTAMP(return_date, '12:00:00'),
    fine_paid_by = approved_by
WHERE return_date IS NOT NULL
  AND return_date > due_date
  AND fine_paid_at IS NULL;

-- status 3 (Sudah Kembali, Belum Lunas) dipindah ke status 2 (Sudah Kembali, Lunas)
UPDATE fact_keterlambatan SET status_kembali_key = 2 WHERE status_kembali_key = 3;
