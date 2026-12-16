<?php
// public/dashboard.php
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();

[$accessSql, $params] = document_access_sql();

// Jumlah dokumen per status (yang boleh dilihat user)
$stmt = db()->prepare("SELECT d.status, COUNT(*) AS total FROM documents d WHERE $accessSql GROUP BY d.status");
$stmt->execute($params);
$byStatus = array_column($stmt->fetchAll(), 'total', 'status');

$stmt = db()->prepare('SELECT COUNT(*) FROM documents WHERE owner_id = ?');
$stmt->execute([$user['id']]);
$myDocs = (int) $stmt->fetchColumn();

$stmt = db()->prepare(
    "SELECT d.id, d.title, d.status, d.updated_at, u.name AS owner_name
     FROM documents d LEFT JOIN users u ON u.id = d.owner_id
     WHERE $accessSql ORDER BY d.updated_at DESC LIMIT 5"
);
$stmt->execute($params);
$recent = $stmt->fetchAll();

// Kartu ringkasan: label, nilai, ikon, warna kotak ikon (class Tailwind berawalan tw:)
$cards = [
    ['Semua dokumen', array_sum($byStatus), 'bi-files', 'tw:bg-blue-50 tw:text-blue-600'],
    ['Dokumen saya', $myDocs, 'bi-person-badge', 'tw:bg-slate-100 tw:text-slate-600'],
    ['Dalam review', $byStatus['in_review'] ?? 0, 'bi-hourglass-split', 'tw:bg-amber-50 tw:text-amber-600'],
    ['Disetujui', $byStatus['approved'] ?? 0, 'bi-check-circle', 'tw:bg-emerald-50 tw:text-emerald-600'],
];

$hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = t($hari[(int) date('w')]) . ', ' . date('j') . ' ' . month_name((int) date('n')) . ' ' . date('Y');

// Teks untuk komponen React (grafik), sesuai bahasa aktif
$chartText = [];
foreach (['Grafik tidak bisa dimuat. Pastikan komputer terhubung ke internet (library React dimuat dari CDN).',
          'Klik untuk melihat daftar dokumen', 'Data aktivitas gagal dimuat. Muat ulang halaman.',
          'Tahun', 'Bulan', 'Semua bulan', 'Export CSV', 'Dokumen yang diupload / diupdate', 'Tampilkan setahun',
          'Waktu', 'Jenis', 'Dokumen', 'Versi', 'Catatan', 'Oleh', 'Tidak ada aktivitas pada periode ini.',
          'Hanya 200 aktivitas terbaru yang ditampilkan. Gunakan Export CSV untuk data lengkap.',
          'Upload', 'Update'] as $s) {
    $chartText[$s] = t($s);
}
$chartText['months'] = array_map('month_name', range(1, 12));

$pageTitle = t('Dashboard');
require __DIR__ . '/../includes/header.php';
?>
<!-- Desain dashboard memakai Tailwind CSS v4.3.3 (class tw:...) di atas Bootstrap -->
<div class="tw:rounded-2xl tw:bg-linear-to-r tw:from-blue-700 tw:to-indigo-600 tw:text-white tw:p-6 tw:mb-6 tw:shadow-lg
            tw:flex tw:flex-wrap tw:items-center tw:justify-between tw:gap-4">
  <div>
    <div class="tw:text-sm tw:text-blue-100"><?= e($today) ?></div>
    <h1 class="tw:text-2xl tw:font-semibold tw:mt-1 tw:mb-0"><?= e(t('Selamat datang, {name}', ['name' => $user['name']])) ?></h1>
    <div class="tw:text-sm tw:text-blue-100 tw:mt-1"><?= e(t('Ringkasan dokumen yang dapat Anda akses.')) ?></div>
  </div>
  <div class="tw:flex tw:flex-wrap tw:gap-2">
    <?php if (has_permission('document.upload')): ?>
      <a href="<?= BASE_URL ?>/upload.php"
         class="tw:inline-flex tw:items-center tw:gap-2 tw:rounded-xl tw:bg-white tw:px-4 tw:py-2 tw:text-sm tw:font-medium tw:text-blue-700 tw:no-underline tw:shadow tw:hover:bg-blue-50">
        <i class="bi bi-upload"></i> <?= e(t('Upload dokumen')) ?>
      </a>
    <?php endif; ?>
    <a href="<?= BASE_URL ?>/search.php"
       class="tw:inline-flex tw:items-center tw:gap-2 tw:rounded-xl tw:border tw:border-white/40 tw:px-4 tw:py-2 tw:text-sm tw:font-medium tw:text-white tw:no-underline tw:hover:bg-white/10">
      <i class="bi bi-search"></i> <?= e(t('Cari dokumen')) ?>
    </a>
  </div>
