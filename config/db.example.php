<?php
// config/db.example.php - CONTOH. Salin file ini menjadi config/db.php lalu sesuaikan isinya.

// Sesuaikan dengan XAMPP Anda (default: user root, password kosong)
define('DB_HOST', 'localhost');
define('DB_NAME', 'edms');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Set true saat development, false saat sudah online
define('APP_DEBUG', true);

// Lokasi pdftotext.exe (Poppler) untuk membaca isi PDF dengan akurat. Opsional.
// Kosongkan jika belum dipasang: aplikasi memakai pembaca PDF bawaan (kurang akurat).
// Contoh Windows: define('PDFTOTEXT_PATH', 'C:\\poppler\\Library\\bin\\pdftotext.exe');
define('PDFTOTEXT_PATH', '');

/**
 * Mengembalikan satu koneksi PDO yang dipakai ulang di seluruh aplikasi.
 * Pemakaian: $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // error jadi exception
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // hasil berupa array asosiatif
            PDO::ATTR_EMULATE_PREPARES   => false,                  // prepared statement asli (anti SQL injection)
        ];

        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            http_response_code(500);
            if (APP_DEBUG) {
                die('Koneksi database gagal: ' . $e->getMessage());
            }
            error_log($e->getMessage());
            die('Terjadi kesalahan pada server. Silakan coba lagi nanti.');
        }
    }

    return $pdo;
}