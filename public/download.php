<?php
// public/download.php?id=DOC_ID          -> versi terbaru
// public/download.php?id=DOC_ID&v=VER_ID -> versi tertentu
// Tambahkan &inline=1 untuk membuka di browser (preview)
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.view');

$documentId = (int) ($_GET['id'] ?? 0);
$document = find_document_for_user($documentId);

if (!$document) {
    audit_log('access_denied', $documentId ?: null, ['page' => 'download']);
    http_response_code(404);
    die(e(t('Dokumen tidak ditemukan atau Anda tidak memiliki akses.')));
}

$versionId = (int) ($_GET['v'] ?? $document['current_version_id']);
$stmt = db()->prepare('SELECT * FROM document_versions WHERE id = ? AND document_id = ?');
$stmt->execute([$versionId, $documentId]);
$version = $stmt->fetch();

if (!$version) {
    http_response_code(404);
    die(e(t('Versi dokumen tidak ditemukan.')));
}

// Pastikan path tetap di dalam folder uploads
$baseDir = realpath(UPLOAD_DIR);
$path = realpath(UPLOAD_DIR . '/' . $version['file_path']);
if ($path === false || strpos($path, $baseDir . DIRECTORY_SEPARATOR) !== 0 || !is_file($path)) {
    http_response_code(404);
    die(e(t('File tidak ditemukan di server.')));
}

// Deteksi perubahan file di luar sistem
if (!hash_equals($version['checksum_sha256'], hash_file('sha256', $path))) {
    audit_log('checksum_mismatch', $documentId, ['version' => (int) $version['version_no']]);
    http_response_code(409);
    die(e(t('Integritas file gagal diverifikasi. Hubungi administrator.')));
}

$inline = isset($_GET['inline']) && in_array($version['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true);
audit_log($inline ? 'view' : 'download', $documentId, ['version' => (int) $version['version_no']]);

$filename = str_replace(['"', "\r", "\n"], '', $version['file_name']);
header('Content-Type: ' . $version['mime_type']);
header('Content-Length: ' . filesize($path));
header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $filename . '"; filename*=UTF-8\'\'' . rawurlencode($version['file_name']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

while (ob_get_level()) {
    ob_end_clean();
}
readfile($path);
exit;