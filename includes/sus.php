<?php
// includes/sus.php - System Usability Scale (Brooke, 1996): pertanyaan, skor, interpretasi
// Dipakai oleh public/survey.php dan public/admin/sus_report.php

// Terjemahan mengacu pada adaptasi Bahasa Indonesia Sharfina & Santoso (2016).
// Nomor ganjil = pernyataan positif, nomor genap = pernyataan negatif.
const SUS_QUESTIONS = [
    1  => 'Saya berpikir akan menggunakan sistem ini lagi.',
    2  => 'Saya merasa sistem ini rumit untuk digunakan.',
    3  => 'Saya merasa sistem ini mudah digunakan.',
    4  => 'Saya membutuhkan bantuan dari orang lain atau teknisi dalam menggunakan sistem ini.',
    5  => 'Saya merasa fitur-fitur sistem ini berjalan dengan semestinya.',
    6  => 'Saya merasa ada banyak hal yang tidak konsisten (tidak serasi) pada sistem ini.',
    7  => 'Saya merasa orang lain akan memahami cara menggunakan sistem ini dengan cepat.',
    8  => 'Saya merasa sistem ini membingungkan.',
    9  => 'Saya merasa tidak ada hambatan dalam menggunakan sistem ini.',
    10 => 'Saya perlu membiasakan diri terlebih dahulu sebelum menggunakan sistem ini.',
];

const SUS_SCALE = [
    1 => 'Sangat Tidak Setuju',
    2 => 'Tidak Setuju',
    3 => 'Netral',
    4 => 'Setuju',
    5 => 'Sangat Setuju',
];

/**
 * Tabel sus_responses sudah dibuat? Jika belum, tampilkan pesan dan hentikan halaman
 * (daripada "Fatal error"). Tabel dibuat oleh database/migrations/2026_12_sus.sql.
 */
function sus_require_table(): void
{
    if (db()->query("SHOW TABLES LIKE 'sus_responses'")->fetchColumn() !== false) {
        return;
    }
    $pageTitle = t('Kuesioner');
    require __DIR__ . '/header.php';
    echo '<div class="alert alert-warning"><h1 class="h5"><i class="bi bi-exclamation-triangle"></i> ' . e(t('Fitur kuesioner belum aktif')) . '</h1>';
    if (has_permission('user.manage')) {
        echo '<p class="mb-0">Tabel database <code>sus_responses</code> belum dibuat. Buka phpMyAdmin, pilih database '
           . '<strong>' . e(DB_NAME) . '</strong>, tab <strong>SQL</strong>, lalu jalankan isi file '
           . '<code>database/migrations/2026_12_sus.sql</code>.</p>';
    } else {
        echo '<p class="mb-0">' . e(t('Kuesioner belum bisa diisi. Silakan hubungi administrator.')) . '</p>';
    }
    echo '</div>';
    require __DIR__ . '/footer.php';
    exit;
}

/**
 * Skor SUS 0-100 dari jawaban [1 => 1..5, ..., 10 => 1..5].
 * Item ganjil: skor - 1. Item genap: 5 - skor. Jumlah x 2,5.
 */
function sus_score(array $answers): float
{
    $sum = 0;
    foreach (SUS_QUESTIONS as $no => $_) {
        $value = (int) $answers[$no];
        $sum += $no % 2 === 1 ? $value - 1 : 5 - $value;
    }
    return $sum * 2.5;
}

/**
 * Interpretasi skor: grade, adjective rating, dan acceptability range.
 * Grade A-F: skala kurva Sauro & Lewis (2016) yang diringkas ke A-F.
 * Adjective: Bangor dkk. (2009) dengan batas skor dari Lewis & Sauro (2018).
 * Acceptability: Bangor dkk. (2008, 2009).
 */
function sus_interpretation(float $score): array
{
    $grade = $score >= 78.9 ? 'A' : ($score >= 72.6 ? 'B' : ($score >= 62.7 ? 'C' : ($score >= 51.7 ? 'D' : 'F')));

    if ($score > 84) {
        $adjective = 'Best Imaginable';
    } elseif ($score >= 80.8) {
        $adjective = 'Excellent';
    } elseif ($score >= 71.1) {
        $adjective = 'Good';
    } elseif ($score >= 51.7) {
        $adjective = 'OK';
    } elseif ($score > 25) {
        $adjective = 'Poor';
    } else {
        $adjective = 'Worst Imaginable';
    }

    $acceptability = $score > 70 ? 'Acceptable' : ($score >= 50 ? 'Marginal' : 'Not Acceptable');

    return ['grade' => $grade, 'adjective' => $adjective, 'acceptability' => $acceptability];
}
