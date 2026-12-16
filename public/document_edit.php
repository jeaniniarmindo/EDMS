<?php
// public/document_edit.php?id=DOC_ID - ubah data dokumen (judul, nomor, deskripsi, folder,
// kategori, kerahasiaan, tag). Isi file diubah lewat "Versi baru", bukan di sini.
// Aturan sama dengan versi baru: Admin semua, Manager departemennya, Staff miliknya,
// dan tidak bisa saat In review / Archived / di-check-out user lain.
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.edit');

$id = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
$doc = find_document_for_user($id);
if (!$doc) {
    audit_log('access_denied', $id ?: null, ['page' => 'document_edit']);
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}
$blockReason = document_edit_block_reason($doc);
if ($blockReason) {
    flash('warning', $blockReason);
    redirect('/document.php?id=' . $id);
}

$user = current_user();
$errors = [];

$stmt = db()->prepare(
    'SELECT t.name FROM tags t JOIN document_tag dt ON dt.tag_id = t.id WHERE dt.document_id = ? ORDER BY t.name'
);
$stmt->execute([$id]);
$currentTags = $stmt->fetchAll(PDO::FETCH_COLUMN);
sort($currentTags); // urutan sama dengan saat dibandingkan

$old = [
    'title'           => $doc['title'],
    'doc_number'      => $doc['doc_number'] ?? '',
    'description'     => $doc['description'] ?? '',
    'folder_id'       => $doc['folder_id'] !== null ? (string) $doc['folder_id'] : '',
    'category'        => $doc['category'],
    'confidentiality' => $doc['confidentiality'],
    'tags'            => implode(', ', $currentTags),
];

// Folder yang bisa dipilih: sama dengan halaman upload, plus folder dokumen saat ini
$folders = folder_tree();
if (!has_permission('document.view_all')) {
    $folders = array_values(array_filter($folders, fn($f) =>
        $f['department_id'] === null
        || (int) $f['department_id'] === (int) $user['department_id']
        || (int) $f['id'] === (int) $doc['folder_id']));
}
$folderIds = array_map('intval', array_column($folders, 'id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $before = $old;
    foreach ($old as $key => $default) {
        $old[$key] = trim($_POST[$key] ?? '');
    }

    if ($old['title'] === '') {
        $errors[] = t('Judul wajib diisi.');
    } elseif (mb_strlen($old['title']) > 255) {
        $errors[] = t('Judul maksimal 255 karakter.');
    }
    if (mb_strlen($old['doc_number']) > 50) {
        $errors[] = t('Nomor dokumen maksimal 50 karakter.');
    }
    if (!in_array($old['category'], DOC_CATEGORIES, true)) {
        $errors[] = t('Kategori tidak valid.');
    }
    if (!isset(CONFIDENTIALITY[$old['confidentiality']])) {
        $errors[] = t('Tingkat kerahasiaan tidak valid.');
    }
    if ($old['folder_id'] !== '' && !in_array((int) $old['folder_id'], $folderIds, true)) {
        $errors[] = t('Folder tidak valid.');
    }
    if ($old['doc_number'] !== '') {
        $stmt = db()->prepare('SELECT 1 FROM documents WHERE doc_number = ? AND id <> ?');
        $stmt->execute([$old['doc_number'], $id]);
        if ($stmt->fetchColumn()) {
            $errors[] = t('Nomor dokumen sudah dipakai dokumen lain.');
        }
    }

    // Normalisasi tag untuk dibandingkan dengan tag lama
    $newTags = array_values(array_unique(array_filter(array_map(
        fn($t) => mb_substr(mb_strtolower(trim($t)), 0, 50),
        explode(',', $old['tags'])
    ), 'strlen')));
    sort($newTags);
    $old['tags'] = implode(', ', $newTags);

    // Catat hanya field yang berubah
    $changes = [];
    foreach ($before as $key => $value) {
        if ((string) $value !== (string) $old[$key]) {
            $changes[$key] = ['dari' => mb_substr((string) $value, 0, 200), 'ke' => mb_substr((string) $old[$key], 0, 200)];
        }
    }

    if (!$errors && !$changes) {
        flash('info', t('Tidak ada perubahan.'));
        redirect('/document.php?id=' . $id);
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            // Cek ulang dengan baris terkunci: status bisa berubah sejak form dibuka
            $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $fresh = $stmt->fetch();
            $reason = $fresh ? document_edit_block_reason($fresh) : t('Dokumen tidak ditemukan.');
            if ($reason) {
                throw new RuntimeException($reason);
            }

            $pdo->prepare(
                'UPDATE documents SET title = ?, doc_number = ?, description = ?, folder_id = ?,
                                      category = ?, confidentiality = ?
                 WHERE id = ?'
            )->execute([
                $old['title'],
                $old['doc_number'] !== '' ? $old['doc_number'] : null,
                $old['description'] !== '' ? $old['description'] : null,
                $old['folder_id'] !== '' ? (int) $old['folder_id'] : null,
                $old['category'],
                $old['confidentiality'],
                $id,
            ]);

            if (isset($changes['tags'])) {
                $pdo->prepare('DELETE FROM document_tag WHERE document_id = ?')->execute([$id]);
                foreach ($newTags as $tag) {
                    $pdo->prepare('INSERT IGNORE INTO tags (name) VALUES (?)')->execute([$tag]);
                    $tagId = $pdo->prepare('SELECT id FROM tags WHERE name = ?');
                    $tagId->execute([$tag]);
                    $pdo->prepare('INSERT IGNORE INTO document_tag (document_id, tag_id) VALUES (?, ?)')
                        ->execute([$id, $tagId->fetchColumn()]);
                }
            }

            $pdo->commit();
            audit_log('document_edit', $id, ['changes' => $changes]);
            flash('success', t('Data dokumen berhasil diperbarui.'));
            redirect('/document.php?id=' . $id);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log($ex->getMessage());
            if ($ex instanceof RuntimeException) {
                $errors[] = $ex->getMessage();
            } elseif ($ex instanceof PDOException && $ex->getCode() === '23000') {
                $errors[] = t('Nomor dokumen sudah dipakai dokumen lain.');
            } else {
                $errors[] = APP_DEBUG ? t('Gagal menyimpan:') . ' ' . $ex->getMessage() : t('Gagal menyimpan perubahan. Coba lagi.');
            }
        }
    }
}

