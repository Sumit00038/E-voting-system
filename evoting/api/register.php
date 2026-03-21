<?php
include("connect.php");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../register.html');
}

$name      = sanitize($connect, $_POST['name']      ?? '');
$mobile    = sanitize($connect, $_POST['mobile']    ?? '');
$password  = $_POST['password']  ?? '';
$cpassword = $_POST['cpassword'] ?? '';
$address   = sanitize($connect, $_POST['address']   ?? '');
$role      = intval($_POST['role'] ?? 1);

// ─── Validation ───────────────────────────────
if (empty($name) || empty($mobile) || empty($password)) {
    echo script_alert("All fields are required.", '../register.html');
    exit();
}

if (!preg_match('/^[0-9]{10}$/', $mobile)) {
    echo script_alert("Enter a valid 10-digit mobile number.", '../register.html');
    exit();
}

if (strlen($password) < 6) {
    echo script_alert("Password must be at least 6 characters.", '../register.html');
    exit();
}

if ($password !== $cpassword) {
    echo script_alert("Password and confirm password do not match.", '../register.html');
    exit();
}

// ─── Check duplicate mobile ───────────────────
$chk = mysqli_prepare($connect, "SELECT id FROM users WHERE mobile = ? LIMIT 1");
mysqli_stmt_bind_param($chk, 's', $mobile);
mysqli_stmt_execute($chk);
mysqli_stmt_store_result($chk);
if (mysqli_stmt_num_rows($chk) > 0) {
    echo script_alert("This mobile number is already registered.", '../register.html');
    exit();
}

// ─── Handle photo upload ──────────────────────
$photo = 'default.png';
if (!empty($_FILES['photo']['name'])) {
    $allowed_ext  = ['jpg', 'jpeg', 'png', 'gif'];
    $file_name    = $_FILES['photo']['name'];
    $tmp_name     = $_FILES['photo']['tmp_name'];
    $file_ext     = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

    if (!in_array($file_ext, $allowed_ext)) {
        echo script_alert("Only JPG, JPEG, PNG, GIF images are allowed.", '../register.html');
        exit();
    }

    $new_name = time() . '_' . preg_replace('/[^a-zA-Z0-9.]/', '_', $file_name);
    $dest     = '../uploads/' . $new_name;

    if (move_uploaded_file($tmp_name, $dest)) {
        $photo = $new_name;
    }
}

// ─── Hash password & insert ───────────────────
$hashed = password_hash($password, PASSWORD_DEFAULT);

$stmt = mysqli_prepare($connect,
    "INSERT INTO users (name, mobile, password, address, photo, role, status, has_voted)
     VALUES (?, ?, ?, ?, ?, ?, 0, 0)"
);
mysqli_stmt_bind_param($stmt, 'sssssi', $name, $mobile, $hashed, $address, $photo, $role);

if (mysqli_stmt_execute($stmt)) {
    echo script_alert("Registration successful! Please wait for admin approval.", '../index.php');
} else {
    echo script_alert("Registration failed. Please try again. " . mysqli_error($connect), '../register.html');
}

// ─── Helper ───────────────────────────────────
function script_alert($msg, $redirect) {
    return "<script>alert('$msg'); window.location='$redirect';</script>";
}
?>
