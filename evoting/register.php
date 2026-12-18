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
  <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
    :root {
      --ink: #0d1117; --paper: #f4f6fb; --blue: #1a56db; --blue2: #1e40af;
      --green: #059669; --red: #dc2626; --muted: #6b7280; --border: #e5e7eb; --radius: 14px;
    }
    body {
      font-family: 'Outfit', sans-serif; background: var(--paper); min-height: 100vh; padding: 48px 24px;
      background-image: radial-gradient(ellipse 80% 60% at 20% 10%, rgba(26,86,219,.08) 0%, transparent 60%);
    }
    .top-bar { text-align: center; margin-bottom: 36px; }
    .top-bar .logo { font-size: 36px; }
    .top-bar h1 { font-size: 24px; font-weight: 700; color: var(--ink); margin-top: 8px; }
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
      font-family: inherit; font-size: 15px; color: var(--ink); background: #fff; outline: none;
      transition: border-color .2s, box-shadow .2s;
    }
    .field input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(26,86,219,.12); }
    .photo-upload {
      border: 2px dashed var(--border); border-radius: var(--radius); padding: 24px; text-align: center;
      cursor: pointer; transition: border-color .2s, background .2s; position: relative;
    }
    .photo-upload:hover { border-color: var(--blue); background: rgba(26,86,219,.03); }
    .photo-upload input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    .photo-upload .icon { font-size: 32px; }
    .photo-upload p { font-size: 13px; color: var(--muted); margin-top: 8px; }
    .photo-upload .preview {
      width: 80px; height: 80px; border-radius: 50%; object-fit: cover; margin: 0 auto 8px; display: none;
    }
    .btn-submit {
      width: 100%; padding: 14px; background: var(--blue); color: #fff; border: none; border-radius: var(--radius);
      font-family: inherit; font-size: 16px; font-weight: 600; cursor: pointer; transition: background .2s; margin-top: 8px;
    }
    .btn-submit:hover { background: var(--blue2); }
    .login-link { text-align: center; margin-top: 20px; font-size: 14px; color: var(--muted); }
    .login-link a { color: var(--blue); font-weight: 600; text-decoration: none; }
    .msg { padding: 12px 16px; border-radius: 10px; font-size: 14px; margin-bottom: 20px; }
    .msg.error   { background: #fef2f2; border: 1px solid #fecaca; color: var(--red); }
    .msg.success { background: #ecfdf5; border: 1px solid #a7f3d0; color: var(--green); }
    .hint { font-size: 12px; color: var(--muted); margin-top: 4px; }
    @media (max-width: 560px) { .form-grid { grid-template-columns: 1fr; } .card { padding: 28px 20px; } }
  </style>
</head>
<body>
<div class="top-bar">
  <div class="logo">🗳️</div>
  <h1>Create Your Account</h1>
  <p>Join the E-Voting System — it takes less than a minute</p>
</div>

<div class="card">
  <?php if ($error): ?>
    <div class="msg error">⚠️ <?= e($error) ?></div>
  <?php endif; ?>
  <?php if ($success): ?>
    <div class="msg success">✅ <?= e($success) ?></div>
  <?php endif; ?>

  <form id="regForm" action="api/register.php" method="POST" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="form-grid">
      <div class="field">
        <label>Full Name *</label>
        <input type="text" name="name" placeholder="Your full name" required maxlength="100"
               value="<?= e($old['name'] ?? '') ?>">
      </div>
      <div class="field">
        <label>Mobile Number *</label>
        <input type="tel" name="mobile" placeholder="10-digit mobile" required maxlength="10" pattern="[0-9]{10}"
               value="<?= e($old['mobile'] ?? '') ?>">
      </div>
      <div class="field full">
        <label>Email Address *</label>
        <input type="email" name="email" placeholder="you@example.com" required maxlength="190"
               value="<?= e($old['email'] ?? '') ?>">
        <div class="hint">Used only for password reset and account notices.</div>
      </div>
      <div class="field">
        <label>Password *</label>
        <input type="password" name="password" id="pw" placeholder="Min 8 characters" required minlength="8" maxlength="72"
               oninput="checkStrength(this.value)">
      </div>
      <div class="field">
        <label>Confirm Password *</label>
        <input type="password" name="cpassword" placeholder="Re-enter password" required minlength="8" maxlength="72">
      </div>
      <div class="field full">
        <label>Address</label>
        <input type="text" name="address" placeholder="Your residential address" maxlength="255"
               value="<?= e($old['address'] ?? '') ?>">
      </div>
      <div class="field full">
        <label>Profile Photo</label>
        <div class="photo-upload">
          <img class="preview" id="photoPreview" alt="">
          <div class="icon" id="uploadIcon">📷</div>
          <p id="uploadText">Click to upload your photo (JPG, PNG or GIF, max 2 MB)</p>
          <input type="file" name="photo" accept="image/jpeg,image/png,image/gif" onchange="previewPhoto(this)">
        </div>
      </div>
    </div>

    <br>
    <button type="submit" class="btn-submit">Create Account →</button>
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
function checkStrength(val) {
  return val.length >= 8;
}
document.getElementById('regForm').addEventListener('submit', function(e) {
  const pw  = document.querySelector('[name=password]').value;
  const cpw = document.querySelector('[name=cpassword]').value;
  if (pw !== cpw) {
    e.preventDefault();
    alert('Passwords do not match.');
  }
});
</script>
</body>
</html>
