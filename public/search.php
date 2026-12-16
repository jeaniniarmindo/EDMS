<?php
// public/search.php - pencarian full-text: judul, nomor, deskripsi, tag, dan isi file
require_once __DIR__ . '/../includes/functions.php';
require_permission('document.view');

const SEARCH_PER_PAGE = 20;
const SEARCH_MAX_WORDS = 8;
const SEARCH_FILE_TYPES = [
    'pdf'    => ['label' => 'PDF', 'ext' => ['pdf']],
    'docx'   => ['label' => 'Word (DOCX)', 'ext' => ['docx']],
    'xlsx'   => ['label' => 'Excel (XLSX)', 'ext' => ['xlsx']],
    'pptx'   => ['label' => 'PowerPoint (PPTX)', 'ext' => ['pptx']],
    'gambar' => ['label' => 'Gambar (JPG/PNG)', 'ext' => ['jpg', 'jpeg', 'png']],
];
// Stopword bawaan InnoDB: tidak masuk index FULLTEXT, jadi dicari dengan LIKE
const SEARCH_STOPWORDS = ['a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from',
    'how', 'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what',
    'when', 'where', 'who', 'will', 'with', 'und', 'www'];

/* ---------- Helper ---------- */

/**
 * Pecah kata kunci menjadi [kata FULLTEXT, kata LIKE].
 * Operator boolean dan tanda baca dibuang; kata 1 huruf diabaikan.
 */
