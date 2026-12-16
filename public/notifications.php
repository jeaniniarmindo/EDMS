<?php
// public/notifications.php - daftar notifikasi; otomatis ditandai sudah dibaca
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();

$stmt = db()->prepare(
    'SELECT n.*, d.title FROM notifications n LEFT JOIN documents d ON d.id = n.document_id
     WHERE n.user_id = ? ORDER BY n.id DESC LIMIT 50'
);
$stmt->execute([$user['id']]);
$items = $stmt->fetchAll();

db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0')->execute([$user['id']]);

$icons = [
    'approval_request'  => 'bi-hourglass-split text-warning',
    'step_approved'     => 'bi-check2 text-success',
    'approved'          => 'bi-check-circle text-success',
    'rejected'          => 'bi-x-circle text-danger',
    'changes_requested' => 'bi-pencil-square text-primary',
];

$pageTitle = t('Notifikasi');
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h4 mb-3"><?= e(t('Notifikasi')) ?></h1>
<div class="card shadow-sm">
  <ul class="list-group list-group-flush">
    <?php if (!$items): ?>
      <li class="list-group-item text-muted"><?= e(t('Belum ada notifikasi.')) ?></li>
    <?php endif; ?>
    <?php foreach ($items as $n): ?>
      <li class="list-group-item d-flex gap-3 <?= $n['is_read'] ? '' : 'bg-primary-subtle' ?>">
        <i class="bi <?= $icons[$n['type']] ?? 'bi-bell' ?> fs-5"></i>
        <div class="flex-grow-1">
          <?php if ($n['document_id']): ?>
            <a class="text-decoration-none text-body" href="<?= BASE_URL ?>/document.php?id=<?= $n['document_id'] ?>"><?= e($n['message']) ?></a>
          <?php else: ?>
            <?= e($n['message']) ?>
          <?php endif; ?>
          <div class="small text-muted"><?= e(date('d M Y H:i', strtotime($n['created_at']))) ?></div>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>