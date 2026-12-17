<?php
/**
 * WebAuthn — Step 2: Verify fingerprint authentication & cast the vote
 *
 * This step now verifies the real WebAuthn assertion signature with the
 * COSE public key stored at registration. It also checks RP ID hash,
 * user presence / verification flags, the sign counter, the election
 * window, and one vote per election for this voter.
 */
include("../../api/connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not authenticated']);
    exit();
}

$userId = $_SESSION['user_id'];
$input  = json_decode(file_get_contents('php://input'), true);

if (!is_array($input)) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit();
}

$candidateId   = intval($input['candidate_id'] ?? 0);
$clientDataB64 = is_string($input['clientDataJSON'] ?? null) ? $input['clientDataJSON'] : '';
$authDataB64   = is_string($input['authenticatorData'] ?? null) ? $input['authenticatorData'] : '';
$signatureB64  = is_string($input['signature'] ?? null) ? $input['signature'] : '';
$credId        = is_string($input['id'] ?? null) ? $input['id'] : '';

if (!$candidateId) {
    echo json_encode(['success' => false, 'message' => 'No candidate selected']);
    exit();
}

if ($clientDataB64 === '' || $authDataB64 === '' || $signatureB64 === '' || $credId === '') {
    echo json_encode(['success' => false, 'message' => 'Incomplete authentication response']);
    exit();
}

// Relying party ID = host name without port.
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$rpId = preg_replace('/:\d+$/', '', $host);
if ($rpId === '') {
    $rpId = 'localhost';
}

// ─── Verify clientDataJSON ─────────────────────
$clientDataRaw = base64url_decode($clientDataB64);
$clientData    = json_decode($clientDataRaw, true);

if (!is_array($clientData)) {
    echo json_encode(['success' => false, 'message' => 'Invalid client data']);
    exit();
}

if (($clientData['type'] ?? '') !== 'webauthn.get') {
    echo json_encode(['success' => false, 'message' => 'Wrong ceremony type']);
    exit();
}

$originHost = strtolower((string) (parse_url($clientData['origin'] ?? '', PHP_URL_HOST) ?: ''));
if ($originHost === '' || $originHost !== strtolower($rpId)) {
    echo json_encode(['success' => false, 'message' => 'Origin mismatch']);
    exit();
}

// Verify challenge
$stmt = mysqli_prepare($connect,
    "SELECT challenge FROM webauthn_challenges WHERE user_id = ? AND type = 'authenticate' LIMIT 1"
);
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

if (!$row) {
    echo json_encode(['success' => false, 'message' => 'No challenge found. Please retry.']);
    exit();
}

if (!hash_equals($row['challenge'], (string) ($clientData['challenge'] ?? ''))) {
    echo json_encode(['success' => false, 'message' => 'Challenge mismatch. Possible replay attack.']);
    exit();
}

// The challenge is single use. Delete it now so it cannot be replayed.
$del = mysqli_prepare($connect,
    "DELETE FROM webauthn_challenges WHERE user_id = ? AND type = 'authenticate'"
);
mysqli_stmt_bind_param($del, 'i', $userId);
mysqli_stmt_execute($del);

