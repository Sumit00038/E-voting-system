<?php
require_once __DIR__ . '/src/bootstrap.php';
$error = flash_get('error');
$success = flash_get('success');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Forgot Password — E-Voting</title>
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
    input[type=email] { width: 100%; padding: 12px 14px; border: 1.5px solid #e5e7eb; border-radius: 10px;
                        font-size: 16px; margin-bottom: 18px; outline: none; font-family: inherit; }
    input[type=email]:focus { border-color: #1a56db; box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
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
  <h1>Forgot your password?</h1>
  <p class="lead">Enter the email address of your account. We will send a single-use reset link.</p>

  <?php if ($error): ?>
    <div class="msg error" role="alert"><?= icon('alert-circle') ?><span><?= e($error) ?></span></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="msg success" role="status"><?= icon('check-circle') ?><span><?= e($success) ?></span></div>
  <?php endif; ?>

  <form action="api/password_reset_request.php" method="POST">
    <?= csrf_field() ?>
    <label for="email">Email address</label>
    <input type="email" id="email" name="email" required maxlength="190" autocomplete="email" placeholder="you@example.com">
    <button type="submit">Send reset link</button>
  </form>

  <div class="links"><a href="index.php"><?= icon('arrow-left') ?><span>Back to sign in</span></a></div>
</div>
</body>
</html>
