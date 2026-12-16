<?php
// public/admin/users.php - daftar user + aksi cepat (buka kunci, aktif/nonaktif, reset password)
require_once __DIR__ . '/../../includes/functions.php';
require_permission('user.manage');
$me = current_user();

/* ----- Aksi (POST) ----- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    $action = $_POST['action'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $target = $stmt->fetch();

    if (!$target) {
        flash('danger', t('User tidak ditemukan.'));
    } elseif ($action === 'unlock') {
        db()->prepare('UPDATE users SET failed_logins = 0 WHERE id = ?')->execute([$id]);
        audit_log('user_unlock', null, ['target_user' => $id]);
        flash('success', t('Akun {email} dibuka kembali.', ['email' => $target['email']]));
    } elseif ($action === 'toggle_active') {
        if ($id === $me['id']) {
            flash('warning', t('Anda tidak bisa menonaktifkan akun Anda sendiri.'));
        } else {
            $newState = $target['is_active'] ? 0 : 1;
            db()->prepare('UPDATE users SET is_active = ?, failed_logins = 0 WHERE id = ?')->execute([$newState, $id]);
            audit_log($newState ? 'user_activate' : 'user_deactivate', null, ['target_user' => $id]);
            flash('success', t($newState ? 'Akun {email} diaktifkan.' : 'Akun {email} dinonaktifkan.', ['email' => $target['email']]));
        }
    } elseif ($action === 'reset_password') {
        // Password sementara acak, ditampilkan sekali ke admin
        $temp = 'Edms' . random_int(1000, 9999) . bin2hex(random_bytes(2));
               db()->prepare('UPDATE users SET password = ?, failed_logins = 0, must_change_password = 1 WHERE id = ?')
            ->execute([password_hash($temp, PASSWORD_DEFAULT), $id]);
        audit_log('user_reset_password', null, ['target_user' => $id]);
        flash('info', t('Password sementara untuk {email}: {password} (sampaikan ke user, lalu minta ia menggantinya di halaman Profil).', ['email' => $target['email'], 'password' => $temp]));
    }
    redirect('/admin/users.php?' . http_build_query(array_intersect_key($_GET, array_flip(['q', 'role', 'status']))));
}

/* ----- Daftar ----- */
$q = trim($_GET['q'] ?? '');
$roleFilter = (int) ($_GET['role'] ?? 0);
$status = $_GET['status'] ?? '';

$where = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($roleFilter) {
    $where[] = 'EXISTS (SELECT 1 FROM role_user x WHERE x.user_id = u.id AND x.role_id = ?)';
    $params[] = $roleFilter;
}
if ($status === 'active') {
    $where[] = 'u.is_active = 1 AND u.failed_logins < ' . MAX_FAILED_LOGINS;
} elseif ($status === 'locked') {
    $where[] = 'u.failed_logins >= ' . MAX_FAILED_LOGINS;
} elseif ($status === 'inactive') {
    $where[] = 'u.is_active = 0';
}

$stmt = db()->prepare(
    'SELECT u.*, d.name AS department,
            (SELECT GROUP_CONCAT(r.name ORDER BY r.id SEPARATOR ", ")
             FROM roles r JOIN role_user ru ON ru.role_id = r.id WHERE ru.user_id = u.id) AS roles
     FROM users u LEFT JOIN departments d ON d.id = u.department_id
     WHERE ' . implode(' AND ', $where) . ' ORDER BY u.name'
);
$stmt->execute($params);
$users = $stmt->fetchAll();
$roles = db()->query('SELECT id, name FROM roles ORDER BY id')->fetchAll();

$pageTitle = t('Kelola user');
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0"><?= e(t('Kelola user')) ?> <span class="text-muted fs-6">(<?= count($users) ?>)</span></h1>
  <a href="<?= BASE_URL ?>/admin/user_form.php" class="btn btn-primary"><i class="bi bi-person-plus"></i> <?= e(t('Tambah user')) ?></a>
