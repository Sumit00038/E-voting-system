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
    "SELECT id, name, mobile, address, photo, role, status, webauthn_id FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($stmt, 'i', $id);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
$user['has_fingerprint'] = !empty($user['webauthn_id']) ? true : false;
unset($user['webauthn_id']);

// Active elections that are open now, with this voter's vote status per election
$eStmt = mysqli_prepare($connect,
    "SELECT e.*,
            EXISTS(SELECT 1 FROM votes v WHERE v.election_id = e.id AND v.voter_id = ?) AS has_voted
     FROM elections e
     WHERE e.status = 1 AND e.start_time <= NOW() AND e.end_time >= NOW()
     ORDER BY e.start_time DESC"
);
mysqli_stmt_bind_param($eStmt, 'i', $id);
mysqli_stmt_execute($eStmt);
$eRes = mysqli_stmt_get_result($eStmt);

$elections = [];
while ($r = mysqli_fetch_assoc($eRes)) {
    $r['has_voted'] = (int) $r['has_voted'];
    $elections[] = $r;
}

echo json_encode(['user' => $user, 'elections' => $elections]);
?>
