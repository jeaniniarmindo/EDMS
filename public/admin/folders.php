<?php
// public/admin/folders.php - tambah, ubah, pindah, hapus folder (struktur pohon)
require_once __DIR__ . '/../../includes/functions.php';
require_permission('user.manage');

$errors = [];
$form = ['id' => 0, 'name' => '', 'parent_id' => '', 'department_id' => ''];

if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT id, name, parent_id, department_id FROM folders WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $form = $stmt->fetch() ?: $form;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($action === 'delete') {
        $stmt = db()->prepare(
            'SELECT f.name,
                    (SELECT COUNT(*) FROM documents WHERE folder_id = f.id) AS docs,
                    (SELECT COUNT(*) FROM folders WHERE parent_id = f.id) AS children
             FROM folders f WHERE f.id = ?'
        );
        $stmt->execute([$id]);
        $folder = $stmt->fetch();
        if (!$folder) {
            flash('danger', t('Folder tidak ditemukan.'));
        } elseif ($folder['docs'] || $folder['children']) {
            flash('warning', t('Folder {name} tidak bisa dihapus karena masih berisi {docs} dokumen dan {children} subfolder. Pindahkan dulu isinya.',
                ['name' => $folder['name'], 'docs' => $folder['docs'], 'children' => $folder['children']]));
        } else {
            db()->prepare('DELETE FROM folders WHERE id = ?')->execute([$id]);
            audit_log('folder_delete', null, ['folder_id' => $id, 'name' => $folder['name']]);
            flash('success', t('Folder {name} dihapus.', ['name' => $folder['name']]));
        }
        redirect('/admin/folders.php');
    }

    // Simpan (tambah atau ubah)
    $form = [
        'id'            => $id,
        'name'          => trim($_POST['name'] ?? ''),
        'parent_id'     => $_POST['parent_id'] ?? '',
        'department_id' => $_POST['department_id'] ?? '',
    ];
    $parentId = $form['parent_id'] !== '' ? (int) $form['parent_id'] : null;
    $deptId = $form['department_id'] !== '' ? (int) $form['department_id'] : null;

    if ($form['name'] === '' || mb_strlen($form['name']) > 150) {
        $errors[] = t('Nama folder wajib diisi (maksimal 150 karakter).');
    } elseif (str_contains($form['name'], '/')) {
        $errors[] = t('Nama folder tidak boleh mengandung tanda "/".');
    }
    if ($parentId !== null) {
        $stmt = db()->prepare('SELECT 1 FROM folders WHERE id = ?');
        $stmt->execute([$parentId]);
        if (!$stmt->fetchColumn()) {
            $errors[] = t('Folder induk tidak ditemukan.');
        } elseif ($id && in_array($parentId, folder_with_descendants($id), true)) {
            $errors[] = t('Folder tidak bisa dipindah ke dalam dirinya sendiri atau subfoldernya.');
        }
    }
    if ($deptId !== null) {
        $stmt = db()->prepare('SELECT 1 FROM departments WHERE id = ?');
        $stmt->execute([$deptId]);
        if (!$stmt->fetchColumn()) {
            $errors[] = t('Departemen tidak valid.');
        }
    }
    // Nama harus unik di dalam folder induk yang sama
    $stmt = db()->prepare('SELECT 1 FROM folders WHERE name = ? AND parent_id <=> ? AND id <> ?');
    $stmt->execute([$form['name'], $parentId, $id]);
    if ($stmt->fetchColumn()) {
        $errors[] = t('Sudah ada folder dengan nama yang sama di lokasi ini.');
    }

    if (!$errors) {
        if ($id) {
            db()->prepare('UPDATE folders SET name = ?, parent_id = ?, department_id = ? WHERE id = ?')
                ->execute([$form['name'], $parentId, $deptId, $id]);
            audit_log('folder_update', null, ['folder_id' => $id, 'name' => $form['name'], 'parent_id' => $parentId]);
            flash('success', t('Folder {name} diperbarui.', ['name' => $form['name']]));
        } else {
            db()->prepare('INSERT INTO folders (name, parent_id, department_id, created_by) VALUES (?, ?, ?, ?)')
                ->execute([$form['name'], $parentId, $deptId, current_user()['id']]);
            audit_log('folder_create', null, ['folder_id' => (int) db()->lastInsertId(), 'name' => $form['name']]);
            flash('success', t('Folder {name} ditambahkan.', ['name' => $form['name']]));
        }
        redirect('/admin/folders.php');
    }
}

