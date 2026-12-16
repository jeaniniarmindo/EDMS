<?php
// includes/extract.php - ambil teks dari isi file (PDF, DOCX, XLSX, PPTX) untuk pencarian
// Semua fungsi di sini tidak pernah melempar error: kegagalan cukup menjadi status 'failed'.
require_once __DIR__ . '/../config/db.php';

define('EXTRACT_MAX_BYTES', 2 * 1024 * 1024);  // teks maksimal 2 MB per versi
define('EXTRACT_MAX_ENTRY', 50 * 1024 * 1024); // batas ukuran satu file XML di dalam DOCX/XLSX/PPTX (anti zip bomb)

/**
 * Ekstrak teks dari file.
 * Mengembalikan ['status' => 'done'|'failed'|'unsupported', 'text' => string].
 */
function extract_text(string $absPath, string $mime): array
{
    try {
        if (!is_file($absPath) || !is_readable($absPath)) {
            return ['status' => 'failed', 'text' => ''];
        }

        $type = extract_file_type($absPath, $mime);
        switch ($type) {
            case 'docx': $text = extract_docx($absPath); break;
            case 'xlsx': $text = extract_xlsx($absPath); break;
            case 'pptx': $text = extract_pptx($absPath); break;
            case 'pdf':  $text = extract_pdf($absPath); break;
            default:     return ['status' => 'unsupported', 'text' => ''];
        }

        $text = extract_normalize($text);
        return $text === ''
            ? ['status' => 'failed', 'text' => '']
            : ['status' => 'done', 'text' => $text];
    } catch (Throwable $ex) {
        error_log('extract_text gagal (' . basename($absPath) . '): ' . $ex->getMessage());
        return ['status' => 'failed', 'text' => ''];
    }
}

/**
 * Tentukan jenis file dari MIME, atau dari ekstensi jika MIME umum (application/zip).
 */
function extract_file_type(string $absPath, string $mime): string
{
    $byMime = [
        'application/pdf' => 'pdf',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => 'pptx',
    ];
    if (isset($byMime[$mime])) {
        return $byMime[$mime];
    }
    $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
    return in_array($ext, ['pdf', 'docx', 'xlsx', 'pptx'], true) ? $ext : 'other';
}

/* ---------- Office (DOCX, XLSX, PPTX = file ZIP berisi XML) ---------- */

// Baca satu file di dalam ZIP, atau '' jika tidak ada / terlalu besar
function extract_zip_entry(ZipArchive $zip, string $name): string
{
    $stat = $zip->statName($name);
    if ($stat === false || $stat['size'] > EXTRACT_MAX_ENTRY) {
        return '';
    }
    $data = $zip->getFromName($name);
    return $data === false ? '' : $data;
}

// Nama file di dalam ZIP yang cocok dengan pola, diurutkan berdasarkan nomor (slide2 sebelum slide10)
function extract_zip_names(ZipArchive $zip, string $pattern): array
{
    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = $zip->getNameIndex($i);
        if ($name !== false && preg_match($pattern, $name)) {
            $names[] = $name;
        }
    }
    natsort($names);
    return array_values($names);
}

function extract_open_zip(string $absPath): ?ZipArchive
{
    if (!class_exists('ZipArchive')) {
        return null;
    }
    $zip = new ZipArchive();
    return $zip->open($absPath) === true ? $zip : null;
}

// Buang tag XML dan ubah entity (&amp; dan sebagainya) menjadi karakter biasa
function extract_xml_text(string $xml): string
{
    return html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8');
}

