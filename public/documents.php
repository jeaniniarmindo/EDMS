<?php
// public/documents.php - daftar dokumen dengan filter dan halaman
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.view');

$perPage = 20;
$page = max(1, (int) ($_GET['page'] ?? 1));
$q = trim($_GET['q'] ?? '');
$folderId = (int) ($_GET['folder_id'] ?? 0);
$category = $_GET['category'] ?? '';
$status = $_GET['status'] ?? '';

[$accessSql, $params] = document_access_sql();
$where = [$accessSql];

if ($q !== '') {
    $where[] = '(d.title LIKE :q1 OR d.doc_number LIKE :q2 OR d.description LIKE :q3)';
    $params['q1'] = $params['q2'] = $params['q3'] = '%' . $q . '%';
}
if ($folderId > 0) {
    // Termasuk dokumen di dalam subfolder
    $where[] = 'd.folder_id IN (' . implode(',', folder_with_descendants($folderId)) . ')';
}
if (in_array($category, DOC_CATEGORIES, true)) {
    $where[] = 'd.category = :category';
    $params['category'] = $category;
}
if (isset(DOC_STATUS[$status])) {
    $where[] = 'd.status = :status';
    $params['status'] = $status;
}
$whereSql = implode(' AND ', $where);

$stmt = db()->prepare("SELECT COUNT(*) FROM documents d WHERE $whereSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare(
    "SELECT d.*, v.version_no, v.file_name, v.size_bytes, u.name AS owner_name, f.name AS folder_name
     FROM documents d
     LEFT JOIN document_versions v ON v.id = d.current_version_id
     LEFT JOIN users u ON u.id = d.owner_id
     LEFT JOIN folders f ON f.id = d.folder_id
     WHERE $whereSql
     ORDER BY d.updated_at DESC
     LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$documents = $stmt->fetchAll();

$folders = folder_tree();
$folderPaths = array_column($folders, 'path', 'id');

// URL halaman dengan filter yang sama
function page_url(int $p): string
{
    $query = $_GET;
    $query['page'] = $p;
    return BASE_URL . '/documents.php?' . http_build_query($query);
}

$pageTitle = t('Dokumen');
require __DIR__ . '/../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0"><?= e(t('Dokumen')) ?> <span class="text-muted fs-6">(<?= $total ?>)</span></h1>
  <?php if (has_permission('document.upload')): ?>
    <a href="<?= BASE_URL ?>/upload.php" class="btn btn-primary"><i class="bi bi-upload"></i> <?= e(t('Upload')) ?></a>
  <?php endif; ?>
</div>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-4">
    <input class="form-control" name="q" placeholder="<?= e(t('Cari judul, nomor, deskripsi')) ?>" value="<?= e($q) ?>">
  </div>
  <div class="col-md-2">
    <select class="form-select" name="folder_id">
      <option value=""><?= e(t('Semua folder')) ?></option>
      <?php foreach ($folders as $f): ?>
        <option value="<?= $f['id'] ?>" <?= $f['id'] == $folderId ? 'selected' : '' ?>><?= e($f['path']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <select class="form-select" name="category">
      <option value=""><?= e(t('Semua kategori')) ?></option>
      <?php foreach (DOC_CATEGORIES as $c): ?>
        <option value="<?= e($c) ?>" <?= $c === $category ? 'selected' : '' ?>><?= e(t($c)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <select class="form-select" name="status">
      <option value=""><?= e(t('Semua status')) ?></option>
      <?php foreach (DOC_STATUS as $val => $label): ?>
        <option value="<?= $val ?>" <?= $val === $status ? 'selected' : '' ?>><?= e(t($label)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2 d-grid">
    <button class="btn btn-outline-primary"><i class="bi bi-search"></i> <?= e(t('Filter')) ?></button>
  </div>
</form>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-hover align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th><?= e(t('Judul')) ?></th>
          <th><?= e(t('Folder')) ?></th>
          <th><?= e(t('Kategori')) ?></th>
          <th><?= e(t('Kerahasiaan')) ?></th>
          <th><?= e(t('Status')) ?></th>
          <th><?= e(t('Versi')) ?></th>
          <th><?= e(t('Pemilik')) ?></th>
          <th><?= e(t('Diperbarui')) ?></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
      <?php if (!$documents): ?>
        <tr><td colspan="9" class="text-center text-muted py-4"><?= e(t('Belum ada dokumen.')) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($documents as $d): ?>
        <tr>
          <td>
            <a class="fw-semibold text-decoration-none" href="<?= BASE_URL ?>/document.php?id=<?= $d['id'] ?>"><?= e($d['title']) ?></a>
            <div class="small text-muted">
              <?= e($d['doc_number'] ?? '') ?>
              <?= $d['file_name'] ? '· ' . e($d['file_name']) . ' · ' . format_bytes((int) $d['size_bytes']) : '' ?>
            </div>
          </td>
          <td class="small"><?= e($folderPaths[$d['folder_id']] ?? '-') ?></td>
          <td><?= e(t($d['category'])) ?></td>
          <td><?= confidentiality_badge($d['confidentiality']) ?></td>
          <td><?= status_badge($d['status']) ?></td>
          <td>v<?= (int) $d['version_no'] ?></td>
          <td><?= e($d['owner_name'] ?? '-') ?></td>
          <td class="small"><?= e(date('d M Y H:i', strtotime($d['updated_at']))) ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-secondary" title="<?= e(t('Download')) ?>"
               href="<?= BASE_URL ?>/download.php?id=<?= $d['id'] ?>"><i class="bi bi-download"></i></a>
            <?php if (document_edit_block_reason($d) === null): ?>
              <a class="btn btn-sm btn-outline-primary" title="<?= e(t('Edit')) ?>"
                 href="<?= BASE_URL ?>/document_edit.php?id=<?= $d['id'] ?>"><i class="bi bi-pencil-square"></i></a>
            <?php endif; ?>
            <?php if (document_delete_block_reason($d) === null): ?>
              <form method="post" action="<?= BASE_URL ?>/document_delete.php" class="d-inline"
                    onsubmit="return confirm(<?= e(json_encode(t('Hapus dokumen "{title}" beserta semua versinya? Tidak bisa dikembalikan.', ['title' => $d['title']]), JSON_UNESCAPED_UNICODE)) ?>);">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
                <button class="btn btn-sm btn-outline-danger" title="<?= e(t('Hapus')) ?>"><i class="bi bi-trash"></i></button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
<nav class="mt-3">
  <ul class="pagination justify-content-center">
    <?php for ($p = 1; $p <= $pages; $p++): ?>
      <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(page_url($p)) ?>"><?= $p ?></a></li>
    <?php endfor; ?>
  </ul>
</nav>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>