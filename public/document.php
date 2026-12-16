<?php
// public/document.php?id=DOC_ID - detail, preview, versi, persetujuan, aktivitas
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.view');

$id = (int) ($_GET['id'] ?? 0);
$doc = find_document_for_user($id);
if (!$doc) {
    audit_log('access_denied', $id ?: null, ['page' => 'document']);
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}

$stmt = db()->prepare(
    'SELECT d.*, f.name AS folder_name, dp.name AS department_name,
            o.name AS owner_name, l.name AS locked_by_name
     FROM documents d
     LEFT JOIN folders f ON f.id = d.folder_id
     LEFT JOIN departments dp ON dp.id = d.department_id
     LEFT JOIN users o ON o.id = d.owner_id
     LEFT JOIN users l ON l.id = d.locked_by
     WHERE d.id = ?'
);
$stmt->execute([$id]);
$doc = $stmt->fetch();

$stmt = db()->prepare(
    'SELECT v.*, u.name AS uploader FROM document_versions v
     LEFT JOIN users u ON u.id = v.uploaded_by
     WHERE v.document_id = ? ORDER BY v.version_no DESC'
);
$stmt->execute([$id]);
$versions = $stmt->fetchAll();
$currentVersion = null;
foreach ($versions as $v) {
    if ((int) $v['id'] === (int) $doc['current_version_id']) {
        $currentVersion = $v;
    }
}

$stmt = db()->prepare(
    'SELECT t.name FROM tags t JOIN document_tag dt ON dt.tag_id = t.id WHERE dt.document_id = ? ORDER BY t.name'
);
$stmt->execute([$id]);
$tags = $stmt->fetchAll(PDO::FETCH_COLUMN);

$canEdit = can_edit_document($doc);
$blockReason = document_edit_block_reason($doc);
$lockedByMe = $doc['locked_by'] !== null && (int) $doc['locked_by'] === current_user()['id'];
$canUnlockOther = $doc['locked_by'] !== null && !$lockedByMe && has_permission('document.view_all');
$canDelete = document_delete_block_reason($doc) === null;

// Aktivitas: untuk yang boleh mengedit atau punya izin audit
$activity = [];
if ($canEdit || has_permission('audit.view')) {
    $stmt = db()->prepare(
        'SELECT a.action, a.details_json, a.created_at, u.name AS user_name
         FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
         WHERE a.document_id = ? ORDER BY a.id DESC LIMIT 30'
    );
    $stmt->execute([$id]);
    $activity = $stmt->fetchAll();
}

// Workflow: riwayat pengajuan + tugas yang menunggu keputusan user ini
$stmt = db()->prepare(
    'SELECT wi.*, t.name AS template_name, u.name AS started_by_name, v.version_no
     FROM workflow_instances wi
     JOIN workflow_templates t ON t.id = wi.template_id
     LEFT JOIN users u ON u.id = wi.started_by
     LEFT JOIN document_versions v ON v.id = wi.version_id
     WHERE wi.document_id = ? ORDER BY wi.id DESC'
);
$stmt->execute([$id]);
$instances = $stmt->fetchAll();

$stmt = db()->prepare(
    'SELECT a.*, s.name AS step_name, s.step_order, u.name AS decided_by
     FROM approvals a
     JOIN workflow_steps s ON s.id = a.step_id
     LEFT JOIN users u ON u.id = a.user_id
     JOIN workflow_instances wi ON wi.id = a.instance_id
     WHERE wi.document_id = ? ORDER BY a.id'
);
$stmt->execute([$id]);
$approvalsByInstance = [];
foreach ($stmt->fetchAll() as $a) {
    $approvalsByInstance[$a['instance_id']][] = $a;
}

$myTask = null;
if (has_permission('document.approve')) {
    foreach (my_pending_approvals() as $p) {
        if ((int) $p['document_id'] === $id) {
            $myTask = $p;
        }
    }
}
$canSubmit = $doc['status'] === 'draft' && !$blockReason;

