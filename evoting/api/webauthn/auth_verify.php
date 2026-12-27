<?php
/**
 * WebAuthn authentication — Step 2: verify the assertion with web-auth/webauthn-lib,
 * check election rules, and cast one vote per election for this voter.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

use Webauthn\AuthenticatorAssertionResponse;
use Webauthn\AuthenticatorAssertionResponseValidator;
use Webauthn\CredentialRecord;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialRequestOptions;

$user = require_login(1, true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_error('Method not allowed.', 405);
}
csrf_verify(true);

$userId = (int) $user['id'];
$input = read_json_body();
$candidateId = (int) ($input['candidate_id'] ?? 0);
if ($candidateId <= 0) {
    json_error('No candidate selected.');
}

$storedOptions = $_SESSION['webauthn_request_options'] ?? null;
// Options are single use: remove them before verification.
unset($_SESSION['webauthn_request_options']);
if (!is_string($storedOptions) || $storedOptions === '') {
    json_error('Voting session expired. Please try again.');
}

try {
    $serializer = webauthn_serializer();
    /** @var PublicKeyCredentialRequestOptions $options */
    $options = $serializer->deserialize($storedOptions, PublicKeyCredentialRequestOptions::class, 'json');
    /** @var PublicKeyCredential $credential */
    $credential = $serializer->denormalize($input, PublicKeyCredential::class);

    if (!$credential->response instanceof AuthenticatorAssertionResponse) {
        json_error('Invalid authentication response.', 400);
    }

    $credentialIdB64 = base64url_encode($credential->rawId);
    $row = wc_find_by_credential_id($credentialIdB64);
    if (!$row || (int) $row['user_id'] !== $userId) {
        json_error('Passkey not recognised. Set up your passkey again.', 400);
    }

    /** @var CredentialRecord $record */
    $record = $serializer->deserialize((string) $row['data'], CredentialRecord::class, 'json');

    $validator = AuthenticatorAssertionResponseValidator::create(webauthn_factory()->requestCeremony());
    $updatedRecord = $validator->check(
        $record,
        $credential->response,
        $options,
        webauthn_rp_id(),
        (string) $userId
    );
} catch (Throwable $e) {
    app_log('webauthn', 'Assertion failed: ' . $e->getMessage(), ['user_id' => $userId]);
    json_error('Passkey verification failed. Please try again.', 400);
}

// ─── Candidate and election window ─────────────
$cStmt = db_query(
    'SELECT c.election_id, e.status, e.start_time, e.end_time
     FROM candidates c
     JOIN elections e ON e.id = c.election_id
     WHERE c.id = ? LIMIT 1',
    'i',
    [$candidateId]
);
$cRow = $cStmt->get_result()->fetch_assoc();
if (!$cRow) {
    json_error('Invalid candidate.');
}
if ((int) $cRow['status'] !== 1) {
    json_error('This election is not active.');
}
$now = time();
$start = strtotime((string) $cRow['start_time']);
$end = strtotime((string) $cRow['end_time']);
if ($start === false || $end === false || $now < $start || $now > $end) {
    json_error('Voting is closed for this election.');
}
$electionId = (int) $cRow['election_id'];

// ─── One vote per election for this voter ──────
$vCheck = db_query(
    'SELECT id FROM votes WHERE voter_id = ? AND election_id = ? LIMIT 1',
    'ii',
    [$userId, $electionId]
);
if ($vCheck->get_result()->fetch_assoc()) {
    json_error('You have already voted in this election.');
}

// ─── Cast vote (single transaction) ────────────
$db = db();
$db->begin_transaction();
try {
    db_query(
        'INSERT INTO votes (voter_id, candidate_id, election_id) VALUES (?, ?, ?)',
        'iii',
        [$userId, $candidateId, $electionId]
    );
    db_query(
        'UPDATE candidates SET vote_count = vote_count + 1 WHERE id = ?',
        'i',
        [$candidateId]
    );
    // Save the updated credential (new sign counter).
    wc_update_record($updatedRecord);
    $db->commit();

    json_response(['success' => true, 'message' => 'Your vote has been recorded. Results appear after the election closes.']);
} catch (Throwable $e) {
    $db->rollback();
    $isDuplicate = ($e->getCode() == 1062) || (stripos($e->getMessage(), 'Duplicate') !== false);
    app_log('vote', 'Vote failed: ' . $e->getMessage(), ['user_id' => $userId, 'election_id' => $electionId]);
    echo json_encode([
        'success' => false,
        'message' => $isDuplicate ? 'You have already voted in this election.' : 'Voting failed. Please try again.',
    ]);
}
