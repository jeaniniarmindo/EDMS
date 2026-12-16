<?php
// includes/functions.php - flash message, akses dokumen, pengaturan upload
require_once __DIR__ . '/auth.php';

define('UPLOAD_DIR', __DIR__ . '/../uploads');
define('MAX_UPLOAD_MB', 20);

require_once __DIR__ . '/extract.php';

// Ekstensi yang diizinkan => MIME yang diterima
const ALLOWED_FILES = [
    'pdf'  => ['application/pdf'],
    'doc'  => ['application/msword'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'xls'  => ['application/vnd.ms-excel'],
    'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'],
    'jpg'  => ['image/jpeg'],
    'jpeg' => ['image/jpeg'],
    'png'  => ['image/png'],
];

const DOC_CATEGORIES = ['General', 'Policy', 'Report', 'Contract', 'Invoice', 'Letter'];
const CONFIDENTIALITY = ['public' => 'Public', 'internal' => 'Internal', 'confidential' => 'Confidential', 'restricted' => 'Restricted'];
const DOC_STATUS = ['draft' => 'Draft', 'in_review' => 'In review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'archived' => 'Archived'];

/* ---------- Flash message (pesan sekali tampil) ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

/* ---------- Hak akses dokumen ---------- */

/**
 * Potongan SQL WHERE agar user hanya melihat dokumen yang boleh ia lihat.
 * Tabel documents harus memakai alias "d".
 */
function document_access_sql(): array
{
    if (has_permission('document.view_all')) {
        return ['1 = 1', []];
    }
    $user = current_user();
    $sql = "(d.owner_id = :acc_uid1
        OR d.confidentiality = 'public'
        OR (d.confidentiality = 'internal' AND d.department_id = :acc_dept1)
        OR (d.confidentiality = 'confidential' AND d.department_id = :acc_dept2 AND :acc_mgr = 1)
        OR EXISTS (SELECT 1 FROM document_shares s WHERE s.document_id = d.id
                   AND (s.user_id = :acc_uid2
                        OR (s.department_id = :acc_dept3 AND d.confidentiality <> 'restricted'))))";
    $dept = $user['department_id'] ?? 0;
    return [$sql, [
        'acc_uid1'  => $user['id'],
        'acc_uid2'  => $user['id'],
        'acc_dept1' => $dept,
        'acc_dept2' => $dept,
        'acc_dept3' => $dept,
        'acc_mgr'   => has_role('Manager') ? 1 : 0,
    ]];
}

// Ambil satu dokumen jika user boleh melihatnya, selain itu null
function find_document_for_user(int $id): ?array
{
    [$accessSql, $params] = document_access_sql();
    $stmt = db()->prepare("SELECT d.* FROM documents d WHERE d.id = :id AND $accessSql");
    $stmt->execute(['id' => $id] + $params);
    return $stmt->fetch() ?: null;
}

/* ---------- Upload ---------- */

/**
 * Validasi dan simpan file upload ke folder uploads/.
 * Mengembalikan data file, atau melempar RuntimeException berisi pesan error.
 */
function store_uploaded_file(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $messages = [
            UPLOAD_ERR_INI_SIZE   => t('Ukuran file melebihi batas server (upload_max_filesize).'),
            UPLOAD_ERR_FORM_SIZE  => t('Ukuran file terlalu besar.'),
            UPLOAD_ERR_PARTIAL    => t('File hanya terupload sebagian. Coba lagi.'),
            UPLOAD_ERR_NO_FILE    => t('Pilih file yang akan diupload.'),
        ];
        throw new RuntimeException($messages[$file['error'] ?? UPLOAD_ERR_NO_FILE] ?? t('Upload gagal.'));
    }
    if ($file['size'] > MAX_UPLOAD_MB * 1024 * 1024) {
        throw new RuntimeException(t('Ukuran file maksimal {mb} MB.', ['mb' => MAX_UPLOAD_MB]));
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset(ALLOWED_FILES[$ext])) {
        throw new RuntimeException(t('Tipe file tidak diizinkan. Gunakan: {types}.', ['types' => implode(', ', array_keys(ALLOWED_FILES))]));
    }

    // Cek isi file sebenarnya, bukan hanya ekstensinya
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!in_array($mime, ALLOWED_FILES[$ext], true)) {
        throw new RuntimeException(t('Isi file tidak sesuai dengan ekstensinya.'));
    }

    // Simpan dengan nama acak: uploads/2026/10/abc123....pdf
    $subdir = date('Y/m');
    $dir = UPLOAD_DIR . '/' . $subdir;
    if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
        throw new RuntimeException(t('Folder uploads tidak bisa dibuat. Periksa izin folder.'));
    }
    $relativePath = $subdir . '/' . bin2hex(random_bytes(16)) . '.' . $ext;

    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $relativePath)) {
        throw new RuntimeException(t('File gagal disimpan.'));
    }

    return [
        'file_path' => $relativePath,
        'file_name' => basename($file['name']),
        'mime_type' => $mime,
        'size_bytes' => (int) $file['size'],
        'checksum_sha256' => hash_file('sha256', UPLOAD_DIR . '/' . $relativePath),
        'ocr_status' => in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) ? 'pending' : 'none',
    ];
}

