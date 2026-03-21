<?php
include("connect.php");

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('../index.php');
}

$mobile   = sanitize($connect, $_POST['mobile'] ?? '');
$password = $_POST['password'] ?? '';
$role     = intval($_POST['role'] ?? 1);

if (empty($mobile) || empty($password)) {
    $_SESSION['error'] = "All fields are required.";
    redirect('../index.php');
}

$stmt = mysqli_prepare($connect, "SELECT * FROM users WHERE mobile = ? AND role = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'si', $mobile, $role);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$user   = mysqli_fetch_assoc($result);

if (!$user || !password_verify($password, $user['password'])) {
    $_SESSION['error'] = "Invalid mobile number or password.";
    redirect('../index.php');
}

if ($user['status'] == 0) {
    $_SESSION['error'] = "Your account is pending approval. Please wait.";
    redirect('../index.php');
}
if ($user['status'] == 2) {
    $_SESSION['error'] = "Your account has been rejected. Contact admin.";
    redirect('../index.php');
}

// ─── Set session ──────────────────────────────
$_SESSION['user_id']   = $user['id'];
$_SESSION['user_name'] = $user['name'];
$_SESSION['user_role'] = $user['role'];
$_SESSION['mobile']    = $user['mobile'];

if ($user['role'] == 2) {
    redirect('../group/dashboard.php');
} else {
    redirect('../voter/dashboard.php');
}
?>
