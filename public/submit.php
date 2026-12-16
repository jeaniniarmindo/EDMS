<?php
// public/submit.php - ajukan dokumen untuk direview (POST dari document.php)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$doc = find_document_for_user($id);
if (!$doc) {
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}
if ($reason = document_edit_block_reason($doc)) {
    flash('warning', $reason);
    redirect('/document.php?id=' . $id);
}
if ($doc['status'] !== 'draft') {
    flash('warning', t('Hanya dokumen berstatus Draft yang bisa diajukan.'));
    redirect('/document.php?id=' . $id);
}

// Template sesuai kategori, jika tidak ada pakai template General
$stmt = db()->prepare(
    "SELECT * FROM workflow_templates
     WHERE is_active = 1 AND document_category IN (?, 'General')
     ORDER BY document_category = ? DESC, id ASC LIMIT 1"
);
$stmt->execute([$doc['category'], $doc['category']]);
$template = $stmt->fetch();

$steps = [];
if ($template) {
    $stmt = db()->prepare('SELECT * FROM workflow_steps WHERE template_id = ? ORDER BY step_order');
    $stmt->execute([$template['id']]);
    $steps = $stmt->fetchAll();
}
if (!$steps) {
    flash('danger', t('Belum ada alur persetujuan untuk kategori ini. Hubungi administrator.'));
    redirect('/document.php?id=' . $id);
}

$pdo = db();
try {
    $pdo->beginTransaction();

    $pdo->prepare(
        "INSERT INTO workflow_instances (document_id, version_id, template_id, current_step, status, started_by)
         VALUES (?, ?, ?, ?, 'in_progress', ?)"
    )->execute([$id, $doc['current_version_id'], $template['id'], $steps[0]['step_order'], current_user()['id']]);
    $instanceId = (int) $pdo->lastInsertId();

    // Status In review dan lepas lock: dokumen tidak bisa diubah selama review
    $pdo->prepare("UPDATE documents SET status = 'in_review', locked_by = NULL, locked_at = NULL WHERE id = ?")
        ->execute([$id]);

    open_approval_step($instanceId, $steps[0], $doc);

    $pdo->commit();
    audit_log('submit', $id, ['workflow' => $template['name']]);
    flash('success', t('Dokumen diajukan untuk direview ({workflow}).', ['workflow' => $template['name']]));
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($ex->getMessage());
    flash('danger', APP_DEBUG ? t('Gagal mengajukan dokumen.') . ' ' . $ex->getMessage() : t('Gagal mengajukan dokumen.'));
}
redirect('/document.php?id=' . $id);