<?php
// public/tasks.php - tugas persetujuan saya + pengajuan saya yang sedang berjalan
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();

$pending = has_permission('document.approve') ? my_pending_approvals() : [];

$stmt = db()->prepare(
    "SELECT wi.id, wi.started_at, wi.status, d.id AS document_id, d.title, s.name AS step_name
     FROM workflow_instances wi
     JOIN documents d ON d.id = wi.document_id
     LEFT JOIN workflow_steps s ON s.template_id = wi.template_id AND s.step_order = wi.current_step
     WHERE d.owner_id = ? AND wi.status = 'in_progress'
     ORDER BY wi.started_at DESC"
);
$stmt->execute([$user['id']]);
$mine = $stmt->fetchAll();

$pageTitle = t('Tugas saya');
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h4 mb-3"><?= e(t('Tugas saya')) ?></h1>

<?php if (has_permission('document.approve')): ?>
<div class="card shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold"><?= e(t('Menunggu keputusan saya')) ?> <span class="badge text-bg-warning"><?= count($pending) ?></span></div>
  <?php if (!$pending): ?>
    <div class="card-body text-muted"><?= e(t('Tidak ada dokumen yang menunggu persetujuan Anda.')) ?></div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table align-middle mb-0">
      <thead class="table-light"><tr><th><?= e(t('Dokumen')) ?></th><th><?= e(t('Langkah')) ?></th><th><?= e(t('Diajukan oleh')) ?></th><th><?= e(t('Batas waktu')) ?></th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pending as $p): $late = strtotime($p['due_at']) < time(); ?>
        <tr>
          <td>
            <a class="fw-semibold text-decoration-none" href="<?= BASE_URL ?>/document.php?id=<?= $p['document_id'] ?>"><?= e($p['title']) ?></a>
            <div class="small text-muted"><?= e($p['doc_number'] ?? '') ?> · <?= e(t($p['category'])) ?> · v<?= (int) $p['version_no'] ?></div>
          </td>
          <td><?= e($p['step_name']) ?></td>
          <td><?= e($p['owner_name'] ?? '-') ?><div class="small text-muted"><?= e(date('d M Y H:i', strtotime($p['started_at']))) ?></div></td>
          <td class="<?= $late ? 'text-danger fw-semibold' : '' ?>"><?= e(date('d M Y', strtotime($p['due_at']))) ?><?= $late ? ' (' . e(t('terlambat')) . ')' : '' ?></td>
          <td class="text-end"><a class="btn btn-sm btn-primary" href="<?= BASE_URL ?>/document.php?id=<?= $p['document_id'] ?>"><?= e(t('Review')) ?></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="card shadow-sm">
  <div class="card-header bg-white fw-semibold"><?= e(t('Pengajuan saya yang sedang berjalan')) ?></div>
  <?php if (!$mine): ?>
    <div class="card-body text-muted"><?= e(t('Tidak ada pengajuan yang sedang direview.')) ?></div>
  <?php else: ?>
  <ul class="list-group list-group-flush">
    <?php foreach ($mine as $m): ?>
      <li class="list-group-item d-flex justify-content-between align-items-center">
        <div>
          <a class="text-decoration-none" href="<?= BASE_URL ?>/document.php?id=<?= $m['document_id'] ?>"><?= e($m['title']) ?></a>
          <div class="small text-muted"><?= e(t('Diajukan')) ?> <?= e(date('d M Y H:i', strtotime($m['started_at']))) ?></div>
        </div>
        <span class="badge text-bg-warning"><?= e(t('Menunggu')) ?>: <?= e($m['step_name'] ?? '-') ?></span>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>