/* ---------- Format tampilan ---------- */

function format_bytes(int $bytes): string
{
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 1) . ' ' . $units[$i];
}

function status_badge(string $status): string
{
    $colors = ['draft' => 'secondary', 'in_review' => 'warning', 'approved' => 'success', 'rejected' => 'danger', 'archived' => 'dark'];
    return '<span class="badge text-bg-' . ($colors[$status] ?? 'secondary') . '">' . e(t(DOC_STATUS[$status] ?? $status)) . '</span>';
}

function confidentiality_badge(string $level): string
{
    $colors = ['public' => 'info', 'internal' => 'primary', 'confidential' => 'warning', 'restricted' => 'danger'];
    return '<span class="badge text-bg-' . ($colors[$level] ?? 'secondary') . '">' . e(t(CONFIDENTIALITY[$level] ?? $level)) . '</span>';
}


/* ---------- Edit dokumen & versi ---------- */

/**
 * Boleh mengubah dokumen (versi baru, restore, check-out)?
 * Admin: semua. Manager: dokumen departemennya. Staff: dokumen miliknya.
 */
function can_edit_document(array $doc): bool
{
    if (!has_permission('document.edit')) {
        return false;
    }
    $user = current_user();
    return has_permission('document.view_all')
        || (int) $doc['owner_id'] === $user['id']
        || (has_role('Manager') && (int) $doc['department_id'] === (int) $user['department_id']);
}

/**
 * Alasan dokumen tidak bisa diubah saat ini, atau null jika boleh.
 */
function document_edit_block_reason(array $doc): ?string
{
    if (!can_edit_document($doc)) {
        return t('Anda tidak memiliki izin mengubah dokumen ini.');
    }
    if ($doc['status'] === 'in_review') {
        return t('Dokumen sedang direview dan tidak bisa diubah.');
    }
    if ($doc['status'] === 'archived') {
        return t('Dokumen sudah diarsipkan.');
    }
    if ($doc['locked_by'] !== null && (int) $doc['locked_by'] !== current_user()['id']) {
        return t('Dokumen sedang di-check-out oleh user lain.');
    }
    return null;
}

/**
 * Alasan dokumen tidak boleh dihapus, atau null jika boleh.
 * Butuh izin document.delete. Cakupan sama dengan edit:
 * Admin semua dokumen, Manager dokumen departemennya, Staff dokumen miliknya.
 * Staff hanya boleh menghapus dokumen berstatus Draft atau Rejected.
 */
function document_delete_block_reason(array $doc): ?string
{
    $user = current_user();
    $isAdmin = has_permission('document.view_all');
    $isManager = has_role('Manager');
    $inScope = $isAdmin
        || (int) $doc['owner_id'] === $user['id']
        || ($isManager && (int) $doc['department_id'] === (int) $user['department_id']);

    if (!has_permission('document.delete') || !$inScope) {
        return t('Anda tidak memiliki izin menghapus dokumen ini.');
    }
    if ($doc['status'] === 'in_review') {
        return t('Dokumen sedang direview dan tidak bisa dihapus.');
    }
    if ($doc['locked_by'] !== null && (int) $doc['locked_by'] !== $user['id']) {
        return t('Dokumen sedang di-check-out oleh user lain.');
    }
    if (!$isAdmin && !$isManager && !in_array($doc['status'], ['draft', 'rejected'], true)) {
        return t('Staff hanya bisa menghapus dokumen berstatus Draft atau Rejected.');
    }
    return null;
}

