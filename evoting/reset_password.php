<?php
require_once __DIR__ . '/src/bootstrap.php';

$error = flash_get('error');
$success = flash_get('success');
$token = (string) ($_GET['token'] ?? ($_POST['token'] ?? ''));
$valid = false;

if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $hash = hash('sha256', $token);
    $stmt = db_query(
        'SELECT id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW() LIMIT 1',
        's',
        [$hash]
    );
    $valid = (bool) $stmt->get_result()->fetch_assoc();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password — E-Voting</title>
  <link rel="stylesheet" href="assets/ui.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4f6fb; color: #0d1117;
           display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 36px 32px;
            width: 100%; max-width: 420px; box-shadow: 0 4px 24px rgba(0,0,0,.06); }
    h1 { font-size: 22px; margin-bottom: 8px; }
    p.lead { font-size: 14px; color: #4b5563; margin-bottom: 22px; line-height: 1.5; }
    label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    input[type=password] { width: 100%; padding: 12px 14px; border: 1.5px solid #e5e7eb; border-radius: 10px;
                           font-size: 16px; margin-bottom: 16px; outline: none; font-family: inherit; }
    input[type=password]:focus { border-color: #1a56db; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
    button { width: 100%; min-height: 46px; padding: 13px; background: #1a56db; color: #fff; border: none; border-radius: 10px;
             font-size: 15px; font-weight: 600; cursor: pointer; font-family: inherit; }
    button:hover { background: #1e40af; }
    .msg { display: flex; align-items: flex-start; gap: 10px; padding: 12px 14px; border-radius: 10px;
           font-size: 14px; line-height: 1.5; margin-bottom: 18px; }
    .msg .icon { margin-top: 2px; }
    .msg.error { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; }
    .msg.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #047857; }
    .links { margin-top: 18px; text-align: center; font-size: 14px; }
    .links a { color: #1a56db; text-decoration: none; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
    .links a:hover { text-decoration: underline; }
    @media (max-width: 420px) { .card { padding: 28px 20px; } }
  </style>
</head>
<body>
<div class="card">
  <h1>Choose a new password</h1>

  <?php if ($error): ?>
    <div class="msg error" role="alert"><?= icon('alert-circle') ?><span><?= e($error) ?></span></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="msg success" role="status"><?= icon('check-circle') ?><span><?= e($success) ?></span></div>
  <?php endif; ?>

  <?php if ($valid): ?>
    <p class="lead">Use at least 8 characters. After saving, all other sessions are signed out.</p>
    <form action="api/password_reset_confirm.php" method="POST">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <label for="password">New password</label>
      <input type="password" id="password" name="password" required minlength="8" maxlength="72" autocomplete="new-password">
      <label for="cpassword">Confirm new password</label>
      <input type="password" id="cpassword" name="cpassword" required minlength="8" maxlength="72" autocomplete="new-password">
      <button type="submit">Save new password</button>
    </form>
  <?php elseif (!$success): ?>
    <div class="msg error" role="alert"><?= icon('alert-circle') ?><span>This reset link is invalid or has expired.</span></div>
    <div class="links"><a href="forgot_password.php">Request a new reset link</a></div>
  <?php endif; ?>

  <div class="links"><a href="index.php"><?= icon('arrow-left') ?><span>Back to sign in</span></a></div>
</div>
</body>
</html>
