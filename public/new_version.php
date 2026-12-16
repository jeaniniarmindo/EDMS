<?php
// public/new_version.php - proses upload versi baru (POST dari document.php)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.edit');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/documents.php');
}
verify_csrf();

$id = (int) ($_POST['id'] ?? 0);
$note = trim($_POST['change_note'] ?? '');
$doc = find_document_for_user($id);
if (!$doc) {
    flash('danger', t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.'));
    redirect('/documents.php');
}
if ($reason = document_edit_block_reason($doc)) {
    flash('warning', $reason);
    redirect('/document.php?id=' . $id);
}
if ($note === '') {
    flash('danger', t('Catatan perubahan wajib diisi.'));
    redirect('/document.php?id=' . $id);
}

try {
    $stored = store_uploaded_file($_FILES['file'] ?? []);
    // Teks isi file untuk pencarian; jika gagal, upload tetap jalan (status 'failed')
    $stored += extract_for_version($stored['file_path'], $stored['mime_type']);
} catch (RuntimeException $ex) {
    flash('danger', $ex->getMessage());
    redirect('/document.php?id=' . $id);
}

$pdo = db();
try {
    $pdo->beginTransaction();
    $versionNo = add_document_version($id, $stored, $note);
    $pdo->commit();
    audit_log('new_version', $id, ['version' => $versionNo, 'file' => $stored['file_name']]);
    flash('success', t('Versi {n} berhasil diupload.', ['n' => $versionNo]));
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink(UPLOAD_DIR . '/' . $stored['file_path']);
    error_log($ex->getMessage());
    flash('danger', APP_DEBUG ? t('Gagal menyimpan:') . ' ' . $ex->getMessage() : t('Gagal menyimpan versi baru.'));
}
redirect('/document.php?id=' . $id);