function search_terms(string $q): array
{
    $q = str_replace(['+', '-', '<', '>', '(', ')', '~', '*', '"', '@'], ' ', mb_strtolower($q));
    $words = preg_split('/[^\p{L}\p{N}_]+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $words = array_slice(array_values(array_unique($words)), 0, SEARCH_MAX_WORDS);

    $ft = [];
    $like = [];
    foreach ($words as $w) {
        $len = mb_strlen($w);
        if ($len < 2) {
            continue;
        }
        if ($len < 3 || in_array($w, SEARCH_STOPWORDS, true)) {
            $like[] = $w;
        } else {
            $ft[] = $w;
        }
    }
    return [$ft, $like];
}

// Tambah parameter ke $params dan kembalikan placeholder-nya (:p0, :p1, ...)
function search_param(array &$params, $value): string
{
    $name = 'p' . count($params);
    $params[$name] = $value;
    return ':' . $name;
}

// Escape % dan _ supaya dicari sebagai huruf biasa di LIKE
function search_like_escape(string $s): string
{
    return addcslashes($s, '\\%_');
}

/**
 * Pola regex untuk menemukan kata di teks (tanpa beda huruf besar/kecil, aman UTF-8).
 * Kata FULLTEXT dicocokkan di awal kata (seperti "kata*"), kata LIKE di mana saja.
 */
function search_regex_alternation(array $ft, array $like): string
{
    $parts = [];
    foreach ($ft as $w) {
        $parts[mb_strlen($w) . $w] = '(?<![\p{L}\p{N}])' . preg_quote($w, '/');
    }
    foreach ($like as $w) {
        $parts[mb_strlen($w) . $w] = preg_quote($w, '/');
    }
    krsort($parts, SORT_NATURAL); // kata yang lebih panjang dicoba lebih dulu
    return implode('|', $parts);
}

function search_text_matches(?string $text, string $alt): bool
{
    return $alt !== '' && $text !== null && $text !== '' && preg_match('/' . $alt . '/iu', $text) === 1;
}

/**
 * Potongan ±200 karakter di sekitar kata pertama yang ditemukan, atau null.
 */
function search_snippet(?string $text, string $alt, int $length = 200): ?string
{
    if ($alt === '' || $text === null || $text === ''
        || !preg_match('/' . $alt . '/iu', $text, $m, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $pos = mb_strlen(substr($text, 0, $m[0][1]));   // posisi byte -> posisi karakter
    $start = max(0, $pos - (int) ($length * 0.4));
    $excerpt = mb_substr($text, $start, $length);
    $excerpt = trim(preg_replace('/\s+/u', ' ', $excerpt) ?? $excerpt);
    return ($start > 0 ? '… ' : '') . $excerpt . ($start + $length < mb_strlen($text) ? ' …' : '');
}

/**
 * Escape teks dengan e() TERLEBIH DAHULU, baru tambahkan <mark> (aman dari XSS).
 * Entity HTML (&amp; &quot; &#039; ...) dilewati supaya tidak rusak.
 */
function search_highlight(string $text, string $alt): string
{
    $html = e($text);
    if ($alt === '') {
        return $html;
    }
    return preg_replace('/&(?:#\d+|[a-z]+);(*SKIP)(*FAIL)|(?:' . $alt . ')/iu', '<mark>$0</mark>', $html) ?? $html;
}

// URL halaman lain dengan filter yang sama
function search_page_url(int $p): string
{
    $query = $_GET;
    $query['page'] = $p;
    return BASE_URL . '/search.php?' . http_build_query($query);
}

/* ---------- Input ---------- */

$q = trim(mb_substr((string) ($_GET['q'] ?? ''), 0, 200));
$folderId = (int) ($_GET['folder_id'] ?? 0);
$category = (string) ($_GET['category'] ?? '');
$status = (string) ($_GET['status'] ?? '');
$type = (string) ($_GET['type'] ?? '');
$from = (string) ($_GET['from'] ?? '');
$to = (string) ($_GET['to'] ?? '');
$allVersions = !empty($_GET['all_versions']);
$page = max(1, (int) ($_GET['page'] ?? 1));

$from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) ? $from : '';
$to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) ? $to : '';
$category = in_array($category, DOC_CATEGORIES, true) ? $category : '';
$status = isset(DOC_STATUS[$status]) ? $status : '';
$type = isset(SEARCH_FILE_TYPES[$type]) ? $type : '';

[$ftWords, $likeWords] = search_terms($q);
$hasWords = $ftWords || $likeWords;
$hasFilter = $folderId > 0 || $category !== '' || $status !== '' || $type !== '' || $from !== '' || $to !== '';
$alt = search_regex_alternation($ftWords, $likeWords);

$notice = null;
if ($q !== '' && !$hasWords) {
    $notice = t('Kata kunci terlalu pendek. Gunakan kata minimal 2 huruf.');
}

/* ---------- Query ---------- */

$results = [];
$total = 0;
$pages = 1;
$elapsedMs = 0.0;
$searchError = null;
$searched = $hasWords || $hasFilter;

if ($searched) {
    [$accessSql, $params] = document_access_sql();  // WAJIB: hanya dokumen yang boleh dilihat
    $where = [$accessSql];

    // Versi yang ikut dicari: hanya versi aktif, atau semua versi
    $scope = $allVersions ? '' : ' AND vx.id = d.current_version_id';

    // Setiap kata wajib ada, boleh di judul/nomor/deskripsi, isi file, OCR, atau tag
    foreach ($ftWords as $w) {
        $where[] = '(MATCH(d.title, d.doc_number, d.description) AGAINST (' . search_param($params, '+' . $w . '*') . ' IN BOOLEAN MODE)
            OR EXISTS (SELECT 1 FROM document_versions vx WHERE vx.document_id = d.id' . $scope . '
                       AND (MATCH(vx.content_text) AGAINST (' . search_param($params, '+' . $w . '*') . ' IN BOOLEAN MODE)
                            OR MATCH(vx.ocr_text) AGAINST (' . search_param($params, '+' . $w . '*') . ' IN BOOLEAN MODE)))
            OR EXISTS (SELECT 1 FROM document_tag dt JOIN tags t ON t.id = dt.tag_id
                       WHERE dt.document_id = d.id AND t.name LIKE ' . search_param($params, search_like_escape($w) . '%') . '))';
    }
    // Kata pendek / stopword: tidak ada di index FULLTEXT, jadi pakai LIKE
    foreach ($likeWords as $w) {
        $like = '%' . search_like_escape($w) . '%';
        $where[] = '(d.title LIKE ' . search_param($params, $like) . '
            OR d.doc_number LIKE ' . search_param($params, $like) . '
            OR d.description LIKE ' . search_param($params, $like) . '
            OR EXISTS (SELECT 1 FROM document_versions vx WHERE vx.document_id = d.id' . $scope . '
                       AND (vx.content_text LIKE ' . search_param($params, $like) . '
                            OR vx.ocr_text LIKE ' . search_param($params, $like) . '))
            OR EXISTS (SELECT 1 FROM document_tag dt JOIN tags t ON t.id = dt.tag_id
                       WHERE dt.document_id = d.id AND t.name LIKE ' . search_param($params, $like) . '))';
    }

    if ($folderId > 0) {
        // Termasuk dokumen di dalam subfolder
        $ph = [];
        foreach (folder_with_descendants($folderId) as $fid) {
            $ph[] = search_param($params, $fid);
        }
        $where[] = 'd.folder_id IN (' . implode(', ', $ph) . ')';
    }
    if ($category !== '') {
        $where[] = 'd.category = ' . search_param($params, $category);
    }
    if ($status !== '') {
        $where[] = 'd.status = ' . search_param($params, $status);
    }
    if ($type !== '') {
        $ph = [];
        foreach (SEARCH_FILE_TYPES[$type]['ext'] as $ext) {
            $ph[] = search_param($params, $ext);
        }
        $where[] = "LOWER(SUBSTRING_INDEX(cv.file_name, '.', -1)) IN (" . implode(', ', $ph) . ')';
    }
    if ($from !== '') {
        $where[] = 'd.updated_at >= ' . search_param($params, $from . ' 00:00:00');
    }
    if ($to !== '') {
        $where[] = 'd.updated_at <= ' . search_param($params, $to . ' 23:59:59');
    }
    $whereSql = implode("\n AND ", $where);

    // Skor relevansi (parameter terpisah, karena query COUNT tidak memakainya)
    $scoreParams = $params;
    $scoreSql = '0';
    if ($ftWords) {
        $any = implode(' ', array_map(fn($w) => $w . '*', $ftWords)); // tanpa "+" agar setiap kata menambah skor
        $scoreSql = '3 * MATCH(d.title, d.doc_number, d.description) AGAINST (' . search_param($scoreParams, $any) . ' IN BOOLEAN MODE)
            + COALESCE((SELECT MAX(MATCH(vx.content_text) AGAINST (' . search_param($scoreParams, $any) . ' IN BOOLEAN MODE)
                                 + MATCH(vx.ocr_text) AGAINST (' . search_param($scoreParams, $any) . ' IN BOOLEAN MODE))
                        FROM document_versions vx WHERE vx.document_id = d.id' . $scope . '), 0)';
    }
    if ($hasWords) {
        $tagLikes = [];
        foreach ($ftWords as $w) {
            $tagLikes[] = 't.name LIKE ' . search_param($scoreParams, search_like_escape($w) . '%');
        }
        foreach ($likeWords as $w) {
            $tagLikes[] = 't.name LIKE ' . search_param($scoreParams, '%' . search_like_escape($w) . '%');
        }
        $scoreSql .= ' + 2 * (SELECT COUNT(*) FROM document_tag dt JOIN tags t ON t.id = dt.tag_id
                              WHERE dt.document_id = d.id AND (' . implode(' OR ', $tagLikes) . '))';
    }

    $baseSql = "FROM documents d
                LEFT JOIN document_versions cv ON cv.id = d.current_version_id
                LEFT JOIN users u ON u.id = d.owner_id
                WHERE $whereSql";

    try {
        $t0 = microtime(true);
        $stmt = db()->prepare("SELECT COUNT(*) $baseSql");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $pages = max(1, (int) ceil($total / SEARCH_PER_PAGE));
        $page = min($page, $pages);
        $offset = ($page - 1) * SEARCH_PER_PAGE;

        $stmt = db()->prepare(
            "SELECT d.id, d.title, d.doc_number, d.description, d.folder_id, d.category, d.status,
                    d.confidentiality, d.updated_at, d.current_version_id,
                    cv.version_no, cv.file_name, u.name AS owner_name,
                    (SELECT GROUP_CONCAT(t.name ORDER BY t.name SEPARATOR ', ')
                     FROM document_tag dt JOIN tags t ON t.id = dt.tag_id WHERE dt.document_id = d.id) AS tag_names,
                    ($scoreSql) AS score
             $baseSql
             ORDER BY score DESC, d.updated_at DESC
             LIMIT " . SEARCH_PER_PAGE . " OFFSET $offset"
        );
        $stmt->execute($scoreParams);
        $results = $stmt->fetchAll();
        $elapsedMs = (microtime(true) - $t0) * 1000;
    } catch (PDOException $ex) {
        error_log('search: ' . $ex->getMessage());
        $searchError = APP_DEBUG
            ? t('Pencarian gagal:') . ' ' . $ex->getMessage() . ' (database/migrations/2026_12_fulltext_search.sql?)'
            : t('Pencarian sedang bermasalah. Silakan coba lagi nanti.');
        $results = [];
        $total = 0;
    }

    // Cocok di mana, dan potongan teks dari isi dokumen
    if ($results && $hasWords) {
        $vStmt = db()->prepare(
            'SELECT id, version_no, content_text, ocr_text FROM document_versions
             WHERE document_id = ?' . ($allVersions ? '' : ' AND id = ?') . '
             ORDER BY (id = ?) DESC, version_no DESC'
        );
        foreach ($results as &$r) {
            $r['matched'] = [];
            if (search_text_matches($r['title'], $alt)) {
                $r['matched'][] = t('judul');
            }
            if (search_text_matches($r['doc_number'], $alt)) {
                $r['matched'][] = t('nomor');
            }
            if (search_text_matches($r['description'], $alt)) {
                $r['matched'][] = t('deskripsi');
            }
            if (search_text_matches($r['tag_names'], $alt)) {
                $r['matched'][] = t('tag');
            }

            $r['snippet'] = null;
            $vStmt->execute($allVersions
                ? [$r['id'], $r['current_version_id']]
                : [$r['id'], $r['current_version_id'], $r['current_version_id']]);
            while ($v = $vStmt->fetch()) {
                $old = (int) $v['id'] !== (int) $r['current_version_id'] ? ' (v' . (int) $v['version_no'] . ')' : '';
                if ($snip = search_snippet($v['content_text'], $alt)) {
                    $r['snippet'] = $snip;
                    $r['matched'][] = t('isi dokumen') . $old;
                    break;
                }
                if ($snip = search_snippet($v['ocr_text'], $alt)) {
                    $r['snippet'] = $snip;
                    $r['matched'][] = t('isi dokumen (OCR)') . $old;
                    break;
                }
            }
            $vStmt->closeCursor();

            // Tidak ada di isi file: tampilkan potongan deskripsi
            if ($r['snippet'] === null && $r['description']) {
                $r['snippet'] = search_snippet($r['description'], $alt) ?? mb_strimwidth($r['description'], 0, 200, ' …');
            }
        }
        unset($r);
    }

    if ($q !== '' && $page === 1 && $searchError === null) {
        audit_log('search', null, ['q' => $q, 'results' => $total]);
    }
}

