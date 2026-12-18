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
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; background: #f4f6fb; color: #0d1117;
           display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 24px; }
    .card { background: #fff; border: 1px solid #e5e7eb; border-radius: 16px; padding: 36px 32px;
            width: 100%; max-width: 420px; box-shadow: 0 4px 24px rgba(0,0,0,.06); }
    h1 { font-size: 22px; margin-bottom: 8px; }
    p.lead { font-size: 14px; color: #6b7280; margin-bottom: 22px; }
    label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    input[type=email] { width: 100%; padding: 12px 14px; border: 1.5px solid #e5e7eb; border-radius: 10px;
                        font-size: 15px; margin-bottom: 18px; outline: none; }
    input[type=email]:focus { border-color: #1a56db; }
    button { width: 100%; padding: 13px; background: #1a56db; color: #fff; border: none; border-radius: 10px;
             font-size: 15px; font-weight: 600; cursor: pointer; }
    button:hover { background: #1e40af; }
    .msg { padding: 12px 14px; border-radius: 10px; font-size: 14px; margin-bottom: 18px; }
    .msg.error { background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; }
    .msg.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: #059669; }
    .links { margin-top: 18px; text-align: center; font-size: 14px; }
    .links a { color: #1a56db; text-decoration: none; font-weight: 600; }
  </style>
</head>
<body>
<div class="card">
  <h1>Forgot your password?</h1>
  <p class="lead">Enter the email address of your account. We will send a single-use reset link.</p>

  <?php if ($error): ?><div class="msg error">⚠️ <?= e($error) ?></div><?php endif; ?>
  <?php if ($success): ?><div class="msg success">✅ <?= e($success) ?></div><?php endif; ?>

  <form action="api/password_reset_request.php" method="POST">
    <?= csrf_field() ?>
    <label for="email">Email address</label>
    <input type="email" id="email" name="email" required maxlength="190" autocomplete="email" placeholder="you@example.com">
    <button type="submit">Send reset link</button>
  </form>

  <div class="links"><a href="index.php">← Back to sign in</a></div>
</div>
</body>
</html>
