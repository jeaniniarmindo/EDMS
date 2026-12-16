<?php
// public/profile.php - profil dan ganti password user yang login
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $currentPw = $_POST['current_password'] ?? '';
    $newPw = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';

    $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $hash = $stmt->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        $errors[] = t('Password lama salah.');
    } elseif ($problem = password_problem($newPw)) {
        $errors[] = $problem;
    } elseif ($newPw !== $confirmPw) {
        $errors[] = t('Konfirmasi password tidak sama.');
    } elseif (password_verify($newPw, $hash)) {
        $errors[] = t('Password baru tidak boleh sama dengan password lama.');
    } else {
        db()->prepare('UPDATE users SET password = ? WHERE id = ?')
            ->execute([password_hash($newPw, PASSWORD_DEFAULT), $user['id']]);
        session_regenerate_id(true);
        audit_log('password_change');
        flash('success', t('Password berhasil diubah.'));
        redirect('/profile.php');
    }
}

$stmt = db()->prepare(
    'SELECT u.email, u.last_login_at, u.created_at, d.name AS department
     FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?'
);
$stmt->execute([$user['id']]);
$info = $stmt->fetch();

$pageTitle = t('Profil');
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <h1 class="h4 mb-3"><?= e(t('Profil saya')) ?></h1>
    <div class="card shadow-sm mb-4">
      <dl class="row small mb-0 p-3">
        <dt class="col-4"><?= e(t('Nama')) ?></dt><dd class="col-8"><?= e($user['name']) ?></dd>
        <dt class="col-4">Email</dt><dd class="col-8"><?= e($info['email']) ?></dd>
        <dt class="col-4"><?= e(t('Departemen')) ?></dt><dd class="col-8"><?= e($info['department'] ?? '-') ?></dd>
        <dt class="col-4"><?= e(t('Role')) ?></dt><dd class="col-8"><?= e(implode(', ', $user['roles'])) ?></dd>
        <dt class="col-4"><?= e(t('Login terakhir')) ?></dt><dd class="col-8"><?= $info['last_login_at'] ? e(date('d M Y H:i', strtotime($info['last_login_at']))) : '-' ?></dd>
      </dl>
    </div>

    <div class="card shadow-sm mb-4">
      <div class="card-header bg-white fw-semibold"><i class="bi bi-globe2"></i> <?= e(t('Bahasa')) ?></div>
      <div class="card-body d-flex flex-wrap gap-2"><?= lang_switcher() ?></div>
    </div>

    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold"><?= e(t('Ganti password')) ?></div>
      <div class="card-body">
        <?php if ($errors): ?>
          <div class="alert alert-danger py-2"><?= e($errors[0]) ?></div>
        <?php endif; ?>
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="current_password"><?= e(t('Password lama')) ?></label>
            <input type="password" class="form-control" id="current_password" name="current_password" required>
          </div>
          <div class="mb-3">
            <label class="form-label" for="new_password"><?= e(t('Password baru')) ?></label>
            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
            <div class="form-text"><?= e(t('Minimal 8 karakter, berisi huruf dan angka.')) ?></div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="confirm_password"><?= e(t('Ulangi password baru')) ?></label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
          </div>
          <button class="btn btn-primary"><?= e(t('Simpan password')) ?></button>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>