audit_log('open', $id);

$previewUrl = BASE_URL . '/download.php?id=' . $id . '&inline=1';
$previewType = $currentVersion ? ($currentVersion['mime_type'] === 'application/pdf' ? 'pdf'
    : (str_starts_with($currentVersion['mime_type'], 'image/') ? 'image' : null)) : null;

$pageTitle = $doc['title'];
require __DIR__ . '/../includes/header.php';
?>
<nav class="small mb-2"><a href="<?= BASE_URL ?>/documents.php">&larr; <?= e(t('Dokumen')) ?></a></nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1"><?= e($doc['title']) ?></h1>
    <div class="d-flex gap-2 align-items-center">
      <?= status_badge($doc['status']) ?> <?= confidentiality_badge($doc['confidentiality']) ?>
      <span class="text-muted small">v<?= (int) ($currentVersion['version_no'] ?? 0) ?></span>
      <?php if ($doc['locked_by']): ?>
        <span class="badge text-bg-dark"><i class="bi bi-lock"></i> <?= e(t('Check-out')) ?>: <?= e($doc['locked_by_name']) ?></span>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/download.php?id=<?= $id ?>"><i class="bi bi-download"></i> <?= e(t('Download')) ?></a>
    <?php if ($canEdit): ?>
      <?php if ($canSubmit): ?>
        <form method="post" action="<?= BASE_URL ?>/submit.php"
              onsubmit="return confirm(<?= e(json_encode(t('Ajukan dokumen ini untuk direview? Selama review dokumen tidak bisa diubah.'), JSON_UNESCAPED_UNICODE)) ?>);">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
          <button class="btn btn-success"><i class="bi bi-send"></i> <?= e(t('Ajukan review')) ?></button>
        </form>
      <?php endif; ?>
      <?php if (!$blockReason): ?>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newVersion"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('Versi baru')) ?></button>
        <a class="btn btn-outline-primary" href="<?= BASE_URL ?>/document_edit.php?id=<?= $id ?>"><i class="bi bi-pencil-square"></i> <?= e(t('Edit')) ?></a>
      <?php endif; ?>
      <?php if ($doc['locked_by'] === null && !$blockReason): ?>
        <form method="post" action="<?= BASE_URL ?>/checkout.php">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="lock">
          <button class="btn btn-outline-dark"><i class="bi bi-lock"></i> <?= e(t('Check-out')) ?></button>
        </form>
      <?php elseif ($lockedByMe || $canUnlockOther): ?>
        <form method="post" action="<?= BASE_URL ?>/checkout.php">
          <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="action" value="unlock">
          <button class="btn btn-outline-dark"><i class="bi bi-unlock"></i> <?= e(t($lockedByMe ? 'Check-in' : 'Buka lock')) ?></button>
        </form>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($canDelete): ?>
      <form method="post" action="<?= BASE_URL ?>/document_delete.php"
            onsubmit="return confirm(<?= e(json_encode(t('Hapus dokumen ini beserta SEMUA versinya? File akan dihapus permanen dan tidak bisa dikembalikan.'), JSON_UNESCAPED_UNICODE)) ?>);">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn btn-outline-danger"><i class="bi bi-trash"></i> <?= e(t('Hapus')) ?></button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php if ($canEdit && $blockReason): ?>
  <div class="alert alert-secondary py-2 small"><i class="bi bi-info-circle"></i> <?= e($blockReason) ?></div>
<?php endif; ?>

