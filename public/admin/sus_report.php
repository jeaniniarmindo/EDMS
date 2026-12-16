<?php
// public/admin/sus_report.php - rekap hasil kuesioner SUS + export CSV
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/sus.php';
require_permission('user.manage');
sus_require_table();

// Responden ditampilkan anonim (R01, R02, ...) berurutan sesuai waktu mengisi
$rows = db()->query(
    "SELECT s.*, d.name AS department,
            COALESCE((SELECT GROUP_CONCAT(r.name ORDER BY r.id SEPARATOR ', ')
                      FROM roles r JOIN role_user ru ON ru.role_id = r.id WHERE ru.user_id = s.user_id), '-') AS role
     FROM sus_responses s
     JOIN users u ON u.id = s.user_id
     LEFT JOIN departments d ON d.id = u.department_id
     ORDER BY s.created_at, s.id"
)->fetchAll();
foreach ($rows as $i => &$r) {
    $r['code'] = sprintf('R%02d', $i + 1);
}
unset($r);

/* ----- Export CSV ----- */
if (($_GET['export'] ?? '') === 'csv') {
    audit_log('sus_export', null, ['responses' => count($rows)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hasil_sus_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
    fputcsv($out, array_merge(['responden', 'role', 'departemen'],
        array_map(fn($n) => 'Q' . $n, array_keys(SUS_QUESTIONS)), ['skor_sus', 'komentar', 'waktu']));
    foreach ($rows as $r) {
        $line = [$r['code'], $r['role'], $r['department'] ?? '-'];
        foreach (array_keys(SUS_QUESTIONS) as $n) {
            $line[] = (int) $r['q' . $n];
        }
        $line[] = number_format((float) $r['score'], 1, '.', '');
        $line[] = $r['comment'] ?? '';
        $line[] = $r['created_at'];
        fputcsv($out, $line);
    }
    fclose($out);
    exit;
}

/* ----- Rekap ----- */
$total = count($rows);
$average = $total ? array_sum(array_column($rows, 'score')) / $total : 0.0;
$info = sus_interpretation($average);

$perQuestion = [];
foreach (array_keys(SUS_QUESTIONS) as $n) {
    $perQuestion[$n] = $total ? array_sum(array_column($rows, 'q' . $n)) / $total : 0.0;
}

$perRole = [];
foreach ($rows as $r) {
    $perRole[$r['role']][] = (float) $r['score'];
}
ksort($perRole);

$comments = array_filter($rows, fn($r) => trim((string) $r['comment']) !== '');

function sus_num(float $value, int $decimals = 1): string
{
    return number_format($value, $decimals, ',', '.');
}

$pageTitle = t('Hasil SUS');
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h4 mb-0"><?= e(t('Hasil kuesioner SUS')) ?></h1>
  <?php if ($total): ?>
    <a class="btn btn-outline-success" href="<?= BASE_URL ?>/admin/sus_report.php?export=csv"><i class="bi bi-filetype-csv"></i> <?= e(t('Export CSV')) ?></a>
  <?php endif; ?>
</div>

<?php if (!$total): ?>
  <div class="card shadow-sm">
    <div class="card-body text-center text-muted py-5">
      <i class="bi bi-clipboard-data fs-1"></i>
      <p class="mt-2 mb-0"><?= e(t('Belum ada responden. User dapat mengisi kuesioner lewat menu nama user → Kuesioner.')) ?></p>
    </div>
  </div>
<?php else: ?>
  <div class="row g-3 mb-3">
    <?php foreach ([
        ['Jumlah responden', (string) $total, 'primary'],
        ['Rata-rata skor SUS', sus_num($average), $average >= 68 ? 'success' : 'warning'],
        ['Grade', $info['grade'], 'secondary'],
        ['Adjective / Acceptability', $info['adjective'] . ' · ' . $info['acceptability'], 'secondary'],
    ] as [$label, $value, $color]): ?>
      <div class="col-6 col-lg-3">
        <div class="card shadow-sm h-100">
          <div class="card-body">
            <div class="small text-muted"><?= e(t($label)) ?></div>
            <div class="fs-4 fw-semibold text-<?= $color ?>"><?= e($value) ?></div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="small text-muted">
    <?= e(t('Rata-rata skor SUS secara umum adalah 68 (persentil ke-50). Skor di atas 68 berarti kegunaan di atas rata-rata.')) ?>
  </p>

  <div class="row g-3">
    <div class="col-lg-8">
      <div class="card shadow-sm">
        <div class="card-header bg-white fw-semibold"><?= e(t('Rata-rata per pernyataan (skala 1-5)')) ?></div>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th><?= e(t('No')) ?></th><th><?= e(t('Pernyataan')) ?></th><th><?= e(t('Sifat')) ?></th><th class="text-end"><?= e(t('Rata-rata')) ?></th></tr></thead>
            <tbody>
            <?php foreach (SUS_QUESTIONS as $n => $q): ?>
              <tr>
                <td><?= $n ?></td>
                <td class="small"><?= e(t($q)) ?></td>
                <td class="small"><?= $n % 2 ? '<span class="text-success">' . e(t('Positif')) . '</span>' : '<span class="text-danger">' . e(t('Negatif')) . '</span>' ?></td>
                <td class="text-end fw-semibold"><?= sus_num($perQuestion[$n], 2) ?></td>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="card-body small text-muted py-2"><?= e(t('Pernyataan positif: makin tinggi makin baik. Pernyataan negatif: makin rendah makin baik.')) ?></div>
      </div>
    </div>

    <div class="col-lg-4">
      <div class="card shadow-sm mb-3">
        <div class="card-header bg-white fw-semibold"><?= e(t('Rata-rata per role')) ?></div>
        <ul class="list-group list-group-flush">
          <?php foreach ($perRole as $role => $scores): ?>
            <li class="list-group-item d-flex justify-content-between">
              <span><?= e($role) ?> <span class="text-muted small">(<?= count($scores) ?>)</span></span>
              <span class="fw-semibold"><?= sus_num(array_sum($scores) / count($scores)) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>

  <div class="card shadow-sm mt-3">
    <div class="card-header bg-white fw-semibold"><?= e(t('Komentar responden')) ?> (<?= count($comments) ?>)</div>
    <?php if (!$comments): ?>
      <div class="card-body text-muted small"><?= e(t('Belum ada komentar.')) ?></div>
    <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($comments as $r): ?>
          <li class="list-group-item">
            <div class="small text-muted"><?= e($r['code']) ?> · <?= e($r['role']) ?> · <?= e(t('skor')) ?> <?= sus_num((float) $r['score']) ?></div>
            <div><?= nl2br(e($r['comment'])) ?></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>

  <div class="card shadow-sm mt-3">
    <div class="card-header bg-white fw-semibold"><?= e(t('Skor per responden')) ?></div>
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0 text-center">
        <thead class="table-light">
          <tr><th class="text-start"><?= e(t('Responden')) ?></th><th class="text-start"><?= e(t('Role')) ?></th>
            <?php foreach (array_keys(SUS_QUESTIONS) as $n): ?><th>Q<?= $n ?></th><?php endforeach; ?>
            <th><?= e(t('Skor')) ?></th></tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr>
            <td class="text-start"><?= e($r['code']) ?></td>
            <td class="text-start small"><?= e($r['role']) ?></td>
            <?php foreach (array_keys(SUS_QUESTIONS) as $n): ?><td><?= (int) $r['q' . $n] ?></td><?php endforeach; ?>
            <td class="fw-semibold"><?= sus_num((float) $r['score']) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
