<?php
require __DIR__ . '/../config/db.php';

$total = db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
echo "Koneksi berhasil. Jumlah user: $total";