function extract_docx(string $absPath): string
{
    $zip = extract_open_zip($absPath);
    if (!$zip) {
        return '';
    }
    $parts = ['word/document.xml'];
    $parts = array_merge($parts, extract_zip_names($zip, '#^word/(header|footer)\d*\.xml$#'));
    $parts[] = 'word/footnotes.xml';
    $parts[] = 'word/endnotes.xml';

    $text = '';
    foreach ($parts as $name) {
        $xml = extract_zip_entry($zip, $name);
        if ($xml !== '') {
            // Spasi antar run (<w:r>) tidak ditambahkan: kata bisa terpecah ke beberapa run
            $xml = str_replace('</w:p>', "\n", $xml);
            $xml = preg_replace('#<w:tab\b[^>]*/>#', "\t", $xml) ?? $xml;
            $xml = preg_replace('#<(w:br|w:cr)\b[^>]*/>#', "\n", $xml) ?? $xml;
            $xml = str_replace(['</w:tc>', '</w:tr>'], ["\t", "\n"], $xml);
            $text .= extract_xml_text($xml) . "\n";
        }
    }
    $zip->close();
    return $text;
}

function extract_xlsx(string $absPath): string
{
    $zip = extract_open_zip($absPath);
    if (!$zip) {
        return '';
    }
    $text = '';
    // Teks sel biasanya disimpan sekali di sharedStrings.xml
    $shared = extract_zip_entry($zip, 'xl/sharedStrings.xml');
    if ($shared !== '') {
        $text .= extract_xml_text(str_replace('</si>', "\n", $shared)) . "\n";
    }
    // Teks "inline" langsung di dalam sheet: <c t="inlineStr"><is><t>...</t></is></c>
    foreach (extract_zip_names($zip, '#^xl/worksheets/sheet\d+\.xml$#') as $name) {
        $xml = extract_zip_entry($zip, $name);
        if ($xml !== '' && preg_match_all('#<is>(.*?)</is>#s', $xml, $m)) {
            foreach ($m[1] as $inline) {
                $text .= extract_xml_text($inline) . "\n";
            }
        }
    }
    $zip->close();
    return $text;
}

function extract_pptx(string $absPath): string
{
    $zip = extract_open_zip($absPath);
    if (!$zip) {
        return '';
    }
    $text = '';
    foreach (extract_zip_names($zip, '#^ppt/slides/slide\d+\.xml$#') as $name) {
        $xml = extract_zip_entry($zip, $name);
        if ($xml !== '') {
            $xml = str_replace('</a:p>', "\n", $xml);
            $xml = preg_replace('#<a:br\b[^>]*/>#', "\n", $xml) ?? $xml;
            $text .= extract_xml_text($xml) . "\n\n";
        }
    }
    $zip->close();
    return $text;
}

/* ---------- PDF ---------- */

function extract_pdf(string $absPath): string
{
    // (a) pdftotext (Poppler) jika dipasang: paling akurat
    if (PDFTOTEXT_PATH !== '' && is_file(PDFTOTEXT_PATH)) {
        $text = extract_pdf_pdftotext($absPath);
        if (trim($text) !== '') {
            return $text;
        }
    }
    // (b) Pembaca PDF bawaan (PHP murni, best effort)
    return extract_pdf_native($absPath);
}

function extract_pdf_pdftotext(string $absPath): string
{
    if (!function_exists('proc_open')) {
        return '';
    }
    // Perintah dalam bentuk array: dijalankan langsung tanpa shell, jadi nama file
    // tidak bisa disalahgunakan untuk menyisipkan perintah lain.
    $cmd = [PDFTOTEXT_PATH, '-enc', 'UTF-8', '-layout', '-q', $absPath, '-'];
    $nullDevice = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', $nullDevice, 'w']], $pipes);
    if (!is_resource($proc)) {
        return '';
    }
    $out = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($proc);
    return $out === false ? '' : $out;
}

/**
 * Pembaca PDF sederhana: dekompres stream (FlateDecode) lalu ambil teks dari
 * operator Tj, TJ, ' dan ". Tidak bisa membaca PDF hasil scan (gambar) atau
 * font khusus tanpa tabel karakter; untuk itu pasang pdftotext atau OCR.
 */
