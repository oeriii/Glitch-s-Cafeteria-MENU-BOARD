<?php
require __DIR__ . '/../src/bootstrap.php';

$user = require_role(['student']);
if (!empty($user['student_number'])) redirect('index.php');

$error = null;
if (is_post()) {
    verify_csrf();
    $sn = strtoupper(trim((string) ($_POST['student_number'] ?? '')));
    if (!preg_match('/^[0-9A-Z][0-9A-Z\-]{4,18}[0-9A-Z]$/', $sn)) {
        $error = 'Enter your student number exactly as it appears on your school ID (letters, numbers and dashes).';
    } elseif (empty($_POST['consent'])) {
        $error = 'Please agree to the data privacy notice to continue.';
    } else {
        try {
            q('INSERT INTO student_profiles (user_id, student_number) VALUES (?,?)', [$user['id'], $sn]);
            audit('student.registered', 'user', $user['id'], ['student_number' => mask_student_number($sn)], $user);
            redirect('index.php');
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;
            $error = 'That student number is already registered to another account. Please contact the cafeteria if this is a mistake.';
        }
    }
}
render('head', ['title' => 'Complete registration', 'bodyClass' => '']);
?>
<div class="auth">
  <section class="auth-art">
    <div class="brand"><img src="<?= e(asset('assets/img/logo.svg')) ?>" alt=""><div><b>WHOOW SABAW</b><small>Glitch's Cafeteria · 9F CIIT</small></div></div>
    <h1>One last step, <em><?= e(explode(' ', $user['full_name'])[0]) ?></em>.</h1>
    <p>Your student number is how the counter matches you to your order when you claim it.</p>
    <div class="pattern"></div>
  </section>
  <section class="auth-panel">
    <form class="auth-box" method="post">
      <?= csrf_field() ?>
      <div class="eyebrow">Registration</div>
      <h2>Your student number</h2>
      <p class="muted" style="margin:0 0 20px">Signed in as <b><?= e($user['email']) ?></b></p>
      <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
      <label class="field"><span>Student number</span>
        <input class="input" name="student_number" required maxlength="20" autocomplete="off" placeholder="12-34-5678" value="<?= e($_POST['student_number'] ?? '') ?>" style="font-size:18px;font-weight:700;letter-spacing:.05em">
      </label>
      <label class="check" style="margin-bottom:18px"><input type="checkbox" name="consent" value="1" required>
        <span>I agree that my name, school email and student number are stored only to process cafeteria orders during the pilot, and are deleted after the retention period.</span></label>
      <button class="btn btn-primary btn-lg btn-block">Continue to the cafeteria</button>
      <p class="small muted" style="margin-top:12px">Each student number can be linked to one account only and cannot be changed afterwards.</p>
    </form>
  </section>
</div>
</body></html>
