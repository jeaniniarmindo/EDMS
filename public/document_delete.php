<?php
// public/document_delete.php - hapus dokumen beserta semua versi dan file-nya (POST saja)
//
// Yang ikut terhapus otomatis oleh database (ON DELETE CASCADE): versi, tag dokumen,
// share, workflow/persetujuan, notifikasi. Catatan audit TIDAK dihapus, dan judul,
// nomor, serta nama file dicatat di audit 'document_delete' sebagai jejak.
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.delete');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$doc = find_document_for_user($id);
if (!$doc) {
    audit_log('access_denied', $id ?: null, ['page' => 'document_delete']);
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}

$reason = document_delete_block_reason($doc);
if ($reason) {
    audit_log('access_denied', $id, ['page' => 'document_delete', 'reason' => $reason]);
    flash('danger', $reason);
    redirect('/document.php?id=' . $id);
}

$pdo = db();
try {
    $pdo->beginTransaction();

    // Kunci baris dokumen agar tidak berubah selama proses hapus
    $stmt = $pdo->prepare('SELECT * FROM documents WHERE id = ? FOR UPDATE');
    $stmt->execute([$id]);
    $doc = $stmt->fetch();
    if (!$doc || document_delete_block_reason($doc)) {
        throw new RuntimeException(t('Status dokumen berubah. Muat ulang halaman lalu coba lagi.'));
    }

    $stmt = $pdo->prepare('SELECT version_no, file_path, file_name FROM document_versions WHERE document_id = ? ORDER BY version_no');
    $stmt->execute([$id]);
    $versions = $stmt->fetchAll();

    // Lepas referensi versi aktif dulu, baru hapus dokumen (versi ikut terhapus)
    $pdo->prepare('UPDATE documents SET current_version_id = NULL WHERE id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM documents WHERE id = ?')->execute([$id]);

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($ex->getMessage());
    flash('danger', $ex instanceof RuntimeException ? $ex->getMessage()
        : (APP_DEBUG ? t('Gagal menghapus:') . ' ' . $ex->getMessage() : t('Gagal menghapus dokumen. Coba lagi.')));
    redirect('/document.php?id=' . $id);
}

// File fisik dihapus setelah database berhasil. Path dicek agar tetap di dalam folder uploads.
$uploadRoot = realpath(UPLOAD_DIR);
$missing = 0;
foreach ($versions as $v) {
    $path = realpath(UPLOAD_DIR . '/' . $v['file_path']);
    if ($path && $uploadRoot && str_starts_with($path, $uploadRoot . DIRECTORY_SEPARATOR) && is_file($path)) {
        if (!@unlink($path)) {
            $missing++;
        }
    } else {
        $missing++;
    }
}

audit_log('document_delete', $id, [
    'title'        => $doc['title'],
    'doc_number'   => $doc['doc_number'],
    'status'       => $doc['status'],
    'versions'     => count($versions),
    'files'        => array_column($versions, 'file_name'),
    'files_failed' => $missing,
]);

flash('success', t('Dokumen "{title}" berhasil dihapus.', ['title' => $doc['title']]));
redirect('/documents.php');