function extract_pdf_native(string $absPath): string
{
    $data = file_get_contents($absPath);
    if ($data === false || !str_starts_with(ltrim(substr($data, 0, 1024)), '%PDF')) {
        return '';
    }
    if (!preg_match_all('#stream(?:\r\n|\n|\r)(.*?)(?:\r\n|\n|\r)?endstream#s', $data, $m)) {
        return '';
    }

    $text = '';
    foreach ($m[1] as $stream) {
        $content = extract_pdf_inflate($stream);
        // Hanya stream berisi objek teks (BT ... ET)
        if ($content === '' || !preg_match('/\bBT\b/', $content)) {
            continue;
        }
        $text .= extract_pdf_content_text($content) . "\n";
        if (strlen($text) > EXTRACT_MAX_BYTES) {
            break;
        }
    }

    // Tolak hasil yang kebanyakan berisi karakter aneh (font tanpa tabel karakter)
    $plain = preg_replace('/\s+/u', '', $text) ?? '';
    $total = mb_strlen($plain);
    if ($total === 0) {
        return '';
    }
    $readable = preg_match_all('/[\p{L}\p{N}\p{P}]/u', $plain);
    return ($readable / $total) < 0.8 ? '' : $text;
}

// Dekompres satu stream; jika tidak terkompresi, kembalikan apa adanya
function extract_pdf_inflate(string $stream): string
{
    $out = @gzuncompress($stream);
    if ($out === false) {
        $out = @gzinflate($stream);
    }
    if ($out === false && strlen($stream) > 2) {
        $out = @gzinflate(substr($stream, 2)); // lewati header zlib 2 byte
    }
    if ($out !== false) {
        return $out;
    }
    // Stream tanpa kompresi: pakai jika isinya teks biasa
    return preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', substr($stream, 0, 2000)) ? '' : $stream;
}

/**
 * Ambil teks dari satu content stream PDF.
 * Posisi vertikal (y) dilacak: baris baru hanya ditulis jika teks pindah ke
 * baris lain, sehingga huruf yang ditulis satu per satu tetap menjadi satu kata.
 */
function extract_pdf_content_text(string $content): string
{
    $num = '-?(?:\d+\.?\d*|\.\d+)';
    $pattern = '/
          (?<str>\((?:\\\\.|[^\\\\)])*\))\s*(?<op1>Tj|\'|")                         # (teks) Tj
        | (?<hex><[0-9A-Fa-f\s]*>)\s*(?<op2>Tj|\'|")                              # <hex> Tj
        | \[(?<arr>(?:\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]*>|[^\]])*)\]\s*TJ     # [ ... ] TJ
        | (?<tm>(?:' . $num . '\s+){4}(?<tmx>' . $num . ')\s+(?<tmy>' . $num . ')\s+Tm)  # posisi absolut
        | (?<td>(?<tdx>' . $num . ')\s+(?<tdy>' . $num . ')\s+T[dD])               # geser posisi
        | (?<bt>\bBT\b)                                                            # awal blok teks
        | (?<tstar>T\*)                                                            # baris berikut
    /x';
    if (!preg_match_all($pattern, $content, $matches, PREG_SET_ORDER)) {
        return '';
    }

    $out = '';
    $lineY = 0.0;    // posisi y baris saat ini
    $lastY = null;   // posisi y teks terakhir yang ditulis
    $write = function (string $s, bool $newLine = false) use (&$out, &$lineY, &$lastY): void {
        if ($newLine || ($lastY !== null && abs($lineY - $lastY) > 1)) {
            $out .= "\n";
        }
        $out .= $s;
        $lastY = $lineY;
    };

    foreach ($matches as $mt) {
        if (($mt['str'] ?? '') !== '') {
            $write(extract_pdf_string($mt['str']), $mt['op1'] !== 'Tj');
        } elseif (($mt['hex'] ?? '') !== '') {
            $write(extract_pdf_hex($mt['hex']), $mt['op2'] !== 'Tj');
        } elseif (($mt['arr'] ?? '') !== '') {
            $write(extract_pdf_tj_array($mt['arr']));
        } elseif (($mt['tm'] ?? '') !== '') {
            $lineY = (float) $mt['tmy'];
        } elseif (($mt['td'] ?? '') !== '') {
            $lineY += (float) $mt['tdy'];
        } elseif (($mt['bt'] ?? '') !== '') {
            $lineY = 0.0;
        } elseif (($mt['tstar'] ?? '') !== '') {
            $lineY -= 1000; // pasti berbeda dari baris sebelumnya
        }
    }
    return $out;
}

