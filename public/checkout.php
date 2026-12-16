<?php
// public/checkout.php - check-out (kunci) dan check-in (buka kunci) dokumen (POST)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';
$user = current_user();
$doc = find_document_for_user($id);

if (!$doc || !can_edit_document($doc)) {
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}

if ($action === 'lock') {
    if ($reason = document_edit_block_reason($doc)) {
        flash('warning', $reason);
    } else {
        // WHERE locked_by IS NULL mencegah dua user mengunci bersamaan
        $stmt = db()->prepare('UPDATE documents SET locked_by = ?, locked_at = NOW() WHERE id = ? AND locked_by IS NULL');
        $stmt->execute([$user['id'], $id]);
        if ($stmt->rowCount() === 1) {
            audit_log('checkout', $id);
            flash('success', t('Dokumen di-check-out. User lain tidak bisa mengubahnya sampai Anda check-in.'));
        } else {
            flash('warning', t('Dokumen sudah di-check-out oleh user lain.'));
        }
    }
} elseif ($action === 'unlock') {
    $isMine = (int) $doc['locked_by'] === $user['id'];
    if ($doc['locked_by'] !== null && ($isMine || has_permission('document.view_all'))) {
        db()->prepare('UPDATE documents SET locked_by = NULL, locked_at = NULL WHERE id = ?')->execute([$id]);
        audit_log($isMine ? 'checkin' : 'force_unlock', $id, $isMine ? null : ['was_locked_by' => (int) $doc['locked_by']]);
        flash('success', $isMine ? t('Dokumen di-check-in.') : t('Lock dokumen dibuka.'));
    }
}
redirect('/document.php?id=' . $id);