$pageTitle = t('Edit dokumen');
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <nav class="small mb-2"><a href="<?= BASE_URL ?>/document.php?id=<?= $id ?>">&larr; <?= e(t('Kembali ke dokumen')) ?></a></nav>
    <h1 class="h4 mb-3"><?= e(t('Edit dokumen')) ?></h1>

    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <div class="card shadow-sm">
      <div class="card-body">
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="id" value="<?= $id ?>">

          <div class="row">
            <div class="col-md-8 mb-3">
              <label class="form-label" for="title"><?= e(t('Judul')) ?> <span class="text-danger">*</span></label>
              <input class="form-control" id="title" name="title" maxlength="255" required value="<?= e($old['title']) ?>">
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label" for="doc_number"><?= e(t('Nomor dokumen')) ?></label>
              <input class="form-control" id="doc_number" name="doc_number" maxlength="50" value="<?= e($old['doc_number']) ?>">
            </div>
          </div>

          <div class="mb-3">
            <label class="form-label" for="description"><?= e(t('Deskripsi')) ?></label>
            <textarea class="form-control" id="description" name="description" rows="3"><?= e($old['description']) ?></textarea>
          </div>

          <div class="row">
            <div class="col-md-4 mb-3">
              <label class="form-label" for="folder_id"><?= e(t('Folder')) ?></label>
              <select class="form-select" id="folder_id" name="folder_id">
                <option value=""><?= e(t('(Tanpa folder)')) ?></option>
                <?php foreach ($folders as $f): ?>
                <option value="<?= (int) $f['id'] ?>" <?= (string) $f['id'] === (string) $old['folder_id'] ? 'selected' : '' ?>><?= e($f['path']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label" for="category"><?= e(t('Kategori')) ?></label>
              <select class="form-select" id="category" name="category">
                <?php foreach (DOC_CATEGORIES as $c): ?>
                  <option value="<?= e($c) ?>" <?= $c === $old['category'] ? 'selected' : '' ?>><?= e(t($c)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4 mb-3">
              <label class="form-label" for="confidentiality"><?= e(t('Kerahasiaan')) ?></label>
              <select class="form-select" id="confidentiality" name="confidentiality">
                <?php foreach (CONFIDENTIALITY as $val => $label): ?>
                  <option value="<?= $val ?>" <?= $val === $old['confidentiality'] ? 'selected' : '' ?>><?= e(t($label)) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>

          <div class="mb-4">
            <label class="form-label" for="tags"><?= e(t('Tag')) ?></label>
            <input class="form-control" id="tags" name="tags" placeholder="<?= e(t('contoh: 2026, laporan, urgent')) ?>" value="<?= e($old['tags']) ?>">
            <div class="form-text"><?= e(t('Pisahkan dengan koma. Untuk mengganti file, gunakan tombol "Versi baru" di halaman dokumen.')) ?></div>
          </div>

          <button class="btn btn-primary"><i class="bi bi-save"></i> <?= e(t('Simpan perubahan')) ?></button>
          <a href="<?= BASE_URL ?>/document.php?id=<?= $id ?>" class="btn btn-outline-secondary"><?= e(t('Batal')) ?></a>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
