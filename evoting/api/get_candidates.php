<?php
include("connect.php");
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Not authenticated']);
    exit();
}

$isGroupAdmin = isset($_SESSION['user_role']) && $_SESSION['user_role'] == 2;
$electionId   = intval($_GET['election_id'] ?? 0);

if ($electionId) {
    // Voters can only see candidates of an active election that is open now.
    // Group admins can still load candidates of any election to manage them.
    if (!$isGroupAdmin) {
        $activeStmt = mysqli_prepare($connect,
            "SELECT id FROM elections
             WHERE id = ? AND status = 1 AND start_time <= NOW() AND end_time >= NOW()
             LIMIT 1"
        );
        mysqli_stmt_bind_param($activeStmt, 'i', $electionId);
        mysqli_stmt_execute($activeStmt);
        $activeRow = mysqli_fetch_assoc(mysqli_stmt_get_result($activeStmt));

        if (!$activeRow) {
            http_response_code(403);
            echo json_encode(['error' => 'Election is not active']);
            exit();
        }
    }

    $stmt = mysqli_prepare($connect,
        "SELECT c.id, c.name, c.photo, c.manifesto, c.vote_count,
                g.name AS group_name, g.symbol AS group_symbol
         FROM candidates c
         LEFT JOIN groups g ON c.group_id = g.id
         WHERE c.election_id = ?
         ORDER BY c.name"
    );
    mysqli_stmt_bind_param($stmt, 'i', $electionId);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
} else {
    // Get active elections that are open now
    $stmt = mysqli_prepare($connect,
        "SELECT e.*, 
                (SELECT COUNT(*) FROM candidates WHERE election_id = e.id) as candidate_count
         FROM elections e
         WHERE e.status = 1 AND e.start_time <= NOW() AND e.end_time >= NOW()
         ORDER BY e.start_time DESC"
    );
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
}

$rows = [];
while ($r = mysqli_fetch_assoc($result)) {
    $rows[] = $r;
}

echo json_encode($rows);
?>