<?php if ($myTask): ?>
<div class="card border-warning shadow-sm mb-3">
  <div class="card-header bg-warning-subtle fw-semibold">
    <i class="bi bi-hourglass-split"></i> <?= e(t('Menunggu keputusan Anda')) ?>: <?= e($myTask['step_name']) ?>
    <span class="small fw-normal text-muted">· <?= e(t('batas')) ?> <?= e(date('d M Y', strtotime($myTask['due_at']))) ?></span>
  </div>
  <div class="card-body">
    <form method="post" action="<?= BASE_URL ?>/approve.php">
      <?= csrf_field() ?>
      <input type="hidden" name="approval_id" value="<?= $myTask['approval_id'] ?>">
      <input type="hidden" name="back" value="document">
      <label class="form-label" for="comment"><?= e(t('Komentar')) ?> <span class="text-muted small">(<?= e(t('wajib untuk tolak / minta revisi')) ?>)</span></label>
      <textarea class="form-control mb-3" id="comment" name="comment" rows="2" placeholder="<?= e(t('contoh: Angka di tabel 2 belum sesuai')) ?>"></textarea>
      <div class="d-flex flex-wrap gap-2">
        <button class="btn btn-success" name="decision" value="approved"><i class="bi bi-check-lg"></i> <?= e(t('Setujui')) ?></button>
        <button class="btn btn-outline-primary" name="decision" value="changes_requested"><i class="bi bi-pencil-square"></i> <?= e(t('Minta revisi')) ?></button>
        <button class="btn btn-outline-danger" name="decision" value="rejected"
                onclick="return confirm(<?= e(json_encode(t('Tolak dokumen ini?'), JSON_UNESCAPED_UNICODE)) ?>);"><i class="bi bi-x-lg"></i> <?= e(t('Tolak')) ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="card-body p-0">
        <?php if ($previewType === 'pdf'): ?>
          <iframe src="<?= e($previewUrl) ?>" style="width:100%; height:75vh; border:0;" title="<?= e(t('Pratinjau')) ?>"></iframe>
        <?php elseif ($previewType === 'image'): ?>
          <img src="<?= e($previewUrl) ?>" class="img-fluid d-block mx-auto" alt="<?= e($doc['title']) ?>">
        <?php else: ?>
          <div class="text-center text-muted py-5">
            <i class="bi bi-file-earmark fs-1"></i>
            <p class="mb-2"><?= e(t('Preview tidak tersedia untuk tipe file ini.')) ?></p>
            <a class="btn btn-sm btn-outline-primary" href="<?= BASE_URL ?>/download.php?id=<?= $id ?>"><?= e(t('Download untuk membuka')) ?></a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold"><?= e(t('Informasi')) ?></div>
      <dl class="row small mb-0 p-3">
        <dt class="col-5"><?= e(t('Nomor')) ?></dt><dd class="col-7"><?= e($doc['doc_number'] ?? '-') ?></dd>
        <dt class="col-5"><?= e(t('Kategori')) ?></dt><dd class="col-7"><?= e(t($doc['category'])) ?></dd>
        <dt class="col-5"><?= e(t('Folder')) ?></dt><dd class="col-7"><?= e($doc['folder_name'] ?? '-') ?></dd>
        <dt class="col-5"><?= e(t('Departemen')) ?></dt><dd class="col-7"><?= e($doc['department_name'] ?? '-') ?></dd>
        <dt class="col-5"><?= e(t('Pemilik')) ?></dt><dd class="col-7"><?= e($doc['owner_name'] ?? '-') ?></dd>
        <dt class="col-5"><?= e(t('File')) ?></dt><dd class="col-7 text-break"><?= e($currentVersion['file_name'] ?? '-') ?> (<?= format_bytes((int) ($currentVersion['size_bytes'] ?? 0)) ?>)</dd>
        <?php
          $indexLabels = ['done' => ['success', t('Terindeks')], 'failed' => ['danger', t('Gagal')],
                          'unsupported' => ['secondary', t('Tidak didukung')], 'pending' => ['warning', t('Menunggu')]];
          [$indexColor, $indexText] = $indexLabels[$currentVersion['extract_status'] ?? 'pending'] ?? $indexLabels['pending'];
        ?>
        <dt class="col-5"><?= e(t('Indeks teks')) ?></dt><dd class="col-7"><span class="badge text-bg-<?= $indexColor ?>"><?= e($indexText) ?></span></dd>
        <dt class="col-5"><?= e(t('Dibuat')) ?></dt><dd class="col-7"><?= e(date('d M Y H:i', strtotime($doc['created_at']))) ?></dd>
        <dt class="col-5"><?= e(t('Diperbarui')) ?></dt><dd class="col-7"><?= e(date('d M Y H:i', strtotime($doc['updated_at']))) ?></dd>
        <dt class="col-5"><?= e(t('Tag')) ?></dt>
        <dd class="col-7"><?php foreach ($tags as $t): ?><span class="badge text-bg-light border me-1"><?= e($t) ?></span><?php endforeach; ?><?= $tags ? '' : '-' ?></dd>
        <?php if ($doc['description']): ?>
          <dt class="col-12"><?= e(t('Deskripsi')) ?></dt><dd class="col-12"><?= nl2br(e($doc['description'])) ?></dd>
        <?php endif; ?>
      </dl>
    </div>
  </div>
