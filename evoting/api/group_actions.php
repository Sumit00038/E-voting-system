<?php
/**
 * Group admin API.
 * Roles are checked on the server. Group ownership comes from the session, not from POST.
 */
declare(strict_types=1);
require_once __DIR__ . '/../src/bootstrap.php';

$user = require_login(2, true);
$adminId = (int) $user['id'];
$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');

$writeActions = ['add_candidate', 'save_group'];
if (in_array($action, $writeActions, true)) {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        json_error('Method not allowed.', 405);
    }
    csrf_verify(true);
}

switch ($action) {
    case 'add_candidate': {
        $name = trim((string) ($_POST['name'] ?? ''));
        $manifesto = trim((string) ($_POST['manifesto'] ?? ''));
        $electionId = (int) ($_POST['election_id'] ?? 0);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            json_error('Candidate name must be between 2 and 100 characters.');
        }
        if (mb_strlen($manifesto) > 2000) {
            json_error('Manifesto is too long (maximum 2000 characters).');
        }
        if ($electionId <= 0) {
            json_error('Please choose an election.');
        }

        // Group always comes from the logged-in admin's own group.
        $gStmt = db_query('SELECT id FROM `groups` WHERE admin_id = ? LIMIT 1', 'i', [$adminId]);
        $group = $gStmt->get_result()->fetch_assoc();
        if (!$group) {
            json_error('Create your group first before adding candidates.');
        }
        $groupId = (int) $group['id'];

        $eStmt = db_query('SELECT id, start_time FROM elections WHERE id = ? LIMIT 1', 'i', [$electionId]);
        $election = $eStmt->get_result()->fetch_assoc();
        if (!$election) {
            json_error('Election not found.');
        }
        if (strtotime((string) $election['start_time']) <= time()) {
            json_error('Candidates cannot be added after voting has started.');
        }

        try {
            $photo = upload_image('photo') ?? 'default.png';
        } catch (RuntimeException $e) {
            json_error($e->getMessage());
        }

        db_query(
            'INSERT INTO candidates (name, photo, group_id, election_id, manifesto) VALUES (?, ?, ?, ?, ?)',
            'ssiis',
            [$name, $photo, $groupId, $electionId, $manifesto]
        );
        json_response(['success' => true, 'message' => 'Candidate added!']);
    }

    case 'save_group': {
        $gName = trim((string) ($_POST['name'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        if (mb_strlen($gName) < 2 || mb_strlen($gName) > 100) {
            json_error('Group name must be between 2 and 100 characters.');
        }
        if (mb_strlen($desc) > 1000) {
            json_error('Description is too long (maximum 1000 characters).');
        }

        try {
            $symbol = upload_image('symbol');
        } catch (RuntimeException $e) {
            json_error($e->getMessage());
        }

        $existing = db_query('SELECT id FROM `groups` WHERE admin_id = ? LIMIT 1', 'i', [$adminId]);
        $existRow = $existing->get_result()->fetch_assoc();

        if ($existRow) {
            if ($symbol !== null) {
                db_query(
                    'UPDATE `groups` SET name = ?, description = ?, symbol = ? WHERE admin_id = ?',
                    'sssi',
                    [$gName, $desc, $symbol, $adminId]
                );
            } else {
                db_query(
                    'UPDATE `groups` SET name = ?, description = ? WHERE admin_id = ?',
                    'ssi',
                    [$gName, $desc, $adminId]
                );
            }
        } else {
            db_query(
                'INSERT INTO `groups` (name, description, symbol, admin_id) VALUES (?, ?, ?, ?)',
                'sssi',
                [$gName, $desc, $symbol, $adminId]
            );
        }
        json_response(['success' => true, 'message' => 'Group saved!']);
    }

    case 'results': {
        $electionId = (int) ($_GET['election_id'] ?? $_POST['election_id'] ?? 0);
        if ($electionId <= 0) {
            json_error('Election is required.');
        }
        $elStmt = db_query('SELECT id, status, end_time FROM elections WHERE id = ? LIMIT 1', 'i', [$electionId]);
        $election = $elStmt->get_result()->fetch_assoc();
        if (!$election) {
            json_error('Election not found.', 404);
        }
        $closed = (int) $election['status'] === 2 || strtotime((string) $election['end_time']) < time();
        if (!$closed) {
            json_error('Results are available only after the election closes.', 403);
        }
        $stmt = db_query(
            'SELECT c.name, c.vote_count, c.photo, g.name AS group_name
             FROM candidates c
             LEFT JOIN `groups` g ON c.group_id = g.id
             WHERE c.election_id = ?
             ORDER BY c.vote_count DESC',
            'i',
            [$electionId]
        );
        $rows = [];
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['vote_count'] = (int) $r['vote_count'];
            $rows[] = $r;
        }
        json_response($rows);
    }

    case 'elections': {
        $stmt = db_query('SELECT id, title, description, start_time, end_time, status FROM elections ORDER BY start_time DESC');
        $rows = [];
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $rows[] = $r;
        }
        json_response($rows);
    }

    case 'my_candidates': {
        $stmt = db_query(
            "SELECT c.id, c.name, c.photo, c.election_id,
                    e.title AS election_title, e.status AS election_status, e.end_time,
                    CASE WHEN e.status = 2 OR e.end_time < NOW() THEN c.vote_count ELSE NULL END AS vote_count
             FROM candidates c
             JOIN elections e ON e.id = c.election_id
             JOIN `groups` g ON g.id = c.group_id
             WHERE g.admin_id = ?
             ORDER BY e.start_time DESC, c.name",
            'i',
            [$adminId]
        );
        $rows = [];
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $r['vote_count'] = $r['vote_count'] === null ? null : (int) $r['vote_count'];
            $rows[] = $r;
        }
        json_response($rows);
    }

    case 'profile': {
        json_response([
            'id' => $adminId,
            'name' => $user['name'],
            'mobile' => $user['mobile'],
            'address' => $user['address'],
            'photo' => $user['photo'],
            'role' => (int) $user['role'],
            'status' => (int) $user['status'],
        ]);
    }

    case 'my_group': {
        $stmt = db_query(
            'SELECT id, name, description, symbol, admin_id, created_at FROM `groups` WHERE admin_id = ? LIMIT 1',
            'i',
            [$adminId]
        );
        json_response($stmt->get_result()->fetch_assoc() ?? []);
    }

    default:
        json_error('Unknown action.', 400);
}
