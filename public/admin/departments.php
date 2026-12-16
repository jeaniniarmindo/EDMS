<?php
// public/admin/departments.php - tambah, ubah, hapus departemen
require_once __DIR__ . '/../../includes/functions.php';
require_permission('user.manage');

$errors = [];
$form = ['id' => 0, 'name' => '', 'code' => ''];

// Mode edit: ?edit=ID mengisi form
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT id, name, code FROM departments WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $form = $stmt->fetch() ?: $form;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $stmt = db()->prepare(
            'SELECT d.name,
                    (SELECT COUNT(*) FROM users WHERE department_id = d.id) AS users,
                    (SELECT COUNT(*) FROM documents WHERE department_id = d.id) AS docs,
                    (SELECT COUNT(*) FROM folders WHERE department_id = d.id) AS folders
             FROM departments d WHERE d.id = ?'
        );
        $stmt->execute([$id]);
        $dep = $stmt->fetch();
        if (!$dep) {
            flash('danger', t('Departemen tidak ditemukan.'));
        } elseif ($dep['users'] || $dep['docs'] || $dep['folders']) {
            flash('warning', t('Departemen {name} tidak bisa dihapus karena masih dipakai oleh {users} user, {docs} dokumen, dan {folders} folder. Pindahkan dulu datanya.',
                ['name' => $dep['name'], 'users' => $dep['users'], 'docs' => $dep['docs'], 'folders' => $dep['folders']]));
        } else {
            db()->prepare('DELETE FROM departments WHERE id = ?')->execute([$id]);
            audit_log('department_delete', null, ['department_id' => $id, 'name' => $dep['name']]);
            flash('success', t('Departemen {name} dihapus.', ['name' => $dep['name']]));
        }
        redirect('/admin/departments.php');
    }

    // Simpan (tambah atau ubah)
    $form = [
        'id'   => $id,
        'name' => trim($_POST['name'] ?? ''),
        'code' => strtoupper(trim($_POST['code'] ?? '')),
    ];
    if ($form['name'] === '' || mb_strlen($form['name']) > 100) {
        $errors[] = t('Nama departemen wajib diisi (maksimal 100 karakter).');
    }
    if (!preg_match('/^[A-Z0-9]{2,20}$/', $form['code'])) {
        $errors[] = t('Kode harus 2 sampai 20 huruf besar atau angka, tanpa spasi (contoh: FIN).');
    } else {
        $stmt = db()->prepare('SELECT 1 FROM departments WHERE code = ? AND id <> ?');
        $stmt->execute([$form['code'], $id]);
        if ($stmt->fetchColumn()) {
            $errors[] = t('Kode departemen sudah dipakai.');
        }
    }
    $stmt = db()->prepare('SELECT 1 FROM departments WHERE name = ? AND id <> ?');
    $stmt->execute([$form['name'], $id]);
    if ($stmt->fetchColumn()) {
        $errors[] = t('Nama departemen sudah ada.');
    }

    if (!$errors) {
        if ($id) {
            db()->prepare('UPDATE departments SET name = ?, code = ? WHERE id = ?')->execute([$form['name'], $form['code'], $id]);
            audit_log('department_update', null, ['department_id' => $id, 'name' => $form['name'], 'code' => $form['code']]);
            flash('success', t('Departemen {name} diperbarui.', ['name' => $form['name']]));
        } else {
            db()->prepare('INSERT INTO departments (name, code) VALUES (?, ?)')->execute([$form['name'], $form['code']]);
            audit_log('department_create', null, ['department_id' => (int) db()->lastInsertId(), 'name' => $form['name']]);
            flash('success', t('Departemen {name} ditambahkan.', ['name' => $form['name']]));
        }
        redirect('/admin/departments.php');
    }
}

$departments = db()->query(
    'SELECT d.*,
            (SELECT COUNT(*) FROM users WHERE department_id = d.id) AS users,
            (SELECT COUNT(*) FROM documents WHERE department_id = d.id) AS docs,
            (SELECT COUNT(*) FROM folders WHERE department_id = d.id) AS folders
     FROM departments d ORDER BY d.name'
)->fetchAll();

$pageTitle = t('Departemen');
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h4 mb-3"><?= e(t('Departemen')) ?></h1>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light"><tr><th><?= e(t('Kode')) ?></th><th><?= e(t('Nama')) ?></th><th class="text-center"><?= e(t('User')) ?></th><th class="text-center"><?= e(t('Dokumen')) ?></th><th class="text-center"><?= e(t('Folder')) ?></th><th></th></tr></thead>
          <tbody>
          <?php foreach ($departments as $d): $used = $d['users'] || $d['docs'] || $d['folders']; ?>
            <tr class="<?= (int) $form['id'] === (int) $d['id'] ? 'table-primary' : '' ?>">
              <td><span class="badge text-bg-light border"><?= e($d['code']) ?></span></td>
              <td><?= e($d['name']) ?></td>
              <td class="text-center"><?= (int) $d['users'] ?></td>
              <td class="text-center"><?= (int) $d['docs'] ?></td>
              <td class="text-center"><?= (int) $d['folders'] ?></td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" title="<?= e(t('Edit')) ?>" href="?edit=<?= $d['id'] ?>"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('Hapus departemen {name}?', ['name' => $d['name']]), JSON_UNESCAPED_UNICODE)) ?>);">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $d['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" title="<?= e(t($used ? 'Masih dipakai' : 'Hapus')) ?>" <?= $used ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p class="small text-muted mt-2"><?= e(t('Departemen yang masih punya user, dokumen, atau folder tidak bisa dihapus.')) ?></p>
  </div>

  <div class="col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold"><?= e(t($form['id'] ? 'Edit departemen' : 'Tambah departemen')) ?></div>
      <div class="card-body">
        <?php if ($errors): ?>
          <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
          <div class="mb-3">
            <label class="form-label" for="name"><?= e(t('Nama')) ?></label>
            <input class="form-control" id="name" name="name" maxlength="100" required value="<?= e($form['name']) ?>" placeholder="<?= e(t('contoh: Legal')) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="code"><?= e(t('Kode')) ?></label>
            <input class="form-control text-uppercase" id="code" name="code" maxlength="20" required value="<?= e($form['code']) ?>" placeholder="<?= e(t('contoh: LEG')) ?>">
          </div>
          <button class="btn btn-primary"><?= e(t($form['id'] ? 'Simpan' : 'Tambah')) ?></button>
          <?php if ($form['id']): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/departments.php"><?= e(t('Batal')) ?></a><?php endif; ?>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>