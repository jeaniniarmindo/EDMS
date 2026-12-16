<?php
// public/login.php
require_once __DIR__ . '/../includes/auth.php';

if (current_user()) {
    redirect('/dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = t('Email dan password wajib diisi.');
    } else {
        $result = attempt_login($email, $password);
        if ($result === true) {
            redirect('/dashboard.php');
        }
        $error = $result;
    }
}
?>
<!doctype html>
<html lang="<?= e(html_lang()) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e(t('Silakan login')) ?> - EDMS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    /* Latar foto pegunungan Swiss (public/assets/img/swiss.jpg) */
    .bg-swiss {
      background: #6c8fb5 url("<?= BASE_URL ?>/assets/img/swiss.jpg") center / cover no-repeat fixed;
    }
    .bg-swiss .card { background-color: rgba(255, 255, 255, .92); backdrop-filter: blur(4px); }
  </style>
</head>
<body class="bg-swiss d-flex align-items-center min-vh-100">
  <div class="container" style="max-width: 400px;">
    <div class="card shadow-lg border-0">
      <div class="card-body p-4">
        <!-- Pilihan bahasa -->
        <div class="d-flex flex-wrap justify-content-center gap-1 mb-3" role="group" aria-label="Language">
          <?= lang_switcher() ?>
        </div>

        <h1 class="h4 mb-1 text-center">EDMS</h1>
        <p class="text-muted text-center small mb-4">Electronic Document Management System</p>

        <?php if (isset($_GET['timeout'])): ?>
          <div class="alert alert-warning py-2"><?= e(t('Sesi berakhir. Silakan login kembali.')) ?></div>
        <?php endif; ?>
        <?php if (isset($_GET['logout'])): ?>
          <div class="alert alert-success py-2"><?= e(t('Anda telah logout.')) ?></div>
        <?php endif; ?>
        <?php if ($error): ?>
          <div class="alert alert-danger py-2"><?= e($error) ?></div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label for="email" class="form-label">Email</label>
            <input type="email" class="form-control" id="email" name="email"
                   value="<?= e($email) ?>" required autofocus>
          </div>
          <div class="mb-3">
            <label for="password" class="form-label"><?= e(t('Password')) ?></label>
            <input type="password" class="form-control" id="password" name="password" required>
          </div>
          <button type="submit" class="btn btn-primary w-100"><?= e(t('Login')) ?></button>
        </form>
      </div>
    </div>
  </div>
</body>
</html>