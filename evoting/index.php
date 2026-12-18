<?php require_once __DIR__ . '/src/bootstrap.php'; ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>E-Voting System — Login</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
      --ink:    #0d1117;
      --paper:  #f4f6fb;
      --card:   #ffffff;
      --blue:   #1a56db;
      --blue2:  #1e40af;
      --green:  #059669;
      --red:    #dc2626;
      --muted:  #6b7280;
      --border: #e5e7eb;
      --radius: 14px;
    }

    html, body { height: 100%; }

    body {
      font-family: 'Outfit', sans-serif;
      background: var(--paper);
      display: flex;
      align-items: center;
      justify-content: center;
      min-height: 100vh;
      background-image:
        radial-gradient(ellipse 80% 60% at 20% 10%, rgba(26,86,219,.10) 0%, transparent 60%),
        radial-gradient(ellipse 60% 50% at 80% 90%, rgba(5,150,105,.08) 0%, transparent 60%);
    }

    .page-wrap {
      display: grid;
      grid-template-columns: 1fr 1fr;
      min-height: 100vh;
      width: 100%;
    }

    /* ── Left Panel ── */
    .left {
      background: linear-gradient(145deg, #1a3a6b 0%, #0d1f42 100%);
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: flex-start;
      padding: 64px 56px;
      position: relative;
      overflow: hidden;
    }
    .left::before {
      content: '';
      position: absolute;
      width: 400px; height: 400px;
      border-radius: 50%;
      background: rgba(26,86,219,.18);
      top: -100px; right: -100px;
    }
    .left::after {
      content: '';
      position: absolute;
      width: 300px; height: 300px;
      border-radius: 50%;
      background: rgba(5,150,105,.12);
      bottom: -80px; left: -60px;
    }
    .brand-icon {
      width: 64px; height: 64px;
      background: rgba(255,255,255,.12);
      border-radius: 18px;
      display: flex; align-items: center; justify-content: center;
      font-size: 32px;
      margin-bottom: 32px;
      position: relative; z-index: 1;
      backdrop-filter: blur(8px);
      border: 1px solid rgba(255,255,255,.15);
    }
    .left h1 {
      color: #fff;
      font-size: clamp(28px, 3vw, 38px);
      font-weight: 700;
      line-height: 1.2;
      margin-bottom: 16px;
      position: relative; z-index: 1;
    }
    .left p {
      color: rgba(255,255,255,.65);
      font-size: 15px;
      line-height: 1.7;
      max-width: 340px;
      position: relative; z-index: 1;
    }
    .features {
      margin-top: 40px;
      list-style: none;
      display: flex;
      flex-direction: column;
      gap: 14px;
      position: relative; z-index: 1;
    }
    .features li {
      display: flex;
      align-items: center;
      gap: 12px;
      color: rgba(255,255,255,.8);
      font-size: 14px;
    }
    .features li span.dot {
      width: 8px; height: 8px;
      border-radius: 50%;
      background: #34d399;
      flex-shrink: 0;
    }

    /* ── Right Panel ── */
    .right {
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 48px 40px;
    }
    .card {
      width: 100%;
      max-width: 420px;
    }
    .card-head { margin-bottom: 32px; }
    .card-head h2 { font-size: 26px; font-weight: 700; color: var(--ink); }
    .card-head p  { font-size: 14px; color: var(--muted); margin-top: 6px; }

    .alert {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: var(--red);
      padding: 12px 16px;
      border-radius: 10px;
      font-size: 14px;
      margin-bottom: 20px;
    }

    label {
      display: block;
      font-size: 13px;
      font-weight: 600;
      color: #374151;
      margin-bottom: 6px;
    }
    .field { margin-bottom: 20px; }
    .field input, .field select {
      width: 100%;
      padding: 12px 16px;
      border: 1.5px solid var(--border);
      border-radius: var(--radius);
      font-family: inherit;
      font-size: 15px;
      color: var(--ink);
      background: #fff;
      transition: border-color .2s, box-shadow .2s;
      outline: none;
      appearance: none;
    }
    .field input:focus, .field select:focus {
      border-color: var(--blue);
      box-shadow: 0 0 0 3px rgba(26,86,219,.12);
    }

    .role-tabs {
      display: flex;
      gap: 8px;
      margin-bottom: 20px;
    }
    .role-tab {
      flex: 1;
      padding: 10px;
      border: 1.5px solid var(--border);
      border-radius: 10px;
      background: #fff;
      cursor: pointer;
      text-align: center;
      font-size: 14px;
      font-family: inherit;
      font-weight: 500;
      color: var(--muted);
      transition: all .2s;
    }
    .role-tab.active {
      border-color: var(--blue);
      background: rgba(26,86,219,.06);
      color: var(--blue);
    }

    .btn-login {
      width: 100%;
      padding: 14px;
      background: var(--blue);
      color: #fff;
      border: none;
      border-radius: var(--radius);
      font-family: inherit;
      font-size: 16px;
      font-weight: 600;
      cursor: pointer;
      transition: background .2s, transform .1s;
    }
    .btn-login:hover  { background: var(--blue2); }
    .btn-login:active { transform: scale(.99); }

    .card-foot {
      text-align: center;
      margin-top: 20px;
      font-size: 14px;
      color: var(--muted);
    }
    .card-foot a { color: var(--blue); text-decoration: none; font-weight: 600; }

    @media (max-width: 768px) {
      .page-wrap { grid-template-columns: 1fr; }
      .left { display: none; }
      .right { padding: 32px 24px; align-items: flex-start; padding-top: 60px; }
    }
  </style>
</head>
<body>

<?php
require_once __DIR__ . '/src/bootstrap.php';
if (isset($_SESSION['user_id'])) {
    $activeUser = current_user();
    if ($activeUser) {
        redirect_to((int) $activeUser['role'] === 2 ? 'group/dashboard.php' : 'voter/dashboard.php');
    }
}
$error = flash_get('error');
$success = flash_get('success');
?>

<div class="page-wrap">

  <!-- Left -->
  <div class="left">
    <div class="brand-icon">🗳️</div>
    <h1>Secure Digital<br>Voting Platform</h1>
    <p>Cast your vote from anywhere with biometric fingerprint security and real-time results.</p>
    <ul class="features">
      <li><span class="dot"></span> Fingerprint authentication for every vote</li>
      <li><span class="dot"></span> Tamper-proof vote recording</li>
      <li><span class="dot"></span> Real-time election results</li>
      <li><span class="dot"></span> Multi-party group management</li>
    </ul>
  </div>

  <!-- Right -->
  <div class="right">
    <div class="card">
      <div class="card-head">
        <h2>Welcome back</h2>
        <p>Sign in to access your voting dashboard</p>
      </div>

      <?php if ($error): ?>
        <div class="alert">⚠️ <?= e($error) ?></div>
      <?php endif; ?>
      <?php if ($success): ?>
        <div class="alert" style="background:#ecfdf5;border-color:#a7f3d0;color:#059669">✅ <?= e($success) ?></div>
      <?php endif; ?>

      <form action="api/login.php" method="POST">
        <?= csrf_field() ?>
        <input type="hidden" name="role" id="roleInput" value="1">

        <div class="role-tabs">
          <button type="button" class="role-tab active" onclick="setRole(1, this)">🗳️ Voter</button>
          <button type="button" class="role-tab"        onclick="setRole(2, this)">👥 Group Admin</button>
        </div>

        <div class="field">
          <label>Mobile Number</label>
          <input type="tel" name="mobile" placeholder="Enter 10-digit mobile number" required maxlength="15">
        </div>

        <div class="field">
          <label>Password</label>
          <input type="password" name="password" placeholder="Enter your password" required>
        </div>
        <div style="text-align:right;margin:-10px 0 18px">
          <a href="forgot_password.php" style="font-size:13px;color:var(--blue);text-decoration:none;font-weight:600">Forgot password?</a>
        </div>

        <button type="submit" class="btn-login">Sign In →</button>
      </form>

      <div class="card-foot">
        Don't have an account? <a href="register.php">Register here</a>
      </div>
    </div>
  </div>

</div>

<script>
function setRole(val, el) {
  document.getElementById('roleInput').value = val;
  document.querySelectorAll('.role-tab').forEach(t => t.classList.remove('active'));
  el.classList.add('active');
}
</script>
</body>
</html>
