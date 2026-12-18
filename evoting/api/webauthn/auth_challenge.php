<?php
/**
 * WebAuthn authentication — Step 1: create request options.
 * POST only, CSRF protected. Options are stored in the session and are single use.
 */
declare(strict_types=1);
require_once __DIR__ . '/../../src/bootstrap.php';

use Webauthn\PublicKeyCredentialRequestOptions;

$user = require_login(1, true);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_error('Method not allowed.', 405);
}
csrf_verify(true);

$userId = (int) $user['id'];
if (!rate_limit_allow('webauthn_auth:' . $userId, 60, 600)) {
    json_error('Too many attempts. Please wait a few minutes and try again.', 429);
}

$rows = wc_user_active_rows($userId);
if (!$rows) {
    json_error('No fingerprint registered. Please register your fingerprint first.', 400);
}

$allowCredentials = [];
foreach ($rows as $row) {
    try {
        $record = wc_deserialize((string) $row['data']);
        $allowCredentials[] = $record->getPublicKeyCredentialDescriptor();
    } catch (Throwable $e) {
        app_log('webauthn', 'Could not read stored credential: ' . $e->getMessage());
    }
}
if (!$allowCredentials) {
    json_error('No fingerprint registered. Please register your fingerprint first.', 400);
}

$options = PublicKeyCredentialRequestOptions::create(
    random_bytes(32),
    webauthn_rp_id(),
    $allowCredentials,
    PublicKeyCredentialRequestOptions::USER_VERIFICATION_REQUIREMENT_REQUIRED,
    60000
);

$json = webauthn_serializer()->serialize($options, 'json');
$_SESSION['webauthn_request_options'] = $json;

header('Content-Type: application/json; charset=utf-8');
echo $json;
