<?php

declare(strict_types=1);

// Produces a standalone MySQL 8 import without writing to the catalog database.
$options = getopt('', ['catalog:', 'output:', 'app-db:', 'dw-db:']);
$catalog = $options['catalog'] ?? 'basdat_sumber';
$app = $options['app-db'] ?? 'basdat_demo';
$dw = $options['dw-db'] ?? 'basdat_dw_demo';
$output = $options['output'] ?? 'smart_reading_room_demo_2025_2026.sql';
$password = getenv('SRR_DEMO_ADMIN_PASSWORD');
$cutoff = '2026-12-12';
$tariff = 1000;

foreach ([$catalog, $app, $dw] as $database) {
    if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', $database)) {
        throw new InvalidArgumentException('Invalid database name.');
    }
}
if (count(array_unique([$catalog, $app, $dw])) !== 3) {
    throw new InvalidArgumentException('Use separate database names for the catalog, application and DW.');
}
if ($password === false || $password === '') {
    throw new InvalidArgumentException('Set SRR_DEMO_ADMIN_PASSWORD before running this script.');
}

$host = getenv('SRR_CATALOG_HOST') ?: '127.0.0.1';
$port = getenv('SRR_CATALOG_PORT') ?: '3306';
$user = getenv('SRR_CATALOG_USER') ?: 'root';
$source = new PDO("mysql:host=$host;port=$port;dbname=$catalog;charset=utf8mb4", $user, getenv('SRR_CATALOG_PASSWORD') ?: '', [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$source->exec("SET SESSION time_zone = '+07:00'");

function insertRows(string $table, array $rows): string
{
    if ($rows === []) {
        return '';
    }
    $columns = implode('`, `', array_keys($rows[0]));
    $values = [];
    foreach ($rows as $row) {
        $values[] = '('.implode(', ', array_map(static function ($value): string {
            if ($value === null) {
                return 'NULL';
            }
            return is_int($value) ? (string) $value : "'".str_replace("'", "''", (string) $value)."'";
        }, $row)).')';
    }
    return "INSERT INTO `$table` (`$columns`) VALUES\n".implode(",\n", $values).";\n";
}

$categories = $source->query('SELECT category_id, category_name FROM categories ORDER BY category_id')->fetchAll();
$authors = $source->query('SELECT author_id, author_name FROM authors ORDER BY author_id')->fetchAll();
$books = $source->query('SELECT book_id, category_id, title, publisher, publication_year, description, cover_image, location, stock, available_stock, is_active, created_by, created_at, updated_by, updated_at FROM books ORDER BY book_id')->fetchAll();
$bookAuthors = $source->query('SELECT book_id, author_id, urutan FROM book_authors ORDER BY book_id, author_id')->fetchAll();
$activeBooks = array_values(array_filter($books, fn ($book) => $book['is_active'] && $book['stock'] > 0));
if (count($activeBooks) < 13) {
    throw new RuntimeException('The current sample needs at least 13 active books with stock.');
}

$users = [];
$classes = ['X-1', 'X-2', 'XI IPA 1', 'XI IPS 1', 'XII IPA 1', 'XII IPS 1'];
$studentPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT);
for ($id = 1; $id <= 14; $id++) {
    $admin = $id <= 2;
    $login = $admin ? sprintf('ADM%03d', $id) : sprintf('2025%03d', $id - 2);
    $users[] = [
        'user_id' => $id,
        'role' => $admin ? 'Admin' : 'Peminjam',
        'borrower_type' => $admin ? null : 'Siswa',
        'nim_nip' => $login,
        'name' => $admin ? $login : sprintf('Siswa Demo %02d', $id - 2),
        'class' => $admin ? null : $classes[intdiv($id - 3, 2)],
        'email' => strtolower($login).'@smartreading.test',
        'password' => $admin ? password_hash($password, PASSWORD_BCRYPT) : $studentPassword,
        'created_at' => '2024-12-20 08:00:00',
    ];
}

$monthlyCounts = [2025 => [3, 4, 4, 5, 5, 3, 3, 7, 6, 5, 6, 4], 2026 => [6, 7, 11, 9, 7, 5, 6, 9, 11, 9, 9, 6]];
$loans = $reviews = $reviewed = $reservedStock = [];
$comments = [
    1 => ['Sulit diikuti dan contoh di beberapa bagian membingungkan.', 'Rasanya kurang cocok untuk pembaca pemula.'],
    2 => ['Topiknya menarik, tetapi penjelasannya terlalu singkat.', 'Bahasanya cukup berat dan contohnya masih kurang.'],
    3 => ['Lumayan buat bacaan tambahan.', 'Bagian awal jelas, bagian akhir perlu dibaca ulang.', 'Cukup membantu untuk mengenal topiknya.'],
    4 => ['Keren', 'Contohnya dekat dengan kehidupan sehari-hari.', 'Enak dibaca, terutama bagian latihan.', 'Menarik dan mudah diikuti.'],
    5 => ['Keren', 'Saya suka cara penulis menyusun penjelasannya.', 'Buku ini membantu saya memahami materi yang sebelumnya sulit.', 'Bagus sekali, saya akan merekomendasikannya.'],
];

foreach ($monthlyCounts as $year => $months) {
    foreach ($months as $offset => $count) {
        $month = $offset + 1;
        $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
        $lastMonth = $year === 2026 && $month === 12;
        $startBook = (($year - 2025) * 11 + $offset * 7) % count($activeBooks);
        for ($i = 0; $i < $count; $i++) {
            $id = count($loans) + 1;
            $repeatedBook = $year === 2025 && $month === 1 && $i <= 1;
            $book = $activeBooks[($startBook + ($repeatedBook ? 0 : $i)) % count($activeBooks)];
            $bookId = $book['book_id'];
            $borrower = 3 + (($id + $offset * 2) % 12);
            if ($i < 3) {
                for ($candidate = 0; $candidate < 12 && isset($reviewed[$borrower][$bookId]); $candidate++) {
                    $borrower = 3 + (($borrower - 3 + 1) % 12);
                }
                if (isset($reviewed[$borrower][$bookId])) {
                    throw new RuntimeException("No available reviewer for book $bookId without duplicating a review.");
                }
            }

            $day = $repeatedBook ? $i * 4 : ($lastMonth ? 0 : ($i * 2 + $offset) % 12);
            $request = $first->modify("+$day days");
            $due = $request->modify('+7 days');
            $lateDays = ! $lastMonth && ! $repeatedBook && $id % 6 === 0 ? 1 + $id % 5 : 0;
            $return = $lateDays > 0 ? $due->modify("+$lateDays days") : $request->modify('+3 days');
            $status = 'Dikembalikan';
            if ($lastMonth && in_array($i, [3, 4], true)) {
                $status = 'Dipinjam';
                $due = $i === 3 ? $first->modify('+7 days') : $first->modify('+14 days');
            } elseif ($lastMonth && $i === 5) {
                $status = 'Dikonfirmasi';
                $request = new DateTimeImmutable($cutoff);
            } elseif ($i >= 3 && $id % 9 === 0) {
                $status = 'Gagal';
            }

            $pickedUp = in_array($status, ['Dipinjam', 'Dikembalikan'], true);
            $returned = $status === 'Dikembalikan';
            $requestDate = $request->format('Y-m-d');
            $returnDate = $return->format('Y-m-d');
            $admin = 1 + $id % 2;
            $loans[] = [
                'loan_id' => $id, 'user_id' => $borrower, 'book_id' => $bookId,
                'request_date' => $requestDate.' 08:00:00', 'loan_date' => $pickedUp ? $requestDate : null,
                'due_date' => $pickedUp ? $due->format('Y-m-d') : null,
                'return_date' => $returned ? $returnDate : null, 'status' => $status,
                'approved_by' => $admin, 'approved_at' => $requestDate.' 09:00:00',
                'fine_paid_at' => $returned && $lateDays > 0 ? $returnDate.' 10:00:00' : null,
                'fine_paid_by' => $returned && $lateDays > 0 ? $admin : null,
            ];
            if (in_array($status, ['Dikonfirmasi', 'Dipinjam'], true)) {
                $reservedStock[$bookId] = ($reservedStock[$bookId] ?? 0) + 1;
            }
            if ($i < 3) {
                $rating = $repeatedBook ? 4 + $i : [4, 5, 3, 4, 2, 5, 1, 4, 3, 5][($id + $offset) % 10];
                $phrases = $comments[$rating];
                $reviews[] = [
                    'review_id' => count($reviews) + 1, 'user_id' => $borrower, 'book_id' => $bookId,
                    'rating' => $rating, 'review_text' => $repeatedBook ? 'Keren' : $phrases[($id + $offset * 3) % count($phrases)],
                    'created_at' => $returnDate.' 16:00:00',
                ];
                $reviewed[$borrower][$bookId] = true;
            }
        }
    }
}

foreach ($books as &$book) {
    // Retain the catalog but point staff references to the two accounts in the new database.
    $book['created_by'] = $book['created_by'] === null ? null : 1;
    $book['updated_by'] = $book['updated_by'] === null ? null : 2;
    $book['available_stock'] = (int) $book['stock'] - ($reservedStock[$book['book_id']] ?? 0);
}
unset($book);

$sqlDir = dirname(__DIR__).'/docs/data-warehouse/sql/';
$sourceSql = file_get_contents($sqlDir.'02_basdat_sumber.sql');
$ddlSql = file_get_contents($sqlDir.'01_ddl_data_warehouse.sql');
$etlSql = file_get_contents($sqlDir.'03_etl_data_warehouse.sql');
$viewsSql = file_get_contents($sqlDir.'05_view_dashboard.sql');
$revisionSql = file_get_contents($sqlDir.'06_revisi_dashboard.sql');

$schema = strstr(strstr($sourceSql, 'CREATE TABLE users ('), 'INSERT INTO users', true);
// The package creates empty schemas first; it has no DROP DATABASE or TRUNCATE statements.
$dwTables = strstr($ddlSql, 'CREATE TABLE dim_waktu (');
$etl = strstr(strstr($etlSql, '-- A. TRANSFORMASI BERSAMA'), '-- E. REKONSILIASI', true);
$etl = str_replace('basdat_sumber.', "`$app`.", $etl);
$views = str_replace('USE basdat_dw;', "USE `$dw`;", strstr($viewsSql, '-- CEK LOLOS:', true));
$textView = str_replace(['USE basdat_dw;', 'basdat_sumber.'], ["USE `$dw`;", "`$app`."], strstr($revisionSql, '-- DW 3:', true));

$bundle = "-- Smart Reading Room demo, MySQL 8 (katalog: $catalog).\n"
    ."-- Import into new schemas. Do not use a client that continues after SQL errors.\n"
    ."SET NAMES utf8mb4;\nSET SESSION time_zone = '+07:00';\n"
    ."SET @demo_previous_sql_mode = @@SESSION.sql_mode;\n"
    ."SET SESSION sql_mode = CONCAT_WS(',', NULLIF(@demo_previous_sql_mode, ''), 'NO_BACKSLASH_ESCAPES');\n"
    ."CREATE DATABASE `$app` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;\n"
    ."CREATE DATABASE `$dw` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;\nUSE `$app`;\n"
    .$schema
    .insertRows('users', $users).insertRows('categories', $categories).insertRows('authors', $authors)
    .insertRows('books', $books).insertRows('book_authors', $bookAuthors)
    .insertRows('loans', $loans).insertRows('reviews', $reviews)
    ."\nUSE `$dw`;\n".$dwTables."\nSET @tgl_etl = DATE '$cutoff';\nSET @tarif_denda = $tariff;\n"
    ."SET SESSION cte_max_recursion_depth = 5000;\n".$etl.$views.$textView
    ."\nSET SESSION sql_mode = @demo_previous_sql_mode;\n";

if (file_put_contents($output, $bundle) === false) {
    throw new RuntimeException('Could not write the SQL package.');
}
printf("%s | %d buku | %d kategori | %d akun | %d peminjaman | %d ulasan\n", $output, count($books), count($categories), count($users), count($loans), count($reviews));