/**
 * Tambah versi baru dan jadikan versi aktif. Status kembali ke draft
 * karena isi berubah dan perlu disetujui ulang. Lock milik user dilepas.
 * Teks pencarian (content_text, extract_status) ikut disimpan jika ada di $file,
 * jadi restore otomatis menyalin teks dari versi lama.
 */
function add_document_version(int $documentId, array $file, string $note): int
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT COALESCE(MAX(version_no), 0) + 1 FROM document_versions WHERE document_id = ? FOR UPDATE');
    $stmt->execute([$documentId]);
    $versionNo = (int) $stmt->fetchColumn();

    $extractStatus = $file['extract_status'] ?? 'pending';
    if (!in_array($extractStatus, ['pending', 'done', 'failed', 'unsupported'], true)) {
        $extractStatus = 'pending';
    }

    $pdo->prepare(
        'INSERT INTO document_versions (document_id, version_no, file_path, file_name, mime_type,
                                        size_bytes, checksum_sha256, ocr_text, ocr_status,
                                        content_text, extract_status, change_note, uploaded_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $documentId, $versionNo, $file['file_path'], $file['file_name'], $file['mime_type'],
        $file['size_bytes'], $file['checksum_sha256'], $file['ocr_text'] ?? null,
        $file['ocr_status'] ?? 'none', $file['content_text'] ?? null, $extractStatus,
        mb_substr($note, 0, 255), current_user()['id'],
    ]);
    $versionId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        "UPDATE documents SET current_version_id = ?, status = 'draft', locked_by = NULL, locked_at = NULL
         WHERE id = ?"
    )->execute([$versionId, $documentId]);

    return $versionNo;
}


/* ---------- Notifikasi ---------- */

function notify(array $userIds, ?int $documentId, string $type, string $message): void
{
    $stmt = db()->prepare('INSERT INTO notifications (user_id, document_id, type, message) VALUES (?, ?, ?, ?)');
    foreach (array_unique(array_map('intval', $userIds)) as $uid) {
        $stmt->execute([$uid, $documentId, $type, mb_substr($message, 0, 255)]);
    }
}

function unread_notification_count(): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([current_user()['id']]);
    return (int) $stmt->fetchColumn();
}

/* ---------- Workflow persetujuan ---------- */

/**
 * Siapa saja yang boleh memutuskan satu langkah workflow untuk dokumen ini.
 * - Langkah dengan user tertentu: user itu.
 * - Langkah dengan role: semua user aktif dengan role itu;
 *   khusus Manager, hanya manager dari departemen dokumen.
 * - Pemilik dokumen tidak boleh menyetujui dokumennya sendiri.
 * - Jika tidak ada approver, dialihkan ke Admin.
 */
function step_approver_ids(array $step, array $doc): array
{
    static $cache = [];
    $key = ($step['approver_user_id'] ?? '') . '|' . ($step['approver_role_id'] ?? '') . '|' . $doc['owner_id'] . '|' . $doc['department_id'];
    if (isset($cache[$key])) {
        return $cache[$key];
    }

    if (!empty($step['approver_user_id'])) {
        $stmt = db()->prepare('SELECT id FROM users WHERE id = ? AND is_active = 1');
        $stmt->execute([$step['approver_user_id']]);
    } else {
        $stmt = db()->prepare(
            "SELECT u.id FROM users u
             JOIN role_user ru ON ru.user_id = u.id
             JOIN roles r ON r.id = ru.role_id
             WHERE ru.role_id = ? AND u.is_active = 1
               AND (r.name <> 'Manager' OR u.department_id = ?)"
        );
        $stmt->execute([$step['approver_role_id'], $doc['department_id']]);
    }
    $ids = array_values(array_diff(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), [(int) $doc['owner_id']]));

    if (!$ids) {
        $stmt = db()->prepare(
            "SELECT u.id FROM users u JOIN role_user ru ON ru.user_id = u.id JOIN roles r ON r.id = ru.role_id
             WHERE r.name = 'Admin' AND u.is_active = 1 AND u.id <> ?"
        );
        $stmt->execute([$doc['owner_id']]);
        $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    return $cache[$key] = $ids;
}