</div>

<div class="tw:grid tw:grid-cols-2 tw:lg:grid-cols-4 tw:gap-4 tw:mb-6">
  <?php foreach ($cards as [$label, $value, $icon, $tone]): ?>
  <div class="tw:rounded-2xl tw:bg-white tw:p-5 tw:shadow-sm tw:ring-1 tw:ring-slate-200 tw:flex tw:items-center tw:gap-4
              tw:transition tw:hover:shadow-md tw:hover:-translate-y-0.5">
    <div class="tw:flex tw:h-12 tw:w-12 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-xl tw:text-2xl <?= $tone ?>">
      <i class="bi <?= $icon ?>"></i>
    </div>
    <div>
      <div class="tw:text-2xl tw:font-bold tw:text-slate-900 tw:leading-tight"><?= (int) $value ?></div>
      <div class="tw:text-sm tw:text-slate-500"><?= e(t($label)) ?></div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<div class="tw:rounded-2xl tw:bg-white tw:shadow-sm tw:ring-1 tw:ring-slate-200 tw:mb-6">
  <div class="tw:border-b tw:border-slate-200 tw:px-5 tw:py-4">
    <div class="tw:font-semibold tw:text-slate-900"><i class="bi bi-graph-up tw:text-blue-600"></i> <?= e(t('Aktivitas dokumen per bulan')) ?></div>
    <div class="tw:text-sm tw:text-slate-500"><?= e(t('Upload = dokumen baru (v1). Update = versi baru, restore, atau edit data dokumen. Klik titik pada grafik untuk melihat dokumennya.')) ?></div>
  </div>
  <div class="tw:p-5">
    <div id="activity-chart"
         data-api="<?= BASE_URL ?>/api/dashboard_activity.php"
         data-doc-url="<?= BASE_URL ?>/document.php?id="
         data-year="<?= (int) date('Y') ?>"
         data-i18n="<?= e(json_encode($chartText, JSON_UNESCAPED_UNICODE)) ?>">
      <div class="tw:text-sm tw:text-slate-500"><?= e(t('Memuat grafik...')) ?></div>
    </div>
  </div>
</div>

<!-- React + Recharts dari CDN (butuh internet), lalu komponen grafik -->
<script src="https://cdn.jsdelivr.net/npm/react@18.3.1/umd/react.production.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/react-dom@18.3.1/umd/react-dom.production.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/prop-types@15.8.1/prop-types.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/recharts@2.12.7/umd/Recharts.js"></script>
<script src="https://cdn.jsdelivr.net/npm/htm@3.1.1/dist/htm.umd.js"></script>
<script src="<?= BASE_URL ?>/assets/js/dashboard-chart.js?v=3"></script>

<div class="tw:rounded-2xl tw:bg-white tw:shadow-sm tw:ring-1 tw:ring-slate-200 tw:overflow-hidden">
  <div class="tw:flex tw:items-center tw:justify-between tw:border-b tw:border-slate-200 tw:px-5 tw:py-4">
    <span class="tw:font-semibold tw:text-slate-900"><i class="bi bi-clock-history tw:text-blue-600"></i> <?= e(t('Dokumen terbaru')) ?></span>
    <a href="<?= BASE_URL ?>/documents.php" class="tw:text-sm"><?= e(t('Lihat semua')) ?> &rarr;</a>
  </div>
  <?php if (!$recent): ?>
    <div class="tw:px-5 tw:py-6 tw:text-center tw:text-slate-500"><?= e(t('Belum ada dokumen.')) ?></div>
  <?php endif; ?>
  <?php foreach ($recent as $d): ?>
    <a href="<?= BASE_URL ?>/document.php?id=<?= (int) $d['id'] ?>"
       class="tw:flex tw:items-center tw:justify-between tw:gap-3 tw:border-b tw:border-slate-100 tw:last:border-b-0 tw:px-5 tw:py-3 tw:no-underline tw:text-inherit tw:hover:bg-slate-50">
      <div class="tw:flex tw:items-center tw:gap-3 tw:min-w-0">
        <div class="tw:flex tw:h-10 tw:w-10 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-lg tw:bg-slate-100 tw:text-slate-500">
          <i class="bi bi-file-earmark-text"></i>
        </div>
        <div class="tw:min-w-0">
          <div class="tw:truncate tw:font-medium tw:text-slate-900"><?= e($d['title']) ?></div>
          <div class="tw:text-sm tw:text-slate-500"><?= e($d['owner_name'] ?? '-') ?> · <?= e(date('d M Y H:i', strtotime($d['updated_at']))) ?></div>
        </div>
      </div>
      <?= status_badge($d['status']) ?>
    </a>
  <?php endforeach; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