</div>

<ul class="nav nav-tabs mt-4" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-versions"><?= e(t('Riwayat versi')) ?> (<?= count($versions) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-workflow"><?= e(t('Persetujuan')) ?> (<?= count($instances) ?>)</button></li>
  <?php if ($activity): ?>
    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-activity"><?= e(t('Aktivitas')) ?></button></li>
  <?php endif; ?>
</ul>
<div class="tab-content card border-top-0 rounded-top-0 shadow-sm">
  <div class="tab-pane fade show active" id="tab-versions">
    <div class="table-responsive">
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th><?= e(t('Versi')) ?></th><th><?= e(t('File')) ?></th><th><?= e(t('Catatan')) ?></th><th><?= e(t('Oleh')) ?></th><th><?= e(t('Tanggal')) ?></th><th></th></tr></thead>
        <tbody>
        <?php foreach ($versions as $v): $isCurrent = (int) $v['id'] === (int) $doc['current_version_id']; ?>
          <tr class="<?= $isCurrent ? 'table-primary' : '' ?>">
            <td>v<?= (int) $v['version_no'] ?> <?= $isCurrent ? '<span class="badge text-bg-primary">' . e(t('aktif')) . '</span>' : '' ?></td>
            <td class="small text-break"><?= e($v['file_name']) ?><br><span class="text-muted"><?= format_bytes((int) $v['size_bytes']) ?></span></td>
            <td class="small"><?= e(in_array($v['change_note'], ['Initial upload'], true) ? t($v['change_note']) : ($v['change_note'] ?? '')) ?></td>
            <td class="small"><?= e($v['uploader'] ?? '-') ?></td>
            <td class="small"><?= e(date('d M Y H:i', strtotime($v['created_at']))) ?></td>
            <td class="text-end text-nowrap">
              <a class="btn btn-sm btn-outline-secondary" title="<?= e(t('Download')) ?>"
                 href="<?= BASE_URL ?>/download.php?id=<?= $id ?>&v=<?= $v['id'] ?>"><i class="bi bi-download"></i></a>
              <?php if (!$isCurrent && !$blockReason): ?>
                <form method="post" action="<?= BASE_URL ?>/restore.php" class="d-inline"
                      onsubmit="return confirm(<?= e(json_encode(t('Jadikan v{n} sebagai versi aktif? Ini akan membuat versi baru.', ['n' => (int) $v['version_no']]), JSON_UNESCAPED_UNICODE)) ?>);">
                  <?= csrf_field() ?>
                  <input type="hidden" name="id" value="<?= $id ?>">
                  <input type="hidden" name="version_id" value="<?= $v['id'] ?>">
                  <button class="btn btn-sm btn-outline-warning" title="<?= e(t('Pulihkan')) ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                </form>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="tab-pane fade" id="tab-workflow">
    <?php if (!$instances): ?>
      <div class="p-3 text-muted"><?= e(t('Dokumen ini belum pernah diajukan untuk review.')) ?></div>
    <?php endif; ?>
    <?php
    $instLabels = ['in_progress' => [t('Sedang berjalan'), 'warning'], 'approved' => [t('Disetujui'), 'success'],
                   'rejected' => [t('Ditolak'), 'danger'], 'changes_requested' => [t('Diminta revisi'), 'primary'],
                   'cancelled' => [t('Dibatalkan'), 'secondary']];
    $decLabels = ['pending' => [t('Menunggu'), 'warning'], 'approved' => [t('Disetujui'), 'success'],
                  'rejected' => [t('Ditolak'), 'danger'], 'changes_requested' => [t('Minta revisi'), 'primary']];
    foreach ($instances as $inst): [$il, $ic] = $instLabels[$inst['status']] ?? [$inst['status'], 'secondary']; ?>
      <div class="p-3 border-bottom">
        <div class="d-flex justify-content-between flex-wrap gap-2 mb-2">
          <div><strong><?= e($inst['template_name']) ?></strong> · v<?= (int) $inst['version_no'] ?>
            <span class="small text-muted"><?= e(t('diajukan')) ?> <?= e($inst['started_by_name'] ?? '-') ?>, <?= e(date('d M Y H:i', strtotime($inst['started_at']))) ?></span></div>
          <span class="badge text-bg-<?= $ic ?>"><?= e($il) ?></span>
        </div>
        <ol class="small mb-0">
          <?php foreach ($approvalsByInstance[$inst['id']] ?? [] as $a): [$dl, $dc] = $decLabels[$a['decision']]; ?>
            <li class="mb-1">
              <?= e($a['step_name']) ?>: <span class="badge text-bg-<?= $dc ?>"><?= e($dl) ?></span>
              <?php if ($a['decided_by']): ?>
                <?= e(t('oleh')) ?> <?= e($a['decided_by']) ?>, <?= e(date('d M Y H:i', strtotime($a['decided_at']))) ?>
              <?php endif; ?>
              <?php if ($a['comment']): ?><div class="text-muted fst-italic">"<?= e($a['comment']) ?>"</div><?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if ($activity): ?>
  <div class="tab-pane fade" id="tab-activity">
    <ul class="list-group list-group-flush">
      <?php foreach ($activity as $a): ?>
        <li class="list-group-item small d-flex justify-content-between">
          <span><strong><?= e($a['user_name'] ?? t('Sistem')) ?></strong> &middot; <?= e($a['action']) ?>
            <?php $det = json_decode($a['details_json'] ?? '', true); if (!empty($det['version'])): ?>
              <span class="text-muted">(v<?= (int) $det['version'] ?>)</span>
            <?php endif; ?>
          </span>
          <span class="text-muted"><?= e(date('d M Y H:i', strtotime($a['created_at']))) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