function user_can_decide(array $step, array $doc): bool
{
    return has_permission('document.approve')
        && in_array(current_user()['id'], step_approver_ids($step, $doc), true);
}

/**
 * Semua persetujuan yang sedang menunggu keputusan user yang login.
 */
function my_pending_approvals(): array
{
    $rows = db()->query(
        "SELECT a.id AS approval_id, a.due_at, a.instance_id,
                s.id AS step_id, s.name AS step_name, s.step_order, s.approver_role_id, s.approver_user_id,
                d.id AS document_id, d.title, d.doc_number, d.category, d.owner_id, d.department_id,
                wi.started_at, u.name AS owner_name, v.version_no
         FROM approvals a
         JOIN workflow_instances wi ON wi.id = a.instance_id AND wi.status = 'in_progress'
         JOIN workflow_steps s ON s.id = a.step_id
         JOIN documents d ON d.id = wi.document_id
         LEFT JOIN users u ON u.id = d.owner_id
         LEFT JOIN document_versions v ON v.id = wi.version_id
         WHERE a.decision = 'pending'
         ORDER BY a.due_at ASC"
    )->fetchAll();

    return array_values(array_filter($rows, fn($r) => user_can_decide($r, $r)));
}

/**
 * Buat baris approval untuk satu langkah dan beri notifikasi ke approvernya.
 */
function open_approval_step(int $instanceId, array $step, array $doc): void
{
    db()->prepare(
        'INSERT INTO approvals (instance_id, step_id, decision, due_at)
         VALUES (?, ?, \'pending\', DATE_ADD(NOW(), INTERVAL ? DAY))'
    )->execute([$instanceId, $step['id'], (int) $step['due_days']]);

    notify(step_approver_ids($step, $doc), (int) $doc['id'], 'approval_request',
        t('Perlu persetujuan Anda ({step}): {title}', ['step' => $step['name'], 'title' => $doc['title']]));
}


/* ---------- Validasi password ---------- */

// Mengembalikan pesan error, atau null jika password cukup kuat
function password_problem(string $password): ?string
{
    if (mb_strlen($password) < 8) {
        return t('Password minimal 8 karakter.');
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return t('Password harus mengandung huruf dan angka.');
    }
    return null;
}


/* ---------- Folder (struktur pohon) ---------- */

/**
 * Semua folder dalam urutan pohon. Setiap baris mendapat:
 * depth (tingkat), path ("Finance / Invoices"), doc_count, child_count, department_name.
 */
function folder_tree(): array
{
    $rows = db()->query(
        'SELECT f.*, d.name AS department_name,
                (SELECT COUNT(*) FROM documents x WHERE x.folder_id = f.id) AS doc_count,
                (SELECT COUNT(*) FROM folders c WHERE c.parent_id = f.id) AS child_count
         FROM folders f LEFT JOIN departments d ON d.id = f.department_id
         ORDER BY f.name'
    )->fetchAll();

    $byParent = [];
    foreach ($rows as $r) {
        $byParent[(int) ($r['parent_id'] ?? 0)][] = $r;
    }

    $out = [];
    $walk = function (int $parentId, int $depth, string $prefix) use (&$walk, &$out, $byParent): void {
        foreach ($byParent[$parentId] ?? [] as $r) {
            $r['depth'] = $depth;
            $r['path'] = $prefix === '' ? $r['name'] : $prefix . ' / ' . $r['name'];
            $out[] = $r;
            $walk((int) $r['id'], $depth + 1, $r['path']);
        }
    };
    $walk(0, 0, '');
    return $out;
}

/**
 * ID folder beserta semua subfoldernya (untuk filter dan cegah folder berputar).
 */
function folder_with_descendants(int $folderId): array
{
    $children = [];
    foreach (db()->query('SELECT id, parent_id FROM folders')->fetchAll() as $r) {
        $children[(int) ($r['parent_id'] ?? 0)][] = (int) $r['id'];
    }
    $ids = [];
    $stack = [$folderId];
    while ($stack) {
        $id = array_pop($stack);
        if (in_array($id, $ids, true)) {
            continue;
        }
        $ids[] = $id;
        foreach ($children[$id] ?? [] as $c) {
            $stack[] = $c;
        }
    }
    return $ids;
}