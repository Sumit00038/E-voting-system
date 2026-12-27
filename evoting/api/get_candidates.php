<?php
/**
 * JSON: candidate list.
 * Voters: only for an active election that is open now; no vote counts.
 * Group admins: any election; vote counts only after the election has closed.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

$user = require_login(null, true);
$role = (int) $user['role'];
$electionId = (int) ($_GET['election_id'] ?? 0);

if ($electionId > 0) {
    $elStmt = db_query(
        'SELECT id, status, start_time, end_time FROM elections WHERE id = ? LIMIT 1',
        'i',
        [$electionId]
    );
    $election = $elStmt->get_result()->fetch_assoc();
    if (!$election) {
        json_error('Election not found.', 404);
    }

    $now = time();
    $isOpen = (int) $election['status'] === 1
        && strtotime((string) $election['start_time']) <= $now
        && strtotime((string) $election['end_time']) >= $now;

    if ($role !== 2) {
        if (!$isOpen) {
            json_error('Election is not active.', 403);
        }
        $stmt = db_query(
            'SELECT c.id, c.name, c.photo, c.manifesto, c.election_id,
                    g.name AS group_name, g.symbol AS group_symbol
             FROM candidates c
             LEFT JOIN `groups` g ON c.group_id = g.id
             WHERE c.election_id = ?
             ORDER BY c.name',
            'i',
            [$electionId]
        );
    } else {
        $showVotes = (int) $election['status'] === 2 || strtotime((string) $election['end_time']) < $now;
        $voteCol = $showVotes ? 'c.vote_count' : 'NULL';
        $stmt = db_query(
            "SELECT c.id, c.name, c.photo, c.manifesto, c.election_id, c.group_id,
                    {$voteCol} AS vote_count,
                    g.name AS group_name, g.symbol AS group_symbol
             FROM candidates c
             LEFT JOIN `groups` g ON c.group_id = g.id
             WHERE c.election_id = ?
             ORDER BY c.name",
            'i',
            [$electionId]
        );
    }

    $rows = [];
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        if ($role === 2 && $r['vote_count'] !== null) {
            $r['vote_count'] = (int) $r['vote_count'];
        }
        $rows[] = $r;
    }
    json_response($rows);
}

// No election_id: list active elections that are open now.
$stmt = db_query(
    "SELECT e.id, e.title, e.description, e.start_time, e.end_time,
            (SELECT COUNT(*) FROM candidates WHERE election_id = e.id) AS candidate_count
     FROM elections e
     WHERE e.status = 1 AND e.start_time <= NOW() AND e.end_time >= NOW()
     ORDER BY e.start_time DESC"
);
$rows = [];
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $rows[] = $r;
}
json_response($rows);
