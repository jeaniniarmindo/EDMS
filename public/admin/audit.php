<?php
// public/admin/audit.php - audit log dengan filter + export CSV
// Admin melihat semua; Manager hanya aktivitas departemennya.
require_once __DIR__ . '/../../includes/functions.php';
require_permission('audit.view');
$me = current_user();

$userId = (int) ($_GET['user_id'] ?? 0);
$action = trim($_GET['action'] ?? '');
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';
$docId = (int) ($_GET['document_id'] ?? 0);
$perPage = 50;
$page = max(1, (int) ($_GET['page'] ?? 1));

$where = ['1 = 1'];
$params = [];
if (!has_permission('document.view_all')) {
    // Manager: aktivitas user di departemennya atau dokumen milik departemennya
    $where[] = '(u.department_id = ? OR d.department_id = ?)';
    $params[] = $me['department_id'];
    $params[] = $me['department_id'];
}
if ($userId) {
    $where[] = 'a.user_id = ?';
    $params[] = $userId;
}
if ($action !== '') {
    $where[] = 'a.action = ?';
    $params[] = $action;
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
    $where[] = 'a.created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    $where[] = 'a.created_at <= ?';
    $params[] = $to . ' 23:59:59';
}
if ($docId) {
    $where[] = 'a.document_id = ?';
    $params[] = $docId;
}
$whereSql = implode(' AND ', $where);
$baseSql = "FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            LEFT JOIN documents d ON d.id = a.document_id
            WHERE $whereSql";

/* ----- Export CSV ----- */
if (($_GET['export'] ?? '') === 'csv') {
    $stmt = db()->prepare("SELECT a.created_at, u.name AS user_name, u.email, a.action, a.document_id, d.title,
                                  a.ip_address, a.details_json $baseSql ORDER BY a.id DESC LIMIT 10000");
    $stmt->execute($params);
    audit_log('audit_export', null, ['filters' => array_filter($_GET)]);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="audit_log_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
    fputcsv($out, ['Waktu', 'Nama', 'Email', 'Aksi', 'ID Dokumen', 'Judul Dokumen', 'IP', 'Detail']);
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        fputcsv($out, $row);
    }
    fclose($out);
    exit;
}

$stmt = db()->prepare("SELECT COUNT(*) $baseSql");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare("SELECT a.*, u.name AS user_name, d.title $baseSql ORDER BY a.id DESC LIMIT $perPage OFFSET $offset");
$stmt->execute($params);
$logs = $stmt->fetchAll();

$users = db()->query('SELECT id, name FROM users ORDER BY name')->fetchAll();
$actions = db()->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

function audit_url(array $extra): string
{
    return BASE_URL . '/admin/audit.php?' . http_build_query(array_merge($_GET, $extra));
}

$pageTitle = t('Audit log');
require __DIR__ . '/../../includes/header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0"><?= e(t('Audit log')) ?> <span class="text-muted fs-6">(<?= $total ?>)</span></h1>
  <a class="btn btn-outline-success" href="<?= e(audit_url(['export' => 'csv', 'page' => null])) ?>"><i class="bi bi-filetype-csv"></i> <?= e(t('Export CSV')) ?></a>
</div>

<form class="row g-2 mb-3" method="get">
  <div class="col-md-3">
    <select class="form-select" name="user_id">
      <option value=""><?= e(t('Semua user')) ?></option>
      <?php foreach ($users as $u): ?>
        <option value="<?= $u['id'] ?>" <?= $u['id'] == $userId ? 'selected' : '' ?>><?= e($u['name']) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2">
    <select class="form-select" name="action">
      <option value=""><?= e(t('Semua aksi')) ?></option>
      <?php foreach ($actions as $act): ?>
        <option <?= $act === $action ? 'selected' : '' ?>><?= e($act) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2"><input class="form-control" type="date" name="from" value="<?= e($from) ?>" title="<?= e(t('Dari tanggal')) ?>"></div>
  <div class="col-md-2"><input class="form-control" type="date" name="to" value="<?= e($to) ?>" title="<?= e(t('Sampai tanggal')) ?>"></div>
  <div class="col-md-1"><input class="form-control" type="number" name="document_id" placeholder="<?= e(t('ID dok')) ?>" value="<?= $docId ?: '' ?>"></div>
  <div class="col-md-2 d-grid"><button class="btn btn-outline-primary"><i class="bi bi-search"></i> <?= e(t('Filter')) ?></button></div>
</form>

<div class="card shadow-sm">
  <div class="table-responsive">
    <table class="table table-sm align-middle mb-0">
      <thead class="table-light"><tr><th><?= e(t('Waktu')) ?></th><th><?= e(t('User')) ?></th><th><?= e(t('Aksi')) ?></th><th><?= e(t('Dokumen')) ?></th><th>IP</th><th><?= e(t('Detail')) ?></th></tr></thead>
      <tbody>
      <?php if (!$logs): ?>
        <tr><td colspan="6" class="text-center text-muted py-4"><?= e(t('Tidak ada data.')) ?></td></tr>
      <?php endif; ?>
      <?php foreach ($logs as $l):
          $danger = in_array($l['action'], ['access_denied', 'login_failed', 'login_blocked', 'checksum_mismatch', 'force_unlock'], true); ?>
        <tr>
          <td class="small text-nowrap"><?= e(date('d M Y H:i:s', strtotime($l['created_at']))) ?></td>
          <td class="small"><?= e($l['user_name'] ?? '-') ?></td>
          <td><span class="badge <?= $danger ? 'text-bg-danger' : 'text-bg-light border' ?>"><?= e($l['action']) ?></span></td>
          <td class="small">
            <?php if ($l['document_id']): ?>
              <a href="<?= BASE_URL ?>/document.php?id=<?= $l['document_id'] ?>">#<?= $l['document_id'] ?> <?= e($l['title'] ?? '(dihapus)') ?></a>
            <?php else: ?>-<?php endif; ?>
          </td>
          <td class="small text-muted"><?= e($l['ip_address'] ?? '') ?></td>
          <td class="small text-muted text-break" style="max-width: 280px;"><?= e($l['details_json'] ?? '') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($pages > 1): ?>
<nav class="mt-3">
  <ul class="pagination pagination-sm justify-content-center flex-wrap">
    <?php for ($p = max(1, $page - 5); $p <= min($pages, $page + 5); $p++): ?>
      <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(audit_url(['page' => $p])) ?>"><?= $p ?></a></li>
    <?php endfor; ?>
  </ul>
</nav>
<?php endif; ?>
<?php require __DIR__ . '/../../includes/footer.php'; ?>