<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

class RefreshDataWarehouse extends Command
{
    protected $signature = 'dw:refresh
        {--install-schedule : Install the daily MySQL event at 05:00 Asia/Jakarta}
        {--dry-run : Validate the new snapshot without publishing it}';

    protected $description = 'Refresh the Smart Reading Room data warehouse from the application database';

    // Parent tables come first for publication with foreign-key checks enabled.
    private const TABLES = [
        'dim_waktu', 'dim_buku_pinjam', 'dim_peminjam_pinjam', 'dim_status_pinjam',
        'dim_buku_ulasan', 'dim_pengulas', 'dim_rating', 'dim_kategori_buku',
        'dim_peminjam_kembali', 'dim_status_kembali',
        'fact_peminjaman', 'fact_ulasan', 'fact_keterlambatan',
    ];

    public function handle(): int
    {
        $source = DB::connection();
        $warehouse = DB::connection('dw');
        $sourceName = $source->getDatabaseName();
        $targetName = $warehouse->getDatabaseName();

        if ($source->getDriverName() !== 'mysql' || $warehouse->getDriverName() !== 'mysql'
            || $source->getConfig('host') !== $warehouse->getConfig('host')
            || (string) $source->getConfig('port') !== (string) $warehouse->getConfig('port')
            || $sourceName === $targetName || ! preg_match('/^[a-zA-Z0-9_]+$/D', $sourceName)) {
            throw new RuntimeException('ETL memerlukan dua database yang berbeda pada server MySQL yang sama.');
        }

        $pdo = $warehouse->getPdo();
        if ($this->option('install-schedule')) {
            $this->install($pdo, $sourceName, $targetName);
            $this->info('Jadwal MySQL aktif setiap hari pukul 05.00 WIB.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->runRefresh($pdo, $dryRun);

        if ($dryRun) {
            $this->info('Snapshot baru lolos rekonsiliasi. Belum dipublikasikan.');
        } else {
            $result = $pdo->query('SELECT finished_at, message FROM srr_dw_refresh_status WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
            $this->info($result['finished_at'].' WIB | '.$result['message']);
        }

        return self::SUCCESS;
    }

    private function runRefresh(PDO $pdo, bool $dryRun): void
    {
        $statement = $pdo->prepare('CALL srr_refresh_dw(?)');
        $statement->execute([(int) $dryRun]);
        $statement->closeCursor();
    }

    private function install(PDO $pdo, string $sourceName, string $targetName): void
    {
        if ($pdo->query('SELECT @@GLOBAL.event_scheduler')->fetchColumn() !== 'ON') {
            throw new RuntimeException('MySQL Event Scheduler harus aktif sebelum jadwal diinstal.');
        }

        $transforms = $this->transformations($sourceName);
        $lockName = 'srr_dw_'.substr(hash('sha256', $targetName), 0, 32);
        $tariff = (int) config('app.fine_per_day');
        $pdo->exec("SET SESSION time_zone = '+07:00'");
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS srr_dw_refresh_status (
                id TINYINT PRIMARY KEY,
                started_at DATETIME NOT NULL,
                finished_at DATETIME NOT NULL,
                status ENUM('success', 'failed') NOT NULL,
                message VARCHAR(512) NOT NULL
            ) ENGINE=InnoDB
            SQL);

        $createStage = implode("\n", array_map(
            fn ($table) => "CREATE TEMPORARY TABLE etl_$table LIKE $table;", self::TABLES));
        $cleanup = implode("\n", array_map(
            fn ($table) => "DROP TEMPORARY TABLE IF EXISTS $table;",
            array_merge(['tmp_kalender', 'tmp_peminjam'], array_map(fn ($table) => "etl_$table", self::TABLES))));
        $deleteSnapshot = implode("\n", array_map(fn ($table) => "DELETE FROM $table;", array_reverse(self::TABLES)));
        $publish = implode("\n", array_map(fn ($table) => "INSERT INTO $table SELECT * FROM etl_$table;", self::TABLES));

        $pdo->exec('DROP PROCEDURE IF EXISTS srr_refresh_dw');
        $pdo->exec(<<<ROUTINE
            CREATE PROCEDURE srr_refresh_dw(IN dry_run BOOLEAN)
            SQL SECURITY DEFINER
            BEGIN
                DECLARE has_lock INT DEFAULT 0;
                DECLARE started DATETIME;
                DECLARE failure VARCHAR(512);
                DECLARE loans_count, reviews_count, returns_count BIGINT;
                DECLARE source_loans, source_reviews, source_returns BIGINT;
                DECLARE calendar_depth INT;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    GET DIAGNOSTICS CONDITION 1 failure = MESSAGE_TEXT;
                    IF has_lock = 1 THEN
                        ROLLBACK;
                        $cleanup
                        IF NOT dry_run THEN
                            REPLACE INTO srr_dw_refresh_status
                            VALUES (1, started, NOW(), 'failed', failure);
                        END IF;
                        DO RELEASE_LOCK('$lockName');
                    END IF;
                    RESIGNAL;
                END;

                SET SESSION time_zone = '+07:00';
                SET started = NOW();
                SET has_lock = GET_LOCK('$lockName', 0);
                IF COALESCE(has_lock, 0) <> 1 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Refresh DW sedang berjalan.';
                END IF;

                $createStage
                SET @tgl_etl = CURRENT_DATE(), @tarif_denda = $tariff;
                SET @akhir_kalender = MAKEDATE(GREATEST(YEAR(@tgl_etl) + 3, 2029), 1) - INTERVAL 1 DAY;
                SET calendar_depth = DATEDIFF(@akhir_kalender, DATE '2025-01-01') + 2;
                SET SESSION cte_max_recursion_depth = calendar_depth;
                $transforms

                SELECT
                    (SELECT COUNT(*) FROM etl_fact_peminjaman),
                    (SELECT COUNT(*) FROM etl_fact_ulasan),
                    (SELECT COUNT(*) FROM etl_fact_keterlambatan),
                    (SELECT COUNT(*) FROM `$sourceName`.loans l JOIN etl_dim_peminjam_pinjam p USING (user_id)),
                    (SELECT COUNT(*) FROM `$sourceName`.reviews r JOIN etl_dim_pengulas p USING (user_id)
                        WHERE r.rating BETWEEN 1 AND 5),
                    (SELECT COUNT(*) FROM `$sourceName`.loans l JOIN etl_dim_peminjam_kembali p USING (user_id)
                        WHERE l.due_date IS NOT NULL AND ((l.status = 'Dikembalikan' AND l.return_date IS NOT NULL)
                            OR (l.status = 'Dipinjam' AND l.due_date < @tgl_etl)))
                INTO loans_count, reviews_count, returns_count, source_loans, source_reviews, source_returns;

                IF loans_count <> source_loans OR reviews_count <> source_reviews OR returns_count <> source_returns THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Rekonsiliasi ETL gagal. Snapshot sebelumnya tetap tersedia.';
                END IF;

                IF NOT dry_run THEN
                    START TRANSACTION;
                    $deleteSnapshot
                    $publish
                    REPLACE INTO srr_dw_refresh_status VALUES (1, started, NOW(), 'success',
                        CONCAT('Peminjaman ', loans_count, ', ulasan ', reviews_count,
                               ', pengembalian dinilai ', returns_count, '.'));
                    COMMIT;
                END IF;
                $cleanup
                DO RELEASE_LOCK('$lockName');
            END
            ROUTINE);

        $this->runRefresh($pdo, true);

        $exists = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.EVENTS
            WHERE EVENT_SCHEMA = DATABASE() AND EVENT_NAME = 'srr_dw_daily'")->fetchColumn();
        $verb = $exists ? 'ALTER' : 'CREATE';
        $pdo->exec(<<<EVENT_SQL
            $verb EVENT srr_dw_daily
            ON SCHEDULE EVERY 1 DAY
            STARTS TIMESTAMP(CURRENT_DATE(), '05:00:00')
                   + INTERVAL (CURRENT_TIME() >= '05:00:00') DAY
            ENABLE
            DO CALL srr_refresh_dw(FALSE)
            EVENT_SQL);
    }

    private function transformations(string $sourceName): string
    {
        // Use the reference transformations and omit its standalone TRUNCATE and validation blocks.
        $reference = file_get_contents(base_path('docs/data-warehouse/sql/03_etl_data_warehouse.sql'));
        $parts = preg_split('/^-- [AE]\. (?:TRANSFORMASI BERSAMA|REKONSILIASI).*$/m', $reference ?: '');
        if (count($parts) !== 3) {
            throw new RuntimeException('Bagian transformasi ETL tidak ditemukan.');
        }
        $sql = preg_replace('/^\s*--[^\r\n]*$/m', '', $parts[1]);
        $sql = str_replace(['basdat_sumber.', "DATE '2028-12-31'"], ["$sourceName.", '@akhir_kalender'], $sql);

        return preg_replace('/\b(' . implode('|', self::TABLES) . ')\b/', 'etl_$1', $sql);
    }
}
