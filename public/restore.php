<?php
// public/restore.php - jadikan versi lama sebagai versi aktif (POST)
// Versi lama disalin menjadi versi baru, jadi riwayat tetap lengkap.
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$versionId = (int) ($_POST['version_id'] ?? 0);
$doc = find_document_for_user($id);
if (!$doc) {
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}
if ($reason = document_edit_block_reason($doc)) {
    flash('warning', $reason);
    redirect('/document.php?id=' . $id);
}

$stmt = db()->prepare('SELECT * FROM document_versions WHERE id = ? AND document_id = ?');
$stmt->execute([$versionId, $id]);
$old = $stmt->fetch();
if (!$old || (int) $old['id'] === (int) $doc['current_version_id']) {
    flash('danger', t('Versi tidak valid.'));
    redirect('/document.php?id=' . $id);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    // File fisik dipakai ulang (tidak diubah), hanya dibuat baris versi baru
    $versionNo = add_document_version($id, $old, 'Restore dari v' . $old['version_no']);
    $pdo->commit();
    audit_log('restore', $id, ['version' => $versionNo, 'from_version' => (int) $old['version_no']]);
    flash('success', t('v{old} dipulihkan sebagai v{new}.', ['old' => $old['version_no'], 'new' => $versionNo]));
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($ex->getMessage());
    flash('danger', APP_DEBUG ? t('Gagal memulihkan versi.') . ' ' . $ex->getMessage() : t('Gagal memulihkan versi.'));
}
redirect('/document.php?id=' . $id);