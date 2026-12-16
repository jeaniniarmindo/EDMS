<?php
// includes/lang.php - pilihan bahasa antarmuka (English, Tetun, Português, Indonesia)
//
// Cara kerja:
// - Teks di kode ditulis dalam Bahasa Indonesia dan dibungkus t(), contoh: t('Simpan perubahan').
// - Terjemahan ada di folder lang/: en.php, tet.php, pt.php. Kuncinya teks Indonesia aslinya.
// - Jika terjemahan tidak ditemukan, teks asli yang tampil (halaman tidak rusak).
// - Bagian yang berubah-ubah memakai {nama}, contoh: t('Dokumen "{title}" berhasil dihapus.', ['title' => $judul]).
// - Bahasa disimpan di session dan cookie "edms_lang" (1 tahun), diganti lewat public/lang.php.

const LANGUAGES = [
    'en'  => ['label' => 'English',   'short' => 'EN',  'html' => 'en'],
    'tet' => ['label' => 'Tetun',     'short' => 'TET', 'html' => 'tet'],
    'pt'  => ['label' => 'Português', 'short' => 'PT',  'html' => 'pt'],
    'id'  => ['label' => 'Indonesia', 'short' => 'ID',  'html' => 'id'],
];
const DEFAULT_LANG = 'en';

function current_lang(): string
{
    static $lang = null;
    if ($lang === null) {
        $lang = $_SESSION['lang'] ?? $_COOKIE['edms_lang'] ?? DEFAULT_LANG;
        if (!isset(LANGUAGES[$lang])) {
            $lang = DEFAULT_LANG;
        }
    }
    return $lang;
}

function set_lang(string $lang): void
{
    if (!isset(LANGUAGES[$lang])) {
        return;
    }
    $_SESSION['lang'] = $lang;
    setcookie('edms_lang', $lang, [
        'expires'  => time() + 365 * 24 * 3600,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
}

/** Kamus bahasa aktif (dimuat sekali). Bahasa Indonesia tidak butuh kamus. */
function lang_dictionary(): array
{
    static $dict = null;
    if ($dict === null) {
        $dict = [];
        $lang = current_lang();
        $file = __DIR__ . '/../lang/' . $lang . '.php';
        if ($lang !== 'id' && is_file($file)) {
            $loaded = require $file;
            $dict = is_array($loaded) ? $loaded : [];
        }
    }
    return $dict;
}

/** Terjemahkan teks. $vars mengganti {nama} di dalam teks. */
function t(string $text, array $vars = []): string
{
    $dict = lang_dictionary();
    $out = isset($dict[$text]) && $dict[$text] !== '' ? $dict[$text] : $text;
    if ($vars) {
        $pairs = [];
        foreach ($vars as $k => $v) {
            $pairs['{' . $k . '}'] = (string) $v;
        }
        $out = strtr($out, $pairs);
    }
    return $out;
}

/** Atribut lang untuk tag <html>. */
function html_lang(): string
{
    return LANGUAGES[current_lang()]['html'];
}

/** URL untuk mengganti bahasa lalu kembali ke halaman saat ini. */
function lang_switch_url(string $lang): string
{
    return BASE_URL . '/lang.php?set=' . urlencode($lang) . '&back=' . urlencode($_SERVER['REQUEST_URI'] ?? '');
}

/** Nama bulan sesuai bahasa aktif (1-12). */
function month_name(int $month, bool $short = false): string
{
    $full = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
             'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $abbr = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return t(($short ? $abbr : $full)[$month - 1] ?? '');
}

/**
 * Tombol pilihan bahasa (dipakai di halaman login dan navbar).
 * $style 'pills' = deretan tombol; 'dropdown' = item menu dropdown.
 */
function lang_switcher(string $style = 'pills'): string
{
    $html = '';
    foreach (LANGUAGES as $code => $info) {
        $active = $code === current_lang();
        if ($style === 'dropdown') {
            $html .= '<li><a class="dropdown-item' . ($active ? ' active' : '') . '" href="' . e(lang_switch_url($code)) . '">'
                . e($info['label']) . '</a></li>';
        } else {
            $html .= '<a class="btn btn-sm ' . ($active ? 'btn-primary' : 'btn-outline-secondary') . '" href="'
                . e(lang_switch_url($code)) . '" hreflang="' . e($info['html']) . '"'
                . ($active ? ' aria-current="true"' : '') . '>' . e($info['label']) . '</a>';
        }
    }
    return $html;
}
