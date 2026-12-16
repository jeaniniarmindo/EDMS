<?php
// public/survey.php - kuesioner System Usability Scale (SUS), diisi 1 kali per user
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/sus.php';
require_login();
sus_require_table();
$user = current_user();

$stmt = db()->prepare('SELECT score, created_at FROM sus_responses WHERE user_id = ?');
$stmt->execute([$user['id']]);
$existing = $stmt->fetch();

$errors = [];
$answers = [];
$comment = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$existing) {
    verify_csrf();

    // Validasi server-side: setiap pertanyaan wajib, nilai bulat 1-5
    foreach (SUS_QUESTIONS as $no => $_) {
        $raw = $_POST['q' . $no] ?? '';
        if (is_string($raw) && preg_match('/^[1-5]$/', $raw)) {
            $answers[$no] = (int) $raw;
        }
    }
    $missing = array_diff(array_keys(SUS_QUESTIONS), array_keys($answers));
    if ($missing) {
        $errors[] = t('Jawab semua pernyataan. Belum dijawab: nomor {list}.', ['list' => implode(', ', $missing)]);
    }
    $comment = trim((string) ($_POST['comment'] ?? ''));
    if (mb_strlen($comment) > 2000) {
        $errors[] = t('Komentar maksimal 2000 karakter.');
    }

    if (!$errors) {
        $score = sus_score($answers);
        try {
            db()->prepare(
                'INSERT INTO sus_responses (user_id, q1, q2, q3, q4, q5, q6, q7, q8, q9, q10, score, comment)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute(array_merge([$user['id']], array_values($answers), [$score, $comment !== '' ? $comment : null]));
            // Bahasa kuesioner dicatat: penting untuk analisis (versi bahasa bisa memengaruhi jawaban)
            audit_log('sus_submit', null, ['score' => $score, 'lang' => current_lang()]);
            flash('success', t('Terima kasih, jawaban kuesioner Anda sudah tersimpan.'));
        } catch (PDOException $ex) {
            // 23000 = user ini sudah pernah mengisi (UNIQUE user_id), misalnya klik dua kali
            if ($ex->getCode() === '23000') {
                flash('info', t('Anda sudah pernah mengisi kuesioner ini.'));
            } else {
                error_log($ex->getMessage());
                flash('danger', APP_DEBUG ? t('Gagal menyimpan:') . ' ' . $ex->getMessage() : t('Gagal menyimpan jawaban. Coba lagi.'));
            }
        }
        redirect('/survey.php');
    }
}

$pageTitle = t('Kuesioner');
require __DIR__ . '/../includes/header.php';
?>
<div class="row justify-content-center">
  <div class="col-lg-9">
    <h1 class="h4 mb-1"><?= e(t('Kuesioner kegunaan sistem (SUS)')) ?></h1>

    <?php if ($existing): ?>
      <?php $info = sus_interpretation((float) $existing['score']); ?>
      <div class="card shadow-sm mt-3">
        <div class="card-body text-center py-5">
          <i class="bi bi-check-circle text-success fs-1"></i>
          <h2 class="h5 mt-2"><?= e(t('Terima kasih atas partisipasi Anda!')) ?></h2>
          <p class="text-muted mb-3"><?= e(t('Anda mengisi kuesioner pada {date}.', ['date' => date('d M Y H:i', strtotime($existing['created_at']))])) ?></p>
          <div class="display-6 fw-semibold"><?= e(number_format((float) $existing['score'], 1, ',', '.')) ?></div>
          <div class="text-muted small"><?= e(t('Skor SUS Anda (0-100)')) ?> · <?= e($info['adjective']) ?></div>
        </div>
      </div>
    <?php else: ?>
      <p class="text-muted">
        <?= e(t('Berikan penilaian Anda terhadap EDMS yang baru saja Anda gunakan. Tidak ada jawaban benar atau salah. Pilih jawaban pertama yang terlintas. Kuesioner hanya bisa diisi satu kali.')) ?>
      </p>

      <?php if ($errors): ?>
        <div class="alert alert-danger">
          <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" class="card shadow-sm">
        <?= csrf_field() ?>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead class="table-light small text-center">
              <tr>
                <th class="text-start"><?= e(t('Pernyataan')) ?></th>
                <?php foreach (SUS_SCALE as $val => $label): ?>
                  <th style="width: 9%"><?= $val ?><div class="fw-normal text-muted"><?= e(t($label)) ?></div></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
            <?php foreach (SUS_QUESTIONS as $no => $question): ?>
              <tr class="<?= $errors && !isset($answers[$no]) ? 'table-danger' : '' ?>">
                <td><span class="fw-semibold"><?= $no ?>.</span> <?= e(t($question)) ?></td>
                <?php foreach (SUS_SCALE as $val => $label): ?>
                  <td class="text-center">
                    <input class="form-check-input" type="radio" name="q<?= $no ?>" value="<?= $val ?>" required
                           aria-label="<?= e(t('Pernyataan')) ?> <?= $no ?>: <?= e(t($label)) ?>"
                           <?= ($answers[$no] ?? null) === $val ? 'checked' : '' ?>>
                  </td>
                <?php endforeach; ?>
              </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="card-body border-top">
          <label class="form-label" for="comment"><?= e(t('Komentar atau saran')) ?> <span class="text-muted small">(<?= e(t('opsional')) ?>)</span></label>
          <textarea class="form-control" id="comment" name="comment" rows="3" maxlength="2000"
                    placeholder="<?= e(t('contoh: Menu pencarian mudah dipakai, tetapi tombol versi baru sulit ditemukan.')) ?>"><?= e($comment) ?></textarea>
          <button class="btn btn-primary mt-3"><i class="bi bi-send"></i> <?= e(t('Kirim jawaban')) ?></button>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
