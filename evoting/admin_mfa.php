<?php
declare(strict_types=1);
require_once __DIR__ . '/src/bootstrap.php';

$pending = admin_mfa_pending_get();
if (!$pending) {
    flash_set('error', 'Sign in first.');
    redirect_to('index.php');
}

$error = flash_get('error');
$success = flash_get('success');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Second Factor — E-Voting</title>
  <link rel="stylesheet" href="assets/ui.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; }
    body { font-family: 'Outfit', system-ui, sans-serif; background: #f4f6fb; color: #0d1117; margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px; }
    .card { width: 100%; max-width: 420px; background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 32px; }
    h1 { font-size: 24px; margin: 0 0 8px; }
    p { color: #4b5563; font-size: 14px; line-height: 1.6; margin-top: 0; }
    .alert { background: #fef2f2; border: 1px solid #fecaca; color: #b91c1c; padding: 12px 14px; border-radius: 10px; font-size: 14px; margin-bottom: 18px; }
    label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    input[type=text] { width: 100%; padding: 12px 14px; border: 1.5px solid #d1d5db; border-radius: 12px; font: inherit; font-size: 16px; letter-spacing: 1px; }
    input[type=text]:focus { outline: none; border-color: #1a56db; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
    button { width: 100%; margin-top: 18px; min-height: 46px; border: none; border-radius: 12px; background: #1a56db; color: #fff; font: inherit; font-size: 16px; font-weight: 600; cursor: pointer; }
    button:hover { background: #1e40af; }
    .cancel { display: block; text-align: center; margin-top: 14px; font-size: 13px; color: #4b5563; }
  </style>
</head>
<body>
  <main class="card">
    <h1>Second factor required</h1>
    <p>Enter the 6-digit code from your authenticator app, or use one recovery code. Recovery codes work once.</p>
    <?php if ($error): ?>
      <div class="alert" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <?php if ($success): ?>
      <div class="alert" role="status"><?= e($success) ?></div>
    <?php endif; ?>
    <form action="api/admin_mfa_verify.php" method="POST" autocomplete="off">
      <?= csrf_field() ?>
      <label for="mfaCode">Code or recovery code</label>
      <input type="text" id="mfaCode" name="code" required maxlength="32" autocomplete="one-time-code" autofocus>
      <button type="submit">Verify and sign in</button>
    </form>
    <a class="cancel" href="index.php">Cancel</a>
  </main>
</body>
</html>