</div>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-5"><input class="form-control" name="q" placeholder="<?= e(t('Cari nama atau email')) ?>" value="<?= e($q) ?>"></div>
  <div class="col-md-3">
    <select class="form-select" name="role">
      <option value=""><?= e(t('Semua role')) ?></option>
      <?php foreach ($roles as $r): ?>
        <option value="<?= $r['id'] ?>" <?= $r['id'] == $roleFilter ? 'selected' : '' ?>><?= e($r['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <select class="form-select" name="status">
      <option value=""><?= e(t('Semua status')) ?></option>
      <option value="active" <?= $status === 'active' ? 'selected' : '' ?>><?= e(t('Aktif')) ?></option>
      <option value="locked" <?= $status === 'locked' ? 'selected' : '' ?>><?= e(t('Terkunci')) ?></option>
      <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>><?= e(t('Nonaktif')) ?></option>
    </select>
  </div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary"><i class="bi bi-search"></i> <?= e(t('Filter')) ?></button></div>
</form>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr><th><?= e(t('Nama')) ?></th><th><?= e(t('Departemen')) ?></th><th><?= e(t('Role')) ?></th><th><?= e(t('Status')) ?></th><th><?= e(t('Login terakhir')) ?></th><th class="text-end"><?= e(t('Aksi')) ?></th></tr>
      </thead>
      <tbody>
      <?php foreach ($users as $u): $locked = $u['failed_logins'] >= MAX_FAILED_LOGINS; ?>
        <tr>
          <td><div class="fw-semibold"><?= e($u['name']) ?></div><div class="small text-muted"><?= e($u['email']) ?></div></td>
          <td><?= e($u['department'] ?? '-') ?></td>
          <td><?= e($u['roles'] ?? '-') ?></td>
          <td>
            <?php if (!$u['is_active']): ?><span class="badge text-bg-secondary"><?= e(t('Nonaktif')) ?></span>
            <?php elseif ($locked): ?><span class="badge text-bg-danger"><?= e(t('Terkunci')) ?></span>
            <?php else: ?><span class="badge text-bg-success"><?= e(t('Aktif')) ?></span><?php endif; ?>
            <?php if ($u['must_change_password']): ?><span class="badge text-bg-warning" title="<?= e(t('User harus mengganti password saat login')) ?>"><?= e(t('Wajib ganti password')) ?></span><?php endif; ?>
          </td>
          <td class="small"><?= $u['last_login_at'] ? e(date('d M Y H:i', strtotime($u['last_login_at']))) : '-' ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-secondary" title="<?= e(t('Edit')) ?>" href="<?= BASE_URL ?>/admin/user_form.php?id=<?= $u['id'] ?>"><i class="bi bi-pencil"></i></a>
            <?php if ($locked): ?>
              <form method="post" class="d-inline"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="unlock">
                <button class="btn btn-sm btn-outline-success" title="<?= e(t('Buka kunci')) ?>"><i class="bi bi-unlock"></i></button>
              </form>
            <?php endif; ?>
            <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('Reset password {email}?', ['email' => $u['email']]), JSON_UNESCAPED_UNICODE)) ?>);"><?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="reset_password">
              <button class="btn btn-sm btn-outline-warning" title="<?= e(t('Reset password')) ?>"><i class="bi bi-key"></i></button>
            </form>
            <?php if ((int) $u['id'] !== $me['id']): ?>
              <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t($u['is_active'] ? 'Nonaktifkan {email}?' : 'Aktifkan {email}?', ['email' => $u['email']]), JSON_UNESCAPED_UNICODE)) ?>);"><?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= $u['id'] ?>"><input type="hidden" name="action" value="toggle_active">
                <button class="btn btn-sm <?= $u['is_active'] ? 'btn-outline-danger' : 'btn-outline-success' ?>"
                        title="<?= e(t($u['is_active'] ? 'Nonaktifkan' : 'Aktifkan')) ?>"><i class="bi <?= $u['is_active'] ? 'bi-person-x' : 'bi-person-check' ?>"></i></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<p class="small text-muted mt-2"><?= e(t('Perubahan role berlaku setelah user tersebut logout dan login kembali.')) ?></p>
<?php require __DIR__ . '/../../includes/footer.php'; ?>