<?php
/**
 * WebAuthn — Step 1: Generate authentication challenge (before casting vote)
 */
include("../../api/connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit();
}

$userId = $_SESSION['user_id'];

// Check if user has registered a fingerprint
$stmt = mysqli_prepare($connect, "SELECT webauthn_id FROM users WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$user['webauthn_id']) {
    echo json_encode(['error' => 'No fingerprint registered. Please register your fingerprint first.']);
    exit();
}

$challengeBytes = random_bytes(32);
$challenge      = rtrim(strtr(base64_encode($challengeBytes), '+/', '-_'), '=');

// Store challenge
$ins = mysqli_prepare($connect,
    "REPLACE INTO webauthn_challenges (user_id, challenge, type) VALUES (?, ?, 'authenticate')"
);
mysqli_stmt_bind_param($ins, 'is', $userId, $challenge);
mysqli_stmt_execute($ins);

$options = [
    'challenge'        => $challenge,
    'timeout'          => 60000,
    'rpId'             => preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'),
    'userVerification' => 'required',
    'allowCredentials' => [
        [
            'type'       => 'public-key',
            'id'         => $user['webauthn_id'],
            'transports' => ['internal'],
        ]
    ],
];

echo json_encode($options);
?>
