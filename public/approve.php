<?php
// public/approve.php - setujui, tolak, atau minta revisi (POST)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.approve');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/tasks.php');
}
verify_csrf();

$approvalId = (int) ($_POST['approval_id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$comment = trim($_POST['comment'] ?? '');
$back = ($_POST['back'] ?? '') === 'document' ? null : '/tasks.php';
$user = current_user();

$labels = ['approved' => 'Dokumen disetujui.', 'rejected' => 'Dokumen ditolak.', 'changes_requested' => 'Dokumen diminta revisi.'];
if (!isset($labels[$decision])) {
    flash('danger', t('Keputusan tidak valid.'));
    redirect('/tasks.php');
}
if ($decision !== 'approved' && $comment === '') {
    flash('danger', t('Komentar wajib diisi saat menolak atau meminta revisi.'));
    redirect($back ?? '/tasks.php');
}

$pdo = db();
try {
    $pdo->beginTransaction();

    // Kunci baris approval agar tidak diputuskan dua kali bersamaan
    $stmt = $pdo->prepare(
        "SELECT a.*, wi.document_id, wi.template_id, wi.status AS instance_status
         FROM approvals a JOIN workflow_instances wi ON wi.id = a.instance_id
         WHERE a.id = ? FOR UPDATE"
    );
    $stmt->execute([$approvalId]);
    $approval = $stmt->fetch();

    if (!$approval || $approval['decision'] !== 'pending' || $approval['instance_status'] !== 'in_progress') {
        throw new DomainException(t('Tugas ini sudah diputuskan atau tidak lagi aktif.'));
    }

    $docId = (int) $approval['document_id'];
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ?');
    $stmt->execute([$docId]);
    $doc = $stmt->fetch();

    $stmt = $pdo->prepare('SELECT * FROM workflow_steps WHERE id = ?');
    $stmt->execute([$approval['step_id']]);
    $step = $stmt->fetch();

    if (!user_can_decide($step, $doc)) {
        throw new DomainException(t('Anda bukan approver untuk langkah ini.'));
    }

    $pdo->prepare('UPDATE approvals SET decision = ?, user_id = ?, comment = ?, decided_at = NOW() WHERE id = ?')
        ->execute([$decision, $user['id'], $comment !== '' ? $comment : null, $approvalId]);

    $owner = [(int) $doc['owner_id']];
    $byWho = $user['name'];

    if ($decision === 'approved') {
        // Ada langkah berikutnya?
        $stmt = $pdo->prepare('SELECT * FROM workflow_steps WHERE template_id = ? AND step_order > ? ORDER BY step_order LIMIT 1');
        $stmt->execute([$approval['template_id'], $step['step_order']]);
        $next = $stmt->fetch();

        if ($next) {
            $pdo->prepare('UPDATE workflow_instances SET current_step = ? WHERE id = ?')
                ->execute([$next['step_order'], $approval['instance_id']]);
            open_approval_step((int) $approval['instance_id'], $next, $doc);
            notify($owner, $docId, 'step_approved', t('{who} menyetujui langkah "{step}": {title}', ['who' => $byWho, 'step' => $step['name'], 'title' => $doc['title']]));
            $message = t('Disetujui. Dokumen diteruskan ke langkah "{step}".', ['step' => $next['name']]);
        } else {
            $pdo->prepare("UPDATE workflow_instances SET status = 'approved', finished_at = NOW() WHERE id = ?")
                ->execute([$approval['instance_id']]);
            $pdo->prepare("UPDATE documents SET status = 'approved' WHERE id = ?")->execute([$docId]);
            notify($owner, $docId, 'approved', t('Dokumen Anda disetujui: {title}', ['title' => $doc['title']]));
            $message = t('Disetujui. Dokumen kini berstatus Approved.');
        }
    } else {
        $instanceStatus = $decision;                                  // rejected / changes_requested
        $docStatus = $decision === 'rejected' ? 'rejected' : 'draft';  // revisi kembali ke Draft
        $pdo->prepare('UPDATE workflow_instances SET status = ?, finished_at = NOW() WHERE id = ?')
            ->execute([$instanceStatus, $approval['instance_id']]);
        $pdo->prepare('UPDATE documents SET status = ? WHERE id = ?')->execute([$docStatus, $docId]);
        notify($owner, $docId, $decision,
            t($decision === 'rejected' ? 'Dokumen Anda ditolak oleh {who}: {title} - "{comment}"' : '{who} meminta revisi: {title} - "{comment}"',
              ['who' => $byWho, 'title' => $doc['title'], 'comment' => mb_substr($comment, 0, 80)]));
        $message = t($labels[$decision]);
    }

    $pdo->commit();
    audit_log($decision === 'approved' ? 'approve' : ($decision === 'rejected' ? 'reject' : 'request_changes'),
        $docId, ['step' => $step['name'], 'comment' => $comment ?: null]);
    flash('success', $message);
    redirect($back ?? '/document.php?id=' . $docId);
} catch (DomainException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('warning', $ex->getMessage());
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($ex->getMessage());
    flash('danger', APP_DEBUG ? t('Gagal menyimpan keputusan.') . ' ' . $ex->getMessage() : t('Gagal menyimpan keputusan.'));
}
redirect('/tasks.php');