// ─── Load registered credential ────────────────
$uStmt = mysqli_prepare($connect,
    "SELECT webauthn_id, webauthn_pubkey, webauthn_count FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($uStmt, 'i', $userId);
mysqli_stmt_execute($uStmt);
$userRow = mysqli_fetch_assoc(mysqli_stmt_get_result($uStmt));

if (!$userRow || empty($userRow['webauthn_id']) || empty($userRow['webauthn_pubkey'])) {
    echo json_encode(['success' => false, 'message' => 'No fingerprint registered. Please register your fingerprint first.']);
    exit();
}

if (!hash_equals($userRow['webauthn_id'], $credId)) {
    echo json_encode(['success' => false, 'message' => 'Credential ID mismatch.']);
    exit();
}

// ─── Verify authenticatorData ──────────────────
$authData = base64url_decode($authDataB64);

if ($authData === false || strlen($authData) < 37) {
    echo json_encode(['success' => false, 'message' => 'Invalid authenticator data']);
    exit();
}

// rpIdHash(32) | flags(1) | signCount(4) | ...
$rpIdHash = substr($authData, 0, 32);
if (!hash_equals(hash('sha256', $rpId, true), $rpIdHash)) {
    echo json_encode(['success' => false, 'message' => 'RP ID mismatch']);
    exit();
}

$flags = ord($authData[32]);
if (($flags & 0x01) === 0) {
    echo json_encode(['success' => false, 'message' => 'User presence not verified']);
    exit();
}
if (($flags & 0x04) === 0) {
    echo json_encode(['success' => false, 'message' => 'Fingerprint verification not completed']);
    exit();
}

$signCount   = unpack('N', substr($authData, 33, 4))[1];
$storedCount = (int) $userRow['webauthn_count'];
if (($signCount !== 0 || $storedCount !== 0) && $signCount <= $storedCount) {
    echo json_encode(['success' => false, 'message' => 'Sign counter did not increase. Possible replay attack.']);
    exit();
}

// ─── Verify signature over authData || SHA256(clientDataJSON) ──
$signature  = base64url_decode($signatureB64);
$signedData = $authData . hash('sha256', $clientDataRaw, true);

$pubKeyBin = base64_decode($userRow['webauthn_pubkey'], true);
$pubKeyPem = cose_to_pem($pubKeyBin);

if (!$pubKeyPem) {
    echo json_encode(['success' => false, 'message' => 'Stored public key is invalid']);
    exit();
}

$verified = openssl_verify($signedData, $signature, $pubKeyPem, OPENSSL_ALGO_SHA256);
if ($verified !== 1) {
    echo json_encode(['success' => false, 'message' => 'Fingerprint signature verification failed.']);
    exit();
}

// ─── Candidate and election window ─────────────
$cStmt = mysqli_prepare($connect,
    "SELECT c.election_id, e.status, e.start_time, e.end_time
     FROM candidates c
     JOIN elections e ON e.id = c.election_id
     WHERE c.id = ? LIMIT 1"
);
mysqli_stmt_bind_param($cStmt, 'i', $candidateId);
mysqli_stmt_execute($cStmt);
$cRow = mysqli_fetch_assoc(mysqli_stmt_get_result($cStmt));

if (!$cRow) {
    echo json_encode(['success' => false, 'message' => 'Invalid candidate']);
    exit();
}

if ((int) $cRow['status'] !== 1) {
    echo json_encode(['success' => false, 'message' => 'This election is not active.']);
    exit();
}

$now   = time();
$start = strtotime($cRow['start_time']);
$end   = strtotime($cRow['end_time']);
if ($start === false || $end === false || $now < $start || $now > $end) {
    echo json_encode(['success' => false, 'message' => 'Voting is closed for this election.']);
    exit();
}

$electionId = (int) $cRow['election_id'];

// ─── One vote per election for this voter ──────
$vCheck = mysqli_prepare($connect,
    "SELECT id FROM votes WHERE voter_id = ? AND election_id = ? LIMIT 1"
);
mysqli_stmt_bind_param($vCheck, 'ii', $userId, $electionId);
mysqli_stmt_execute($vCheck);
if (mysqli_fetch_assoc(mysqli_stmt_get_result($vCheck))) {
    echo json_encode(['success' => false, 'message' => 'You have already voted in this election.']);
    exit();
}

// ─── Cast vote (transaction) ───────────────────
mysqli_begin_transaction($connect);
try {
    // Insert vote record
    $vStmt = mysqli_prepare($connect,
        "INSERT INTO votes (voter_id, candidate_id, election_id) VALUES (?, ?, ?)"
    );
    mysqli_stmt_bind_param($vStmt, 'iii', $userId, $candidateId, $electionId);
    mysqli_stmt_execute($vStmt);

    // Increment candidate vote count
    $incStmt = mysqli_prepare($connect,
        "UPDATE candidates SET vote_count = vote_count + 1 WHERE id = ?"
    );
    mysqli_stmt_bind_param($incStmt, 'i', $candidateId);
    mysqli_stmt_execute($incStmt);

    // Store the new sign counter for replay protection
    $cntStmt = mysqli_prepare($connect, "UPDATE users SET webauthn_count = ? WHERE id = ?");
    mysqli_stmt_bind_param($cntStmt, 'ii', $signCount, $userId);
    mysqli_stmt_execute($cntStmt);

    mysqli_commit($connect);

    echo json_encode(['success' => true, 'message' => 'Your vote has been cast successfully! 🎉']);
} catch (Throwable $e) {
    mysqli_rollback($connect);
    $isDuplicate = ($e->getCode() == 1062) || (stripos($e->getMessage(), 'Duplicate') !== false);
    echo json_encode([
        'success' => false,
        'message' => $isDuplicate ? 'You have already voted in this election.' : 'Voting failed. Please try again.',
    ]);
}

// ─── Helpers ───────────────────────────────────
function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}

