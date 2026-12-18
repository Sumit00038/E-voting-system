<?php
/**
 * JSON: current voter profile and active (open) elections with per-election vote status.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

$user = require_login(1, true);
$userId = (int) $user['id'];

$out = [
    'id' => $userId,
    'name' => $user['name'],
    'mobile' => $user['mobile'],
    'address' => $user['address'],
    'photo' => $user['photo'],
    'role' => (int) $user['role'],
    'status' => (int) $user['status'],
    'has_fingerprint' => wc_count_active($userId) > 0,
];

$stmt = db_query(
    "SELECT e.id, e.title, e.description, e.start_time, e.end_time,
            EXISTS(SELECT 1 FROM votes v WHERE v.election_id = e.id AND v.voter_id = ?) AS has_voted
     FROM elections e
     WHERE e.status = 1 AND e.start_time <= NOW() AND e.end_time >= NOW()
     ORDER BY e.start_time DESC",
    'i',
    [$userId]
);
$res = $stmt->get_result();
$elections = [];
while ($r = $res->fetch_assoc()) {
    $r['has_voted'] = (int) $r['has_voted'];
    $elections[] = $r;
}

json_response(['user' => $out, 'elections' => $elections]);
