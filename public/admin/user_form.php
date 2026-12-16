<?php
// public/admin/user_form.php        -> tambah user
// public/admin/user_form.php?id=ID  -> edit user
require_once __DIR__ . '/../../includes/functions.php';
require_permission('user.manage');
$me = current_user();

$id = (int) ($_GET['id'] ?? 0);
$isEdit = $id > 0;
$errors = [];

$data = ['name' => '', 'email' => '', 'department_id' => '', 'role_id' => '3', 'is_active' => 1];
if ($isEdit) {
    $stmt = db()->prepare(
        'SELECT u.*, (SELECT role_id FROM role_user WHERE user_id = u.id ORDER BY role_id LIMIT 1) AS role_id
         FROM users u WHERE u.id = ?'
    );
    $stmt->execute([$id]);
    $existing = $stmt->fetch();
    if (!$existing) {
        flash('danger', t('User tidak ditemukan.'));
        redirect('/admin/users.php');
    }
    $data = array_intersect_key($existing, $data);
}

$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();
$roles = db()->query('SELECT id, name, description FROM roles ORDER BY id')->fetchAll();
$roleIds = array_map('intval', array_column($roles, 'id'));
$deptIds = array_map('intval', array_column($departments, 'id'));
$adminRoleId = (int) db()->query("SELECT id FROM roles WHERE name = 'Admin'")->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $data['name'] = trim($_POST['name'] ?? '');
    $data['email'] = mb_strtolower(trim($_POST['email'] ?? ''));
    $data['department_id'] = $_POST['department_id'] ?? '';
    $data['role_id'] = $_POST['role_id'] ?? '';
    $data['is_active'] = isset($_POST['is_active']) ? 1 : 0;
    $password = $_POST['password'] ?? '';

    if ($data['name'] === '' || mb_strlen($data['name']) > 100) {
        $errors[] = t('Nama wajib diisi (maksimal 100 karakter).');
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = t('Format email tidak valid.');
    } else {
        $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
        $stmt->execute([$data['email'], $id]);
        if ($stmt->fetchColumn()) {
            $errors[] = t('Email sudah dipakai user lain.');
        }
    }
    if (!in_array((int) $data['department_id'], $deptIds, true)) {
        $errors[] = t('Pilih departemen.');
    }
    if (!in_array((int) $data['role_id'], $roleIds, true)) {
        $errors[] = t('Pilih role.');
    }
    if (!$isEdit || $password !== '') {
        if ($problem = password_problem($password)) {
            $errors[] = $problem;
        }
    }
    // Admin tidak boleh mencabut role Admin atau menonaktifkan dirinya sendiri
    if ($isEdit && $id === $me['id']) {
        if ((int) $data['role_id'] !== $adminRoleId) {
            $errors[] = t('Anda tidak bisa mengubah role Admin milik Anda sendiri.');
        }
        if (!$data['is_active']) {
            $errors[] = t('Anda tidak bisa menonaktifkan akun Anda sendiri.');
        }
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            if ($isEdit) {
                $pdo->prepare('UPDATE users SET name = ?, email = ?, department_id = ?, is_active = ? WHERE id = ?')
                    ->execute([$data['name'], $data['email'], (int) $data['department_id'], $data['is_active'], $id]);
                if ($password !== '') {
                    // Password diisi admin: user wajib menggantinya saat login berikutnya
                    // (kecuali admin mengubah password dirinya sendiri)
                    $pdo->prepare('UPDATE users SET password = ?, failed_logins = 0, must_change_password = ? WHERE id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), $id === $me['id'] ? 0 : 1, $id]);
                }
                $userId = $id;
            } else {
                              // User baru wajib mengganti password saat login pertama
                $pdo->prepare('INSERT INTO users (name, email, password, department_id, is_active, must_change_password) VALUES (?, ?, ?, ?, ?, 1)')
                    ->execute([$data['name'], $data['email'], password_hash($password, PASSWORD_DEFAULT),
                               (int) $data['department_id'], $data['is_active']]);
                $userId = (int) $pdo->lastInsertId();
            }
            // Satu user = satu role (sederhana dan jelas untuk penelitian)
            $pdo->prepare('DELETE FROM role_user WHERE user_id = ?')->execute([$userId]);
            $pdo->prepare('INSERT INTO role_user (user_id, role_id) VALUES (?, ?)')->execute([$userId, (int) $data['role_id']]);
            $pdo->commit();

            audit_log($isEdit ? 'user_update' : 'user_create', null,
                ['target_user' => $userId, 'email' => $data['email'], 'role_id' => (int) $data['role_id']]);
            flash('success', t($isEdit ? 'User {email} diperbarui.' : 'User {email} ditambahkan.', ['email' => $data['email']]));
            redirect('/admin/users.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($ex->getMessage());
            $errors[] = APP_DEBUG ? t('Gagal menyimpan:') . ' ' . $ex->getMessage() : t('Gagal menyimpan user.');
        }
    }
}

$pageTitle = t($isEdit ? 'Edit user' : 'Tambah user');
require __DIR__ . '/../../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-6">
    <nav class="small mb-2"><a href="<?= BASE_URL ?>/admin/users.php">&larr; <?= e(t('Kelola user')) ?></a></nav>
    <h1 class="h4 mb-3"><?= e($pageTitle) ?></h1>

    <?php if ($errors): ?>
      <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <div class="card shadow-sm">
      <div class="card-body">
        <form method="post" autocomplete="off">
          <?= csrf_field() ?>
          <div class="mb-3">
            <label class="form-label" for="name"><?= e(t('Nama lengkap')) ?></label>
            <input class="form-control" id="name" name="name" maxlength="100" required value="<?= e($data['name']) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control" type="email" id="email" name="email" maxlength="150" required value="<?= e($data['email']) ?>">
          </div>
          <div class="row">
            <div class="col-md-6 mb-3">
              <label class="form-label" for="department_id"><?= e(t('Departemen')) ?></label>
              <select class="form-select" id="department_id" name="department_id" required>
                <option value=""><?= e(t('Pilih...')) ?></option>
                <?php foreach ($departments as $d): ?>
                  <option value="<?= $d['id'] ?>" <?= (string) $d['id'] === (string) $data['department_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6 mb-3">
              <label class="form-label" for="role_id"><?= e(t('Role')) ?></label>
              <select class="form-select" id="role_id" name="role_id" required>
                <?php foreach ($roles as $r): ?>
                  <option value="<?= $r['id'] ?>" <?= (string) $r['id'] === (string) $data['role_id'] ? 'selected' : '' ?>
                          title="<?= e($r['description']) ?>"><?= e($r['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label" for="password"><?= e(t($isEdit ? 'Password baru (kosongkan jika tidak diubah)' : 'Password')) ?></label>
            <input class="form-control" type="password" id="password" name="password" <?= $isEdit ? '' : 'required' ?> minlength="8">
            <div class="form-text"><?= e(t('Minimal 8 karakter, berisi huruf dan angka.')) ?></div>
          </div>
          <div class="form-check mb-4">
            <input class="form-check-input" type="checkbox" id="is_active" name="is_active" <?= $data['is_active'] ? 'checked' : '' ?>>
            <label class="form-check-label" for="is_active"><?= e(t('Akun aktif')) ?></label>
          </div>
          <button class="btn btn-primary"><?= e(t($isEdit ? 'Simpan perubahan' : 'Tambah user')) ?></button>
          <a href="<?= BASE_URL ?>/admin/users.php" class="btn btn-outline-secondary"><?= e(t('Batal')) ?></a>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>