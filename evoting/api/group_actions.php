<?php
include("connect.php");

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 2) {
    http_response_code(403);
    json_response(['success' => false, 'message' => 'Access denied']);
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {

    // ─── Add candidate ─────────────────────────
    case 'add_candidate':
        $name        = sanitize($connect, $_POST['name'] ?? '');
        $manifesto   = sanitize($connect, $_POST['manifesto'] ?? '');
        $electionId  = intval($_POST['election_id'] ?? 0);
        $groupId     = intval($_POST['group_id'] ?? 0);

        $photo = 'default.png';
        if (!empty($_FILES['photo']['name'])) {
            $ext     = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
            $allowed = ['jpg','jpeg','png','gif'];
            if (in_array($ext, $allowed)) {
                $newName = time() . '_' . rand(100,999) . '.' . $ext;
                move_uploaded_file($_FILES['photo']['tmp_name'], '../uploads/' . $newName);
                $photo = $newName;
            }
        }

        $stmt = mysqli_prepare($connect,
            "INSERT INTO candidates (name, photo, group_id, election_id, manifesto) VALUES (?,?,?,?,?)"
        );
        mysqli_stmt_bind_param($stmt, 'ssiis', $name, $photo, $groupId, $electionId, $manifesto);

        if (mysqli_stmt_execute($stmt)) {
            json_response(['success' => true, 'message' => 'Candidate added!']);
        } else {
            json_response(['success' => false, 'message' => mysqli_error($connect)]);
        }
        break;

    // ─── Create/update group ───────────────────
    case 'save_group':
        $gName = sanitize($connect, $_POST['name'] ?? '');
        $desc  = sanitize($connect, $_POST['description'] ?? '');
        $adminId = $_SESSION['user_id'];

        $existing = mysqli_prepare($connect, "SELECT id FROM groups WHERE admin_id = ? LIMIT 1");
        mysqli_stmt_bind_param($existing, 'i', $adminId);
        mysqli_stmt_execute($existing);
        $existRow = mysqli_fetch_assoc(mysqli_stmt_get_result($existing));

        $symbol = null;
        if (!empty($_FILES['symbol']['name'])) {
            $ext = strtolower(pathinfo($_FILES['symbol']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg','jpeg','png','gif'])) {
                $newName = 'sym_' . time() . '.' . $ext;
                move_uploaded_file($_FILES['symbol']['tmp_name'], '../uploads/' . $newName);
                $symbol = $newName;
            }
        }

        if ($existRow) {
            if ($symbol) {
                $stmt = mysqli_prepare($connect, "UPDATE groups SET name=?, description=?, symbol=? WHERE admin_id=?");
                mysqli_stmt_bind_param($stmt, 'sssi', $gName, $desc, $symbol, $adminId);
            } else {
                $stmt = mysqli_prepare($connect, "UPDATE groups SET name=?, description=? WHERE admin_id=?");
                mysqli_stmt_bind_param($stmt, 'ssi', $gName, $desc, $adminId);
            }
        } else {
            $stmt = mysqli_prepare($connect,
                "INSERT INTO groups (name, description, symbol, admin_id) VALUES (?,?,?,?)"
            );
            mysqli_stmt_bind_param($stmt, 'sssi', $gName, $desc, $symbol, $adminId);
        }

        if (mysqli_stmt_execute($stmt)) {
            json_response(['success' => true, 'message' => 'Group saved!']);
        } else {
            json_response(['success' => false, 'message' => mysqli_error($connect)]);
        }
        break;

    // ─── Get results ───────────────────────────
    case 'results':
        $electionId = intval($_GET['election_id'] ?? 0);
        $stmt = mysqli_prepare($connect,
            "SELECT c.name, c.vote_count, c.photo, g.name AS group_name
             FROM candidates c
             LEFT JOIN groups g ON c.group_id = g.id
             WHERE c.election_id = ?
             ORDER BY c.vote_count DESC"
        );
        mysqli_stmt_bind_param($stmt, 'i', $electionId);
        mysqli_stmt_execute($stmt);
        $rows = [];
        $result = mysqli_stmt_get_result($stmt);
        while ($r = mysqli_fetch_assoc($result)) $rows[] = $r;
        json_response($rows);
        break;

    // ─── Get elections ─────────────────────────
    case 'elections':
        $result = mysqli_query($connect, "SELECT * FROM elections ORDER BY start_time DESC");
        $rows = [];
        while ($r = mysqli_fetch_assoc($result)) $rows[] = $r;
        json_response($rows);
        break;

    // ─── Get user profile ──────────────────────
    case 'profile':
        $id   = $_SESSION['user_id'];
        $stmt = mysqli_prepare($connect, "SELECT id, name, mobile, address, photo, role, status FROM users WHERE id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $id);
        mysqli_stmt_execute($stmt);
        $user = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        json_response($user);
        break;

    // ─── Get my group ──────────────────────────
    case 'my_group':
        $adminId = $_SESSION['user_id'];
        $stmt = mysqli_prepare($connect, "SELECT * FROM groups WHERE admin_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'i', $adminId);
        mysqli_stmt_execute($stmt);
        $grp = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        json_response($grp ?? []);
        break;

    default:
        json_response(['success' => false, 'message' => 'Unknown action']);
}
?>