/**
 * Convert a COSE public key (CBOR) to a PEM public key for OpenSSL.
 * Supports ES256 (P-256) and RS256.
 */
function cose_to_pem($bin) {
    if (!is_string($bin) || $bin === '') {
        return null;
    }
    $offset = 0;
    $map    = cbor_decode($bin, $offset);
    if (!is_array($map)) {
        return null;
    }

    $kty = $map[1] ?? null;
    $alg = $map[3] ?? null;

    // EC2 key, ES256, curve P-256
    if ($kty === 2 && $alg === -7) {
        $crv = $map[-1] ?? null;
        $x   = $map[-2] ?? null;
        $y   = $map[-3] ?? null;
        if ($crv !== 1 || !is_string($x) || !is_string($y) || strlen($x) !== 32 || strlen($y) !== 32) {
            return null;
        }
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . "\x04" . $x . $y;
        return pem_wrap($der);
    }

    // RSA key, RS256
    if ($kty === 3 && $alg === -257) {
        $n = $map[-1] ?? null;
        $e = $map[-2] ?? null;
        if (!is_string($n) || !is_string($e)) {
            return null;
        }
        $rsaPub = der_seq(der_int($n) . der_int($e));
        $algId  = hex2bin('300d06092a864886f70d0101010500'); // rsaEncryption OID + NULL
        $spki   = der_seq($algId . "\x03" . der_len(strlen($rsaPub) + 1) . "\x00" . $rsaPub);
        return pem_wrap($spki);
    }

    return null;
}

function pem_wrap($der) {
    return "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($der), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
}

function der_len($len) {
    if ($len < 0x80) {
        return chr($len);
    }
    $bytes = ltrim(pack('N', $len), "\x00");
    return chr(0x80 | strlen($bytes)) . $bytes;
}

function der_int($bytes) {
    $bytes = ltrim($bytes, "\x00");
    if ($bytes === '') {
        $bytes = "\x00";
    } elseif (ord($bytes[0]) & 0x80) {
        $bytes = "\x00" . $bytes;
    }
    return "\x02" . der_len(strlen($bytes)) . $bytes;
}

function der_seq($content) {
    return "\x30" . der_len(strlen($content)) . $content;
}

/**
 * Minimal CBOR decoder for COSE keys (unsigned/negative ints, byte and
 * text strings, arrays, maps, tags). Returns null on unknown input.
 */
function cbor_decode($data, &$off) {
    $len = strlen($data);
    if ($off >= $len) {
        return null;
    }
    $head  = ord($data[$off++]);
    $major = $head >> 5;
    $ai    = $head & 0x1f;

    if ($ai < 24) {
        $val = $ai;
    } elseif ($ai === 24) {
        if ($off + 1 > $len) return null;
        $val = ord($data[$off]);
        $off += 1;
    } elseif ($ai === 25) {
        if ($off + 2 > $len) return null;
        $val = unpack('n', substr($data, $off, 2))[1];
        $off += 2;
    } elseif ($ai === 26) {
        if ($off + 4 > $len) return null;
        $val = unpack('N', substr($data, $off, 4))[1];
        $off += 4;
    } else {
        return null;
    }

    switch ($major) {
        case 0: // unsigned int
            return $val;
        case 1: // negative int
            return -1 - $val;
        case 2: // byte string
            if ($off + $val > $len) return null;
            $out = substr($data, $off, $val);
            $off += $val;
            return $out;
        case 3: // text string
            if ($off + $val > $len) return null;
            $out = substr($data, $off, $val);
            $off += $val;
            return $out;
        case 4: // array
            $out = [];
            for ($i = 0; $i < $val; $i++) {
                $item = cbor_decode($data, $off);
                if ($item === null && $off >= $len) return null;
                $out[] = $item;
            }
            return $out;
        case 5: // map
            $out = [];
            for ($i = 0; $i < $val; $i++) {
                $k = cbor_decode($data, $off);
                if ($k === null || !(is_int($k) || is_string($k))) return null;
                $v = cbor_decode($data, $off);
                $out[$k] = $v;
            }
            return $out;
        case 6: // tag: skip and decode the tagged item
            return cbor_decode($data, $off);
        default:
            return null;
    }
}
?>
