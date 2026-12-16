<?php
// public/upload.php - upload dokumen baru (versi 1)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.upload');

$user = current_user();
$errors = [];
$old = ['title' => '', 'doc_number' => '', 'description' => '', 'folder_id' => '',
        'category' => 'General', 'confidentiality' => 'internal', 'tags' => ''];

// Folder yang bisa dipilih: milik departemen user atau "semua departemen"; admin melihat semua
$folders = folder_tree();
if (!has_permission('document.view_all')) {
    $folders = array_values(array_filter($folders, fn($f) =>
        $f['department_id'] === null || (int) $f['department_id'] === (int) $user['department_id']));
}
$folderIds = array_column($folders, 'id');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    foreach ($old as $key => $default) {
        $old[$key] = trim($_POST[$key] ?? $default);
    }

    // Validasi input
    if ($old['title'] === '') {
        $errors[] = t('Judul wajib diisi.');
    } elseif (mb_strlen($old['title']) > 255) {
        $errors[] = t('Judul maksimal 255 karakter.');
    }
    if (!in_array($old['category'], DOC_CATEGORIES, true)) {
        $errors[] = t('Kategori tidak valid.');
    }
    if (!isset(CONFIDENTIALITY[$old['confidentiality']])) {
        $errors[] = t('Tingkat kerahasiaan tidak valid.');
    }
    if ($old['folder_id'] !== '' && !in_array((int) $old['folder_id'], array_map('intval', $folderIds), true)) {
        $errors[] = t('Folder tidak valid.');
    }
    if ($old['doc_number'] !== '') {
        $stmt = db()->prepare('SELECT 1 FROM documents WHERE doc_number = ?');
        $stmt->execute([$old['doc_number']]);
        if ($stmt->fetchColumn()) {
            $errors[] = t('Nomor dokumen sudah dipakai.');
        }
    }

    $stored = null;
    if (!$errors) {
        try {
            $stored = store_uploaded_file($_FILES['file'] ?? []);
            // Teks isi file untuk pencarian; jika gagal, upload tetap jalan (status 'failed')
            $stored += extract_for_version($stored['file_path'], $stored['mime_type']);
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    if (!$errors) {
        $pdo = db();
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO documents (title, doc_number, description, folder_id, department_id,
                                        category, confidentiality, status, owner_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, \'draft\', ?)'
            );
            $stmt->execute([
                $old['title'],
                $old['doc_number'] !== '' ? $old['doc_number'] : null,
                $old['description'] !== '' ? $old['description'] : null,
                $old['folder_id'] !== '' ? (int) $old['folder_id'] : null,
                $user['department_id'],
                $old['category'],
                $old['confidentiality'],
                $user['id'],
            ]);
            $documentId = (int) $pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO document_versions (document_id, version_no, file_path, file_name, mime_type,
                                                size_bytes, checksum_sha256, ocr_status,
                                                content_text, extract_status, change_note, uploaded_by)
                 VALUES (?, 1, ?, ?, ?, ?, ?, ?, ?, ?, \'Initial upload\', ?)'
            );
            $stmt->execute([
                $documentId, $stored['file_path'], $stored['file_name'], $stored['mime_type'],
                $stored['size_bytes'], $stored['checksum_sha256'], $stored['ocr_status'],
                $stored['content_text'], $stored['extract_status'], $user['id'],
            ]);
            $versionId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE documents SET current_version_id = ? WHERE id = ?')
                ->execute([$versionId, $documentId]);

            // Tag: dipisah koma, dibuat otomatis jika belum ada
            $tags = array_unique(array_filter(array_map(
                fn($t) => mb_strtolower(trim($t)),
                explode(',', $old['tags'])
            )));
            foreach ($tags as $tag) {
                $tag = mb_substr($tag, 0, 50);
                $pdo->prepare('INSERT IGNORE INTO tags (name) VALUES (?)')->execute([$tag]);
                $tagId = $pdo->prepare('SELECT id FROM tags WHERE name = ?');
                $tagId->execute([$tag]);
                $pdo->prepare('INSERT IGNORE INTO document_tag (document_id, tag_id) VALUES (?, ?)')
                    ->execute([$documentId, $tagId->fetchColumn()]);
            }

            $pdo->commit();
            audit_log('upload', $documentId, ['version' => 1, 'file' => $stored['file_name']]);
            flash('success', t('Dokumen "{title}" berhasil diupload.', ['title' => $old['title']]));
            redirect('/documents.php');
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            @unlink(UPLOAD_DIR . '/' . $stored['file_path']); // hapus file jika database gagal
            error_log($ex->getMessage());
            $errors[] = APP_DEBUG ? t('Gagal menyimpan:') . ' ' . $ex->getMessage() : t('Gagal menyimpan dokumen. Coba lagi.');
        }
    }
}

$pageTitle = t('Upload dokumen');
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-8">
    <h1 class="h4 mb-3"><?= e(t('Upload dokumen')) ?></h1>

    <?php if ($errors): ?>
      <div class="alert alert-danger">
        <ul class="mb-0"><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>

    <div class="card shadow-sm">
      <div class="card-body">
        <form method="post" enctype="multipart/form-data">
          <?= csrf_field() ?>

          <div class="mb-3">
            <label class="form-label" for="file"><?= e(t('File')) ?> <span class="text-danger">*</span></label>
            <input class="form-control" type="file" id="file" name="file" required
                   accept=".<?= implode(',.', array_keys(ALLOWED_FILES)) ?>">
            <div class="form-text"><?= e(t('PDF, Word, Excel, PowerPoint, JPG atau PNG. Maksimal {mb} MB.', ['mb' => MAX_UPLOAD_MB])) ?></div>
          </div>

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
            <div class="form-text"><?= e(t('Pisahkan dengan koma.')) ?></div>
          </div>

          <button class="btn btn-primary"><i class="bi bi-upload"></i> <?= e(t('Upload')) ?></button>
          <a href="<?= BASE_URL ?>/documents.php" class="btn btn-outline-secondary"><?= e(t('Batal')) ?></a>
        </form>
      </div>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>