$tree = folder_tree();
$departments = db()->query('SELECT id, name FROM departments ORDER BY name')->fetchAll();

// Saat edit, folder itu sendiri dan subfoldernya tidak boleh jadi induk
$blocked = $form['id'] ? folder_with_descendants((int) $form['id']) : [];

$pageTitle = t('Folder');
require __DIR__ . '/../../includes/header.php';
?>
<h1 class="h4 mb-3"><?= e(t('Folder')) ?></h1>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="card shadow-sm">
      <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <thead class="table-light"><tr><th><?= e(t('Folder')) ?></th><th><?= e(t('Departemen')) ?></th><th class="text-center"><?= e(t('Dokumen')) ?></th><th></th></tr></thead>
          <tbody>
          <?php if (!$tree): ?>
            <tr><td colspan="4" class="text-center text-muted py-4"><?= e(t('Belum ada folder.')) ?></td></tr>
          <?php endif; ?>
          <?php foreach ($tree as $f): $used = $f['doc_count'] || $f['child_count']; ?>
            <tr class="<?= (int) $form['id'] === (int) $f['id'] ? 'table-primary' : '' ?>">
              <td style="padding-left: <?= 12 + $f['depth'] * 24 ?>px;">
                <i class="bi <?= $f['child_count'] ? 'bi-folder2-open' : 'bi-folder' ?> text-warning"></i> <?= e($f['name']) ?>
              </td>
              <td class="small"><?= e($f['department_name'] ?? t('Semua departemen')) ?></td>
              <td class="text-center">
                <?php if ($f['doc_count']): ?>
                  <a href="<?= BASE_URL ?>/documents.php?folder_id=<?= $f['id'] ?>"><?= (int) $f['doc_count'] ?></a>
                <?php else: ?>0<?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <a class="btn btn-sm btn-outline-secondary" title="<?= e(t('Edit')) ?>" href="?edit=<?= $f['id'] ?>"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline" onsubmit="return confirm(<?= e(json_encode(t('Hapus folder {name}?', ['name' => $f['name']]), JSON_UNESCAPED_UNICODE)) ?>);">
                  <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $f['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" title="<?= e(t($used ? 'Masih berisi dokumen atau subfolder' : 'Hapus')) ?>" <?= $used ? 'disabled' : '' ?>><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p class="small text-muted mt-2"><?= e(t('Folder yang masih berisi dokumen atau subfolder tidak bisa dihapus. "Semua departemen" berarti folder bisa dipilih oleh user dari departemen mana pun.')) ?></p>
  </div>

  <div class="col-lg-4">
    <div class="card shadow-sm">
      <div class="card-header bg-white fw-semibold"><?= e(t($form['id'] ? 'Edit folder' : 'Tambah folder')) ?></div>
      <div class="card-body">
        <?php if ($errors): ?>
          <div class="alert alert-danger py-2 small"><ul class="mb-0 ps-3"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
          <div class="mb-3">
            <label class="form-label" for="name"><?= e(t('Nama folder')) ?></label>
            <input class="form-control" id="name" name="name" maxlength="150" required value="<?= e($form['name']) ?>" placeholder="<?= e(t('contoh: Laporan 2026')) ?>">
          </div>
          <div class="mb-3">
            <label class="form-label" for="parent_id"><?= e(t('Di dalam folder')) ?></label>
            <select class="form-select" id="parent_id" name="parent_id">
              <option value=""><?= e(t('(Folder utama)')) ?></option>
              <?php foreach ($tree as $f): if (in_array((int) $f['id'], $blocked, true)) continue; ?>
                <option value="<?= $f['id'] ?>" <?= (string) $f['id'] === (string) $form['parent_id'] ? 'selected' : '' ?>><?= e($f['path']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label" for="department_id"><?= e(t('Departemen')) ?></label>
            <select class="form-select" id="department_id" name="department_id">
              <option value=""><?= e(t('Semua departemen')) ?></option>
              <?php foreach ($departments as $d): ?>
                <option value="<?= $d['id'] ?>" <?= (string) $d['id'] === (string) $form['department_id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <button class="btn btn-primary"><?= e(t($form['id'] ? 'Simpan' : 'Tambah')) ?></button>
          <?php if ($form['id']): ?><a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/folders.php"><?= e(t('Batal')) ?></a><?php endif; ?>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../../includes/footer.php'; ?>