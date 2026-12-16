<?php
// public/api/dashboard_activity.php - data grafik aktivitas dokumen di dashboard
//
// Parameter GET:
//   year   = tahun (contoh 2026), default tahun ini
//   month  = 1-12 untuk satu bulan saja, 0 / kosong = setahun penuh
//   format = json (default, untuk grafik React) atau csv (download)
//
// "Upload" = versi pertama dokumen (v1).
// "Update" = versi baru / restore (v2 dst.) dan edit metadata (audit 'document_edit').
// Hanya dokumen yang boleh dilihat user yang dihitung (document_access_sql).
require_once __DIR__ . '/../../includes/functions.php';
require_permission('document.view');

const ACTIVITY_ITEM_LIMIT = 200;

$year = (int) ($_GET['year'] ?? date('Y'));
if ($year < 2000 || $year > 2100) {
    $year = (int) date('Y');
}
$month = (int) ($_GET['month'] ?? 0);
if ($month < 0 || $month > 12) {
    $month = 0;
}
$format = ($_GET['format'] ?? 'json') === 'csv' ? 'csv' : 'json';

// Rentang waktu: setahun, atau satu bulan jika month dipilih
$from = $month ? sprintf('%04d-%02d-01 00:00:00', $year, $month) : sprintf('%04d-01-01 00:00:00', $year);
$to = $month
    ? date('Y-m-d H:i:s', strtotime($from . ' +1 month'))
    : sprintf('%04d-01-01 00:00:00', $year + 1);

/**
 * Subquery gabungan semua aktivitas dalam rentang waktu.
 * Nama parameter harus unik (PDO native prepares tidak boleh memakai nama yang sama 2x).
 */
function activity_union_sql(): string
{
    return "(SELECT v.document_id,
                    CASE WHEN v.version_no = 1 THEN 'upload' ELSE 'update' END AS kind,
                    v.created_at AS at, v.version_no, v.change_note AS note, v.uploaded_by AS user_id
             FROM document_versions v
             WHERE v.created_at >= :from1 AND v.created_at < :to1
             UNION ALL
             SELECT a.document_id, 'update', a.created_at, NULL, 'Edit metadata', a.user_id
             FROM audit_logs a
             WHERE a.action = 'document_edit' AND a.document_id IS NOT NULL
               AND a.created_at >= :from2 AND a.created_at < :to2) x";
}

/** Catatan bawaan sistem diterjemahkan; catatan yang ditulis user tampil apa adanya. */
function activity_note(?string $note): string
{
    return in_array($note, ['Initial upload', 'Edit metadata'], true) ? t($note) : (string) $note;
}

[$accessSql, $accessParams] = document_access_sql();
$rangeParams = ['from1' => $from, 'to1' => $to, 'from2' => $from, 'to2' => $to];

// Daftar aktivitas (dipakai untuk tabel dan CSV)
$itemsSql = 'SELECT x.kind, x.at, x.version_no, x.note, d.id AS document_id, d.title, d.doc_number,
                    d.status, u.name AS user_name
             FROM ' . activity_union_sql() . '
             JOIN documents d ON d.id = x.document_id
             LEFT JOIN users u ON u.id = x.user_id
             WHERE ' . $accessSql . '
             ORDER BY x.at DESC';

if ($format === 'csv') {
    $stmt = db()->prepare($itemsSql);
    $stmt->execute($rangeParams + $accessParams);

    audit_log('activity_export', null, ['year' => $year, 'month' => $month]);

    $filename = 'aktivitas-dokumen-' . $year . ($month ? '-' . sprintf('%02d', $month) : '') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8 dengan benar
    fputcsv($out, array_map('t', ['Waktu', 'Tahun', 'Bulan', 'Jenis', 'ID dokumen', 'Nomor', 'Judul', 'Versi', 'Catatan', 'Oleh', 'Status dokumen']));
    while ($r = $stmt->fetch()) {
        $ts = strtotime($r['at']);
        fputcsv($out, [
            date('Y-m-d H:i:s', $ts),
            date('Y', $ts),
            month_name((int) date('n', $ts), true),
            $r['kind'] === 'upload' ? t('Upload') : t('Update'),
            $r['document_id'],
            $r['doc_number'] ?? '',
            $r['title'],
            $r['version_no'] !== null ? 'v' . $r['version_no'] : '',
            activity_note($r['note']),
            $r['user_name'] ?? '',
            t(DOC_STATUS[$r['status']] ?? $r['status']),
        ]);
    }
    fclose($out);
    exit;
}

// Jumlah per bulan untuk grafik: selalu setahun penuh, tidak terpengaruh filter bulan
$yearParams = [
    'from1' => sprintf('%04d-01-01 00:00:00', $year), 'to1' => sprintf('%04d-01-01 00:00:00', $year + 1),
    'from2' => sprintf('%04d-01-01 00:00:00', $year), 'to2' => sprintf('%04d-01-01 00:00:00', $year + 1),
];
$stmt = db()->prepare(
    'SELECT MONTH(x.at) AS m, x.kind, COUNT(*) AS total
     FROM ' . activity_union_sql() . '
     JOIN documents d ON d.id = x.document_id
     WHERE ' . $accessSql . '
     GROUP BY MONTH(x.at), x.kind'
);
$stmt->execute($yearParams + $accessParams);
$months = [];
for ($m = 1; $m <= 12; $m++) {
    $months[$m] = ['month' => $m, 'label' => month_name($m, true), 'upload' => 0, 'update' => 0];
}
foreach ($stmt->fetchAll() as $r) {
    $months[(int) $r['m']][$r['kind']] = (int) $r['total'];
}

// Tahun yang punya aktivitas (untuk pilihan tahun), selalu termasuk tahun ini
$stmt = db()->prepare(
    "SELECT DISTINCT YEAR(v.created_at) AS y
     FROM document_versions v JOIN documents d ON d.id = v.document_id
     WHERE $accessSql ORDER BY y DESC"
);
$stmt->execute($accessParams);
$years = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
foreach ([(int) date('Y'), $year] as $y) {
    if (!in_array($y, $years, true)) {
        $years[] = $y;
    }
}
rsort($years);

// Daftar aktivitas: dibatasi agar respons tetap ringan; CSV berisi semuanya
$stmt = db()->prepare($itemsSql . ' LIMIT ' . (ACTIVITY_ITEM_LIMIT + 1));
$stmt->execute($rangeParams + $accessParams);
$rows = $stmt->fetchAll();
$truncated = count($rows) > ACTIVITY_ITEM_LIMIT;
$items = [];
foreach (array_slice($rows, 0, ACTIVITY_ITEM_LIMIT) as $r) {
    $items[] = [
        'kind'        => $r['kind'],
        'at'          => date('d M Y H:i', strtotime($r['at'])),
        'document_id' => (int) $r['document_id'],
        'title'       => $r['title'],
        'doc_number'  => $r['doc_number'],
        'version'     => $r['version_no'] !== null ? (int) $r['version_no'] : null,
        'note'        => activity_note($r['note']),
        'user'        => $r['user_name'],
    ];
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode([
    'year'      => $year,
    'month'     => $month,
    'years'     => $years,
    'months'    => array_values($months),
    'items'     => $items,
    'truncated' => $truncated,
], JSON_UNESCAPED_UNICODE);
