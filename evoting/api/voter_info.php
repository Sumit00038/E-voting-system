<?php
include("connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit();
}

$id   = $_SESSION['user_id'];
$stmt = mysqli_prepare($connect,
    "SELECT id, name, mobile, address, photo, role, status, has_voted, webauthn_id FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$user['has_fingerprint'] = !empty($user['webauthn_id']) ? true : false;
unset($user['webauthn_id']);

// Active elections
$eRes = mysqli_query($connect, "SELECT * FROM elections WHERE status = 1 ORDER BY start_time DESC");
$elections = [];
while ($r = mysqli_fetch_assoc($eRes)) {
    $elections[] = $r;
}

echo json_encode(['user' => $user, 'elections' => $elections]);
?>
