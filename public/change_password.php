<?php
// public/change_password.php - wajib ganti password (login pertama / setelah reset admin)
require_once __DIR__ . '/../includes/functions.php';
require_login();
$user = current_user();

// Jika tidak wajib ganti, arahkan ke halaman profil biasa
if (empty($user['must_change_password'])) {
    redirect('/profile.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $currentPw = $_POST['current_password'] ?? '';
    $newPw = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';

    $stmt = db()->prepare('SELECT password FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $hash = $stmt->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        $error = t('Password sementara salah.');
    } elseif ($problem = password_problem($newPw)) {
        $error = $problem;
    } elseif ($newPw !== $confirmPw) {
        $error = t('Konfirmasi password tidak sama.');
    } elseif (password_verify($newPw, $hash)) {
        $error = t('Password baru tidak boleh sama dengan password sementara.');
    } else {
        db()->prepare('UPDATE users SET password = ?, must_change_password = 0 WHERE id = ?')
            ->execute([password_hash($newPw, PASSWORD_DEFAULT), $user['id']]);
        $_SESSION['user']['must_change_password'] = false;
        session_regenerate_id(true);
        audit_log('password_change', null, ['reason' => 'first_login']);
        flash('success', t('Password berhasil diganti. Selamat datang di EDMS!'));
        redirect('/dashboard.php');
    }
}
?>
<!doctype html>
<html lang="<?= e(html_lang()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('Ganti password')) ?> - EDMS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <style>
    /* Latar foto pegunungan Swiss (public/assets/img/swiss.jpg) */
    .bg-swiss {
      background: #6c8fb5 url("<?= BASE_URL ?>/assets/img/swiss.jpg") center / cover no-repeat fixed;
    }
    .bg-swiss .card { background-color: rgba(255, 255, 255, .92); backdrop-filter: blur(4px); }
  </style>
</head>
<body class="bg-swiss d-flex align-items-center min-vh-100">
  <div class="container" style="max-width: 440px;">
    <div class="card shadow-lg border-0">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap justify-content-center gap-1 mb-3" role="group" aria-label="Language">
          <?= lang_switcher() ?>
        </div>
        <h1 class="h4 mb-1 text-center"><i class="bi bi-shield-lock"></i> <?= e(t('Ganti password')) ?></h1>
        <p class="text-muted text-center small mb-4">
          <?= e(t('Halo {name}. Demi keamanan, ganti password sementara Anda sebelum memakai EDMS.', ['name' => $user['name']])) ?>
        </p>

        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="current_password"><?= e(t('Password sementara (dari admin)')) ?></label>
            <input type="password" class="form-control" id="current_password" name="current_password" required autofocus>
          </div>
          <div class="mb-3">
            <label class="form-label" for="new_password"><?= e(t('Password baru')) ?></label>
            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
            <div class="form-text"><?= e(t('Minimal 8 karakter, berisi huruf dan angka.')) ?></div>
          </div>
          <div class="mb-4">
            <label class="form-label" for="confirm_password"><?= e(t('Ulangi password baru')) ?></label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
          </div>
          <button class="btn btn-primary w-100"><?= e(t('Simpan dan lanjutkan')) ?></button>
        </form>
        <div class="text-center mt-3">
          <a href="<?= BASE_URL ?>/logout.php" class="small text-muted"><?= e(t('Logout')) ?></a>
        </div>
      </div>
    </div>
  </div>
</body>
</html>