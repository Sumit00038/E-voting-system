<?php
require_once __DIR__ . '/src/bootstrap.php';
$error = flash_get('error');
$success = flash_get('success');
$old = $_SESSION['old_register'] ?? [];
unset($_SESSION['old_register']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>E-Voting System — Register</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/ui.css">
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f4f6fb; --blue: #1a56db; --blue2: #1e40af;
      --green: #047857; --red: #b91c1c; --muted: #4b5563; --border: #e5e7eb; --radius: 14px;
    }
    body {
      font-family: 'Outfit', sans-serif; background: var(--paper); min-height: 100vh; padding: 48px 24px;
      background-image: radial-gradient(ellipse 80% 60% at 20% 10%, rgba(26,86,219,.08) 0%, transparent 60%);
    }
    .top-bar { text-align: center; margin-bottom: 36px; }
    .top-bar .logo {
      width: 64px; height: 64px; margin: 0 auto;
      display: flex; align-items: center; justify-content: center;
      background: rgba(26,86,219,.08); border-radius: 18px; color: var(--blue);
    }
    .top-bar .logo .icon { width: 34px; height: 34px; vertical-align: 0; }
    .top-bar h1 { font-size: 24px; font-weight: 700; color: var(--ink); margin-top: 12px; }
    .top-bar p  { font-size: 14px; color: var(--muted); margin-top: 4px; }
    .card {
      background: #fff; border-radius: 20px; box-shadow: 0 4px 32px rgba(0,0,0,.06);
      border: 1px solid var(--border); max-width: 600px; margin: 0 auto; padding: 40px;
    }
    .form-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px 24px; }
    .full { grid-column: 1 / -1; }
    .field label { display: block; font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; }
    .field input {
      width: 100%; padding: 12px 16px; border: 1.5px solid var(--border); border-radius: var(--radius);
      font-family: inherit; font-size: 16px; color: var(--ink); background: #fff; outline: none;
      transition: border-color .2s, box-shadow .2s;
    }
    .field input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
    .photo-upload {
      border: 2px dashed var(--border); border-radius: var(--radius); padding: 24px; text-align: center;
      cursor: pointer; transition: border-color .2s, background .2s; position: relative;
    }
    .photo-upload:hover, .photo-upload:focus-within { border-color: var(--blue); background: rgba(26,86,219,.03); }
    .photo-upload input {
      position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer;
    }
    .photo-upload .icon { color: var(--muted); width: 32px; height: 32px; vertical-align: 0; }
    .photo-upload p { font-size: 13px; color: var(--muted); margin-top: 8px; }
    .photo-upload .preview {
      width: 80px; height: 80px; border-radius: 50%; object-fit: cover; margin: 0 auto 8px; display: none;
    }
    .btn-submit {
      width: 100%; min-height: 48px; padding: 14px; background: var(--blue); color: #fff; border: none; border-radius: var(--radius);
      font-family: inherit; font-size: 16px; font-weight: 600; cursor: pointer; transition: background .2s; margin-top: 8px;
      display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    }
    .btn-submit:hover { background: var(--blue2); }
    .login-link { text-align: center; margin-top: 20px; font-size: 14px; color: var(--muted); }
    .login-link a { color: var(--blue); font-weight: 600; text-decoration: none; }
    .login-link a:hover { text-decoration: underline; }
    .msg {
      display: flex; align-items: flex-start; gap: 10px;
      padding: 12px 16px; border-radius: 10px; font-size: 14px; line-height: 1.5; margin-bottom: 20px;
    }
    .msg .icon { margin-top: 2px; }
    .msg.error   { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); }
    .msg.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: var(--green); }
    .hint { font-size: 13px; color: var(--muted); margin-top: 4px; }
    @media (max-width: 560px) {
      body { padding: 32px 16px; }
      .form-grid { grid-template-columns: 1fr; }
      .card { padding: 24px 18px; }
    }
  </style>
</head>
<body>
<div class="top-bar">
  <div class="logo"><?= icon('vote') ?></div>
  <h1>Create Your Account</h1>
  <p>Join the E-Voting System — it takes less than a minute</p>
</div>

<div class="card">
  <?php if ($error): ?>
    <div class="msg error" role="alert"><?= icon('alert-circle') ?><span><?= e($error) ?></span></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="msg success" role="status"><?= icon('check-circle') ?><span><?= e($success) ?></span></div>
  <?php endif; ?>

  <div id="formError" class="msg error" role="alert" hidden><?= icon('alert-circle') ?><span id="formErrorText"></span></div>

  <form id="regForm" action="api/register.php" method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="form-grid">
      <div class="field">
        <label for="regName">Full Name *</label>
        <input type="text" id="regName" name="name" placeholder="Your full name" required maxlength="100"
               autocomplete="name" value="<?= e($old['name'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="regMobile">Mobile Number *</label>
        <input type="tel" id="regMobile" name="mobile" placeholder="10-digit mobile" required maxlength="10" pattern="[0-9]{10}"
               autocomplete="tel" inputmode="numeric" value="<?= e($old['mobile'] ?? '') ?>">
      </div>
      <div class="field full">
        <label for="regEmail">Email Address *</label>
        <input type="email" id="regEmail" name="email" placeholder="you@example.com" required maxlength="190"
               autocomplete="email" value="<?= e($old['email'] ?? '') ?>">
        <div class="hint">Used only for password reset and account notices.</div>
      </div>
      <div class="field">
        <label for="pw">Password *</label>
        <input type="password" name="password" id="pw" placeholder="Min 8 characters" required minlength="8" maxlength="72"
               autocomplete="new-password">
      </div>
      <div class="field">
        <label for="cpassword">Confirm Password *</label>
        <input type="password" id="cpassword" name="cpassword" placeholder="Re-enter password" required minlength="8" maxlength="72"
               autocomplete="new-password">
      </div>
      <div class="field full">
        <label for="address">Address</label>
        <input type="text" id="address" name="address" placeholder="Your residential address" maxlength="255"
               autocomplete="street-address" value="<?= e($old['address'] ?? '') ?>">
      </div>
      <div class="field full">
        <label for="photo">Profile Photo</label>
        <div class="photo-upload">
          <img class="preview" id="photoPreview" alt="Profile photo preview">
          <div id="uploadIcon"><?= icon('camera') ?></div>
          <p id="uploadText">Click to upload your photo (JPG, PNG or GIF, max 2 MB)</p>
          <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/gif" onchange="previewPhoto(this)">
        </div>
      </div>
    </div>

    <br>
    <button type="submit" class="btn-submit"><span>Create Account</span><?= icon('arrow-right') ?></button>
  </form>

  <div class="login-link">
    Already have an account? <a href="index.php">Login here</a>
  </div>
</div>

<script>
function previewPhoto(input) {
  if (input.files && input.files[0]) {
    const reader = new FileReader();
    reader.onload = e => {
      const img = document.getElementById('photoPreview');
      img.src = e.target.result;
      img.style.display = 'block';
      document.getElementById('uploadIcon').style.display = 'none';
      document.getElementById('uploadText').textContent = input.files[0].name;
    };
    reader.readAsDataURL(input.files[0]);
  }
}
document.getElementById('regForm').addEventListener('submit', function(e) {
  const pw  = document.getElementById('pw');
  const cpw = document.getElementById('cpassword');
  const box = document.getElementById('formError');
  if (pw.value !== cpw.value) {
    e.preventDefault();
    document.getElementById('formErrorText').textContent = 'Passwords do not match. Enter the same password in both fields.';
    box.hidden = false;
    cpw.focus();
  } else {
    box.hidden = true;
  }
});
</script>
</body>
</html>
