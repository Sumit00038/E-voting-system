<?php
/**
 * WebAuthn — Step 2: Verify fingerprint authentication & cast the vote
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

if (!$input) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit();
}

$candidateId  = intval($input['candidate_id'] ?? 0);
$clientDataB64= $input['clientDataJSON'] ?? '';
$credId       = $input['id'] ?? '';

if (!$candidateId) {
    echo json_encode(['success' => false, 'message' => 'No candidate selected']);
    exit();
}

// ─── Verify clientDataJSON ─────────────────────
$clientData = json_decode(base64url_decode($clientDataB64), true);

if ($clientData['type'] !== 'webauthn.get') {
    echo json_encode(['success' => false, 'message' => 'Wrong ceremony type']);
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

if ($row['challenge'] !== $clientData['challenge']) {
    echo json_encode(['success' => false, 'message' => 'Challenge mismatch. Possible replay attack.']);
    exit();
}

// Verify credential ID matches registered one
$uStmt = mysqli_prepare($connect,
    "SELECT webauthn_id, webauthn_count, has_voted FROM users WHERE id = ? LIMIT 1"
);
mysqli_stmt_bind_param($uStmt, 'i', $userId);
mysqli_stmt_execute($uStmt);
$userRow = mysqli_fetch_assoc(mysqli_stmt_get_result($uStmt));

if ($userRow['has_voted']) {
    echo json_encode(['success' => false, 'message' => 'You have already voted in this election.']);
    exit();
}

if ($credId !== $userRow['webauthn_id']) {
    echo json_encode(['success' => false, 'message' => 'Credential ID mismatch.']);
    exit();
}

// ─── Get election for this candidate ──────────
$cStmt = mysqli_prepare($connect, "SELECT election_id FROM candidates WHERE id = ? LIMIT 1");
mysqli_stmt_bind_param($cStmt, 'i', $candidateId);
mysqli_stmt_execute($cStmt);
$cRow = mysqli_fetch_assoc(mysqli_stmt_get_result($cStmt));

if (!$cRow) {
    echo json_encode(['success' => false, 'message' => 'Invalid candidate']);
    exit();
}
$electionId = $cRow['election_id'];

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

    // Mark voter as voted
    $markStmt = mysqli_prepare($connect, "UPDATE users SET has_voted = 1 WHERE id = ?");
    mysqli_stmt_bind_param($markStmt, 'i', $userId);
    mysqli_stmt_execute($markStmt);

    mysqli_commit($connect);

    // Delete used challenge
    $del = mysqli_prepare($connect,
        "DELETE FROM webauthn_challenges WHERE user_id = ? AND type = 'authenticate'"
    );
    mysqli_stmt_bind_param($del, 'i', $userId);
    mysqli_stmt_execute($del);

    echo json_encode(['success' => true, 'message' => 'Your vote has been cast successfully! 🎉']);
} catch (Exception $e) {
    mysqli_rollback($connect);
    echo json_encode(['success' => false, 'message' => 'Voting failed: ' . $e->getMessage()]);
}

function base64url_decode($data) {
    return base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4));
}
?>