$folders = folder_tree();
$folderPaths = array_column($folders, 'path', 'id');

$pageTitle = t('Cari');
require __DIR__ . '/../includes/header.php';
?>
<h1 class="h4 mb-3"><?= e(t('Pencarian dokumen')) ?></h1>

<form class="card shadow-sm mb-3" method="get">
  <div class="card-body">
    <div class="row g-2">
      <div class="col-md-9">
        <input class="form-control form-control-lg" name="q" value="<?= e($q) ?>" maxlength="200" autofocus
               placeholder="<?= e(t('Cari di judul, nomor, deskripsi, tag, dan isi file')) ?>">
      </div>
      <div class="col-md-3 d-grid">
        <button class="btn btn-primary btn-lg"><i class="bi bi-search"></i> <?= e(t('Cari')) ?></button>
      </div>
    </div>
    <div class="row g-2 mt-1">
      <div class="col-md-3">
        <label class="form-label small text-muted mb-0" for="folder_id"><?= e(t('Folder')) ?></label>
        <select class="form-select form-select-sm" id="folder_id" name="folder_id">
          <option value=""><?= e(t('Semua folder')) ?></option>
          <?php foreach ($folders as $f): ?>
            <option value="<?= (int) $f['id'] ?>" <?= (int) $f['id'] === $folderId ? 'selected' : '' ?>><?= e($f['path']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-0" for="category"><?= e(t('Kategori')) ?></label>
        <select class="form-select form-select-sm" id="category" name="category">
          <option value=""><?= e(t('Semua')) ?></option>
          <?php foreach (DOC_CATEGORIES as $c): ?>
            <option value="<?= e($c) ?>" <?= $c === $category ? 'selected' : '' ?>><?= e(t($c)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-0" for="status"><?= e(t('Status')) ?></label>
        <select class="form-select form-select-sm" id="status" name="status">
          <option value=""><?= e(t('Semua')) ?></option>
          <?php foreach (DOC_STATUS as $val => $label): ?>
            <option value="<?= e($val) ?>" <?= $val === $status ? 'selected' : '' ?>><?= e(t($label)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small text-muted mb-0" for="type"><?= e(t('Tipe file')) ?></label>
        <select class="form-select form-select-sm" id="type" name="type">
          <option value=""><?= e(t('Semua')) ?></option>
          <?php foreach (SEARCH_FILE_TYPES as $val => $t): ?>
            <option value="<?= e($val) ?>" <?= $val === $type ? 'selected' : '' ?>><?= e(t($t['label'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-auto">
        <label class="form-label small text-muted mb-0" for="from"><?= e(t('Diperbarui dari')) ?></label>
        <input type="date" class="form-control form-control-sm" id="from" name="from" value="<?= e($from) ?>">
      </div>
      <div class="col-6 col-md-auto">
        <label class="form-label small text-muted mb-0" for="to"><?= e(t('sampai')) ?></label>
        <input type="date" class="form-control form-control-sm" id="to" name="to" value="<?= e($to) ?>">
      </div>
    </div>
    <div class="d-flex flex-wrap justify-content-between align-items-center mt-2">
      <div class="form-check">
        <input class="form-check-input" type="checkbox" id="all_versions" name="all_versions" value="1" <?= $allVersions ? 'checked' : '' ?>>
        <label class="form-check-label small" for="all_versions"><?= e(t('Cari juga di versi lama')) ?></label>
      </div>
      <a class="small" href="<?= BASE_URL ?>/search.php"><?= e(t('Reset filter')) ?></a>
    </div>
  </div>
</form>

<?php if ($notice): ?>
  <div class="alert alert-warning py-2"><?= e($notice) ?></div>
<?php endif; ?>
<?php if ($searchError): ?>
  <div class="alert alert-danger"><?= e($searchError) ?></div>
<?php endif; ?>

<?php if (!$searched): ?>
  <div class="text-center text-muted py-5">
    <i class="bi bi-search fs-1"></i>
    <p class="mt-2 mb-0"><?= e(t('Ketik kata kunci atau pilih filter untuk mulai mencari.')) ?></p>
    <p class="small"><?= e(t('Contoh: laporan keuangan, kontrak 2026, atau nomor dokumen.')) ?></p>
  </div>
<?php elseif (!$searchError): ?>
  <p class="text-muted small mb-2">
    <?= e(t('{n} dokumen ditemukan', ['n' => number_format($total, 0, ',', '.')])) ?>
    <span class="text-body-tertiary">(<?= number_format($elapsedMs, 0, ',', '.') ?> ms)</span>
  </p>

  <?php if (!$results): ?>
    <div class="card shadow-sm">
      <div class="card-body text-center py-5">
        <i class="bi bi-emoji-neutral fs-1 text-muted"></i>
        <p class="fw-semibold mt-2 mb-1"><?= e(t('Tidak ada dokumen yang cocok.')) ?></p>
        <ul class="list-unstyled small text-muted mb-0">
          <li><?= e(t('Periksa ejaan kata kunci.')) ?></li>
          <li><?= e(t('Gunakan kata yang lebih sedikit atau lebih umum. Semua kata harus ada di dokumen.')) ?></li>
          <?php if ($hasFilter): ?><li><?= e(t('Kurangi filter (folder, kategori, status, tipe file, tanggal).')) ?></li><?php endif; ?>
          <?php if (!$allVersions && $hasWords): ?><li><?= e(t('Centang "Cari juga di versi lama".')) ?></li><?php endif; ?>
        </ul>
      </div>
    </div>
  <?php endif; ?>

  <div class="list-group shadow-sm">
    <?php foreach ($results as $r): ?>
      <div class="list-group-item py-3">
        <div class="d-flex flex-wrap justify-content-between gap-2">
          <a class="fw-semibold text-decoration-none fs-6" href="<?= BASE_URL ?>/document.php?id=<?= (int) $r['id'] ?>"><?= search_highlight($r['title'], $alt) ?></a>
          <div class="d-flex gap-1 align-items-start"><?= status_badge($r['status']) ?> <?= confidentiality_badge($r['confidentiality']) ?></div>
        </div>
        <div class="small text-muted">
          <i class="bi bi-folder"></i> <?= e($folderPaths[$r['folder_id']] ?? '-') ?>
          <?php if ($r['doc_number']): ?> · <?= search_highlight($r['doc_number'], $alt) ?><?php endif; ?>
          <?php if ($r['file_name']): ?> · <i class="bi bi-file-earmark"></i> <?= e($r['file_name']) ?> (v<?= (int) $r['version_no'] ?>)<?php endif; ?>
          · <?= e($r['owner_name'] ?? '-') ?>
          · <?= e(date('d M Y H:i', strtotime($r['updated_at']))) ?>
        </div>
        <?php if (!empty($r['snippet'])): ?>
          <div class="small mt-2 text-break"><?= search_highlight($r['snippet'], $alt) ?></div>
        <?php endif; ?>
        <?php if (!empty($r['matched'])): ?>
          <div class="small mt-1 text-success"><i class="bi bi-check2"></i> <?= e(t('Cocok di')) ?>: <?= e(implode(' / ', array_unique($r['matched']))) ?></div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($pages > 1): ?>
  <nav class="mt-3">
    <ul class="pagination justify-content-center flex-wrap">
      <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(search_page_url(max(1, $page - 1))) ?>">&laquo;</a></li>
      <?php for ($p = max(1, $page - 3); $p <= min($pages, $page + 3); $p++): ?>
        <li class="page-item <?= $p === $page ? 'active' : '' ?>"><a class="page-link" href="<?= e(search_page_url($p)) ?>"><?= $p ?></a></li>
      <?php endfor; ?>
      <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= e(search_page_url(min($pages, $page + 1))) ?>">&raquo;</a></li>
    </ul>
  </nav>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
