<?php
// public/admin/reindex.php - ekstrak teks isi file untuk versi lama (indeks pencarian)
require_once __DIR__ . '/../../includes/functions.php';
require_permission('user.manage');

const REINDEX_BATCH = 20;
const EXTRACT_LABELS = ['pending' => 'Menunggu', 'done' => 'Terindeks', 'failed' => 'Gagal', 'unsupported' => 'Tidak didukung'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'process') {
        @set_time_limit(300);
        $rows = db()->query(
            "SELECT id, file_path, mime_type FROM document_versions
             WHERE extract_status = 'pending' ORDER BY id LIMIT " . REINDEX_BATCH
        )->fetchAll();

        $claim = db()->prepare("UPDATE document_versions SET extract_status = 'failed' WHERE id = ?");
        $save = db()->prepare('UPDATE document_versions SET content_text = ?, extract_status = ? WHERE id = ?');
        $count = ['done' => 0, 'failed' => 0, 'unsupported' => 0];
        foreach ($rows as $r) {
            // Tandai 'failed' dulu: jika PHP berhenti di tengah (file rusak/terlalu berat),
            // versi ini tidak diproses ulang terus-menerus.
            $claim->execute([$r['id']]);
            $result = extract_for_version($r['file_path'], $r['mime_type']);
            try {
                $save->execute([$result['content_text'], $result['extract_status'], $r['id']]);
            } catch (Throwable $ex) {
                error_log('reindex versi ' . $r['id'] . ': ' . $ex->getMessage());
                $result['extract_status'] = 'failed';
            }
            $count[$result['extract_status']]++;
        }

        audit_log('reindex', null, ['processed' => count($rows)] + $count);
        flash(count($rows) ? 'success' : 'info', count($rows)
            ? t('{n} versi diproses: {done} terindeks, {failed} gagal, {unsupported} tidak didukung.',
                ['n' => count($rows), 'done' => $count['done'], 'failed' => $count['failed'], 'unsupported' => $count['unsupported']])
            : t('Tidak ada versi yang menunggu diproses.'));
    } elseif ($action === 'retry_failed') {
        $n = db()->exec("UPDATE document_versions SET extract_status = 'pending' WHERE extract_status = 'failed'");
        audit_log('reindex_retry', null, ['reset' => $n]);
        flash('info', t('{n} versi yang gagal dikembalikan ke status menunggu.', ['n' => $n]));
    }
    redirect('/admin/reindex.php');
}

$stats = array_fill_keys(array_keys(EXTRACT_LABELS), 0);
foreach (db()->query('SELECT extract_status, COUNT(*) AS n FROM document_versions GROUP BY extract_status') as $r) {
    $stats[$r['extract_status']] = (int) $r['n'];
}
$failed = db()->query(
    "SELECT v.id, v.document_id, v.version_no, v.file_name, d.title
     FROM document_versions v JOIN documents d ON d.id = v.document_id
     WHERE v.extract_status = 'failed' ORDER BY v.id DESC LIMIT 20"
)->fetchAll();

$pageTitle = t('Reindex pencarian');
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h4 mb-1"><?= e(t('Reindex pencarian')) ?></h1>
<p class="text-muted small mb-3"><?= e(t('Mengambil teks dari isi file (PDF, DOCX, XLSX, PPTX) agar bisa dicari. File baru diproses otomatis saat upload; halaman ini untuk dokumen lama.')) ?></p>

<div class="row g-3 mb-3">
  <?php foreach (['pending' => 'warning', 'done' => 'success', 'failed' => 'danger', 'unsupported' => 'secondary'] as $key => $color): ?>
    <div class="col-6 col-md-3">
      <div class="card shadow-sm border-<?= $color ?>">
        <div class="card-body">
          <div class="small text-muted"><?= e(t(EXTRACT_LABELS[$key])) ?></div>
          <div class="fs-3 fw-semibold text-<?= $color ?>"><?= $stats[$key] ?></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="d-flex flex-wrap gap-2 mb-4">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="process">
    <button class="btn btn-primary" <?= $stats['pending'] ? '' : 'disabled' ?>>
      <i class="bi bi-arrow-repeat"></i> <?= e(t('Proses {n} berikutnya', ['n' => REINDEX_BATCH])) ?>
    </button>
  </form>
  <form method="post" onsubmit="return confirm(<?= e(json_encode(t('Kembalikan semua versi yang gagal ke status menunggu?'), JSON_UNESCAPED_UNICODE)) ?>);">
    <?= csrf_field() ?><input type="hidden" name="action" value="retry_failed">
    <button class="btn btn-outline-danger" <?= $stats['failed'] ? '' : 'disabled' ?>>
      <i class="bi bi-arrow-counterclockwise"></i> <?= e(t('Ulangi yang gagal')) ?>
    </button>
  </form>
</div>

<?php if ($failed): ?>
<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold"><?= e(t('Gagal diekstrak (20 terakhir)')) ?></div>
  <div class="card-body small text-muted pb-0">
    <?= e(t('Biasanya PDF hasil scan (berupa gambar), PDF dengan font khusus, atau file rusak. Pasang pdftotext (lihat komentar PDFTOTEXT_PATH di config/db.php) lalu klik "Ulangi yang gagal".')) ?>
  </div>
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light"><tr><th><?= e(t('Dokumen')) ?></th><th><?= e(t('Versi')) ?></th><th><?= e(t('File')) ?></th></tr></thead>
      <tbody>
      <?php foreach ($failed as $f): ?>
        <tr>
          <td><a href="<?= BASE_URL ?>/document.php?id=<?= (int) $f['document_id'] ?>"><?= e($f['title']) ?></a></td>
          <td>v<?= (int) $f['version_no'] ?></td>
          <td class="text-break"><?= e($f['file_name']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>
