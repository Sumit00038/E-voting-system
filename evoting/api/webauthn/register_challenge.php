<?php
/**
 * WebAuthn — Step 1: Generate registration challenge
 * Called via fetch() from the voter dashboard when registering fingerprint.
 */
include("../api/connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit();
}

$userId   = $_SESSION['user_id'];
$userName = $_SESSION['user_name'];
$mobile   = $_SESSION['mobile'];

// Generate a cryptographically random challenge (32 bytes → base64url)
$challengeBytes = random_bytes(32);
$challenge      = rtrim(strtr(base64_encode($challengeBytes), '+/', '-_'), '=');

// Store challenge in DB (replace any existing one)
$stmt = mysqli_prepare($connect,
    "REPLACE INTO webauthn_challenges (user_id, challenge, type) VALUES (?, ?, 'register')"
);
mysqli_stmt_bind_param($stmt, 'is', $userId, $challenge);
mysqli_stmt_execute($stmt);

// Build PublicKeyCredentialCreationOptions
$options = [
    'challenge' => $challenge,
    'rp'        => [
        'name' => 'E-Voting System',
        'id'   => preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'localhost'),
    ],
    'user' => [
        'id'          => base64_encode((string)$userId),
        'name'        => $mobile,
        'displayName' => $userName,
    ],
    'pubKeyCredParams' => [
        ['alg' => -7,   'type' => 'public-key'],   // ES256
        ['alg' => -257, 'type' => 'public-key'],   // RS256
    ],
    'authenticatorSelection' => [
        'authenticatorAttachment' => 'platform',   // built-in sensor (Touch ID, fingerprint)
        'userVerification'        => 'required',
        'requireResidentKey'      => false,
    ],
    'timeout'     => 60000,
    'attestation' => 'none',
];

echo json_encode($options);
?>
