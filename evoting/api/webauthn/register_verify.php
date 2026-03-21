<?php
/**
 * WebAuthn — Step 2: Verify registration response & store credential
 */
include("../../api/connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$userId  = $_SESSION['user_id'];
$input   = json_decode(file_get_contents('php://input'), true);

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit();
}

$credentialId = $input['id']       ?? '';
$clientDataB64= $input['clientDataJSON'] ?? '';
$attestationB64=$input['attestationObject'] ?? '';

// ─── Verify clientDataJSON ─────────────────────
$clientData = json_decode(base64url_decode($clientDataB64), true);

if ($clientData['type'] !== 'webauthn.create') {
    echo json_encode(['success' => false, 'message' => 'Wrong ceremony type']);
    exit();
}

// Fetch stored challenge
$stmt = mysqli_prepare($connect,
    "SELECT challenge FROM webauthn_challenges WHERE user_id = ? AND type = 'register' LIMIT 1"
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$row || $row['challenge'] !== rtrim(strtr($clientData['challenge'], '+/', '-_'), '=') && $row['challenge'] !== $clientData['challenge']) {
    // Try direct match or base64url normalised match
    $receivedChallenge = $clientData['challenge'];
    if ($row['challenge'] !== $receivedChallenge) {
        echo json_encode(['success' => false, 'message' => 'Challenge mismatch']);
        exit();
    }
}

// ─── Parse attestationObject (CBOR) ───────────
// We extract the public key from the authData.
// For a "none" attestation, attestationObject CBOR decodes to:
//   { fmt: "none", attStmt: {}, authData: bytes }
// We decode CBOR manually for the authData portion.

$attestationBytes = base64url_decode($attestationB64);
$authData         = extract_auth_data($attestationBytes);

if (!$authData) {
    echo json_encode(['success' => false, 'message' => 'Could not parse authenticator data']);
    exit();
}

// authData layout: rpIdHash(32) | flags(1) | signCount(4) | attestedCredData(variable)
$flags     = ord($authData[32]);
$signCount = unpack('N', substr($authData, 33, 4))[1];
$hasAT     = ($flags & 0x40) !== 0;  // Attested credential data present

if (!$hasAT) {
    echo json_encode(['success' => false, 'message' => 'No attested credential data']);
    exit();
}

// attestedCredentialData: aaguid(16) | credIdLen(2) | credId(credIdLen) | coseKey(rest)
$aaguid    = substr($authData, 37, 16);
$credIdLen = unpack('n', substr($authData, 53, 2))[1];
$credId    = substr($authData, 55, $credIdLen);
$coseKey   = substr($authData, 55 + $credIdLen);

// Store credential
$credIdB64  = rtrim(strtr(base64_encode($credId), '+/', '-_'), '=');
$coseKeyB64 = base64_encode($coseKey);

$upd = mysqli_prepare($connect,
    "UPDATE users SET webauthn_id = ?, webauthn_pubkey = ?, webauthn_count = ? WHERE id = ?"
);
mysqli_stmt_bind_param($upd, 'ssii', $credIdB64, $coseKeyB64, $signCount, $userId);
mysqli_stmt_execute($upd);

// Delete used challenge
$del = mysqli_prepare($connect,
    "DELETE FROM webauthn_challenges WHERE user_id = ? AND type = 'register'"
);
mysqli_stmt_bind_param($del, 'i', $userId);
mysqli_stmt_execute($del);

echo json_encode(['success' => true, 'message' => 'Fingerprint registered successfully!']);

// ─── Helpers ──────────────────────────────────
function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}

/**
 * Minimal CBOR decoder — extracts authData bytes from attestationObject.
 * Handles the common "none" attestation format produced by platform authenticators.
 */
function extract_auth_data($bytes) {
    // CBOR map starts with 0xa3 (3-item map) or 0xa2
    // We look for the "authData" key and extract its bytes value.
    // Simple approach: locate the byte string tagged as authData
    $len = strlen($bytes);
    for ($i = 0; $i < $len - 10; $i++) {
        // "authData" as a CBOR text string is 68 61 75 74 68 44 61 74 61 preceded by 0x68 (tstr len=8)
        if (ord($bytes[$i]) === 0x68 &&
            substr($bytes, $i+1, 8) === 'authData') {
            // Next byte(s) describe a bstr
            $j = $i + 9;
            $mt = ord($bytes[$j]) >> 5;   // major type
            $ai = ord($bytes[$j]) & 0x1f; // additional info
            if ($mt !== 2) continue;       // must be byte string
            if ($ai <= 23) {
                $blen = $ai;
                $j++;
            } elseif ($ai === 24) {
                $blen = ord($bytes[$j+1]);
                $j += 2;
            } elseif ($ai === 25) {
                $blen = unpack('n', substr($bytes, $j+1, 2))[1];
                $j += 3;
            } else {
                continue;
            }
            return substr($bytes, $j, $blen);
        }
    }
    return null;
}
?>