</div>

<?php if ($canEdit && !$blockReason): ?>
<div class="modal fade" id="newVersion" tabindex="-1">
  <div class="modal-dialog">
    <form class="modal-content" method="post" action="<?= BASE_URL ?>/new_version.php" enctype="multipart/form-data">
      <div class="modal-header">
        <h5 class="modal-title"><?= e(t('Upload versi baru')) ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= $id ?>">
        <div class="mb-3">
          <label class="form-label" for="file"><?= e(t('File')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" type="file" id="file" name="file" required accept=".<?= implode(',.', array_keys(ALLOWED_FILES)) ?>">
        </div>
        <div class="mb-2">
          <label class="form-label" for="change_note"><?= e(t('Catatan perubahan')) ?> <span class="text-danger">*</span></label>
          <input class="form-control" id="change_note" name="change_note" maxlength="255" required placeholder="<?= e(t('contoh: Revisi angka tabel 3')) ?>">
        </div>
        <?php if ($doc['status'] === 'approved'): ?>
          <div class="alert alert-warning small py-2 mb-0"><?= e(t('Dokumen ini sudah disetujui. Versi baru akan mengembalikan status ke Draft.')) ?></div>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= e(t('Batal')) ?></button>
        <button class="btn btn-primary"><i class="bi bi-cloud-arrow-up"></i> <?= e(t('Upload')) ?></button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>