// Isi array TJ: [(Hel) -20 (lo) -300 (dunia)] -> angka besar berarti spasi
function extract_pdf_tj_array(string $arr): string
{
    preg_match_all('/\((?:\\\\.|[^\\\\)])*\)|<[0-9A-Fa-f\s]*>|-?[\d.]+/', $arr, $m);
    $out = '';
    foreach ($m[0] as $token) {
        if ($token[0] === '(') {
            $out .= extract_pdf_string($token);
        } elseif ($token[0] === '<') {
            $out .= extract_pdf_hex($token);
        } elseif ((float) $token < -200) {
            $out .= ' ';
        }
    }
    return $out;
}

// String literal PDF "(...)" -> UTF-8
function extract_pdf_string(string $literal): string
{
    $s = substr($literal, 1, -1);
    $s = preg_replace_callback('/\\\\([0-7]{1,3}|.)/s', function ($m) {
        $map = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => '', 'f' => '', '(' => '(', ')' => ')', '\\' => '\\', "\n" => '', "\r" => ''];
        if (ctype_digit($m[1])) {
            return chr(octdec($m[1]) & 0xFF);
        }
        return $map[$m[1]] ?? $m[1];
    }, $s) ?? '';
    return extract_pdf_bytes_to_utf8($s);
}

// String hex PDF "<48656C6C6F>" -> UTF-8
function extract_pdf_hex(string $hex): string
{
    $hex = preg_replace('/[^0-9A-Fa-f]/', '', $hex) ?? '';
    if (strlen($hex) % 2 === 1) {
        $hex .= '0';
    }
    return extract_pdf_bytes_to_utf8((string) hex2bin($hex));
}

function extract_pdf_bytes_to_utf8(string $bytes): string
{
    if (str_starts_with($bytes, "\xFE\xFF")) {
        return mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE');
    }
    return mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
}

/* ---------- Normalisasi ---------- */

/**
 * UTF-8 valid, tanpa karakter kontrol, spasi rapi, dan tidak lebih dari batas ukuran.
 */
function extract_normalize(string $text): string
{
    if (!mb_check_encoding($text, 'UTF-8')) {
        $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8'); // byte rusak diganti "?"
    }
    $text = str_replace(["\r\n", "\r", "\f"], "\n", $text);
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    $text = preg_replace('/[ \t\x{00A0}\x{200B}]+/u', ' ', $text) ?? '';
    $text = preg_replace('/ *\n */', "\n", $text) ?? '';
    $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? '';
    $text = trim($text);

    $max = extract_max_bytes();
    if (strlen($text) > $max) {
        $text = mb_strcut($text, 0, $max, 'UTF-8'); // potong tanpa merusak karakter UTF-8
    }
    return $text;
}

/**
 * Batas ukuran teks: 2 MB, tetapi tidak lebih dari max_allowed_packet MySQL
 * (default XAMPP 1 MB) supaya penyimpanan ke database tidak gagal.
 */
function extract_max_bytes(): int
{
    static $max = null;
    if ($max === null) {
        $max = EXTRACT_MAX_BYTES;
        try {
            $packet = (int) db()->query('SELECT @@max_allowed_packet')->fetchColumn();
            if ($packet > 0) {
                $max = min($max, $packet - 64 * 1024);
            }
        } catch (Throwable $ex) {
            $max = min($max, 900 * 1024);
        }
    }
    return max($max, 64 * 1024);
}

/**
 * Ekstrak file versi yang sudah tersimpan di uploads/ dan kembalikan kolom
 * yang siap disimpan: ['content_text' => ..., 'extract_status' => ...].
 */
function extract_for_version(string $relativePath, string $mime): array
{
    $result = extract_text(UPLOAD_DIR . '/' . $relativePath, $mime);
    return [
        'content_text'   => $result['text'] !== '' ? $result['text'] : null,
        'extract_status' => $result['status'],
    ];
}
