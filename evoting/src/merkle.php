<?php
/**
 * Canonical Merkle root and result hash for closed-election anchoring.
 *
 * The Merkle leaves contain ballot row data without voter data: vote ID,
 * candidate ID, election ID and vote time. Only the root and result hash leave
 * this server. No name, mobile number, voter ID, email or ballot choice is
 * written on-chain.
 */
declare(strict_types=1);

const ANCHOR_BALLOT_PREFIX = 'evoting-ballot-v1';
const ANCHOR_MERKLE_PREFIX = 'evoting-merkle-v1';
const ANCHOR_RESULT_PREFIX = 'evoting-result-v1';

function anchor_sha256(string $data): string
{
    return hash('sha256', $data, true);
}

function anchor_hex(string $bytes): string
{
    return '0x' . bin2hex($bytes);
}

function anchor_ballot_leaf(int $electionId, int $voteId, int $candidateId, int $votedAtEpoch): string
{
    $line = implode('|', [
        ANCHOR_BALLOT_PREFIX,
        (string) $electionId,
        (string) $voteId,
        (string) $candidateId,
        (string) $votedAtEpoch,
    ]);
    return anchor_sha256($line);
}

/**
 * @param string[] $leaves Binary 32-byte leaves in canonical vote-ID order.
 */
function anchor_merkle_root_from_leaves(int $electionId, array $leaves): string
{
    if ($leaves === []) {
        return anchor_hex(anchor_sha256(ANCHOR_MERKLE_PREFIX . '|' . $electionId . '|empty'));
    }
    $level = array_values($leaves);
    while (count($level) > 1) {
        $next = [];
        $count = count($level);
        for ($i = 0; $i < $count; $i += 2) {
            $left = $level[$i];
            $right = ($i + 1 < $count) ? $level[$i + 1] : $left;
            $next[] = anchor_sha256($left . $right);
        }
        $level = $next;
    }
    return anchor_hex($level[0]);
}

/**
 * @param array<int, array{vote_id:int|string,candidate_id:int|string,voted_at:int|string}> $ballots
 */
function anchor_compute_merkle_root(int $electionId, array $ballots): string
{
    usort($ballots, static fn(array $a, array $b): int => (int) $a['vote_id'] <=> (int) $b['vote_id']);
    $leaves = [];
    foreach ($ballots as $ballot) {
        $leaves[] = anchor_ballot_leaf(
            $electionId,
            (int) $ballot['vote_id'],
            (int) $ballot['candidate_id'],
            (int) $ballot['voted_at']
        );
    }
    return anchor_merkle_root_from_leaves($electionId, $leaves);
}

/**
 * @param array<int, array{candidate_id:int|string,vote_count:int|string}> $results
 */
function anchor_compute_result_hash(int $electionId, array $results): string
{
    usort($results, static fn(array $a, array $b): int => (int) $a['candidate_id'] <=> (int) $b['candidate_id']);
    $parts = [];
    foreach ($results as $row) {
        $parts[] = (int) $row['candidate_id'] . ':' . (int) $row['vote_count'];
    }
    $line = ANCHOR_RESULT_PREFIX . '|' . $electionId . '|' . implode('|', $parts);
    return anchor_hex(anchor_sha256($line));
}

/**
 * Build the public export for one election. This has no voter data.
 *
 * @return array<string, mixed>
 */
function anchor_election_export(int $electionId): array
{
    $elStmt = db_query(
        'SELECT id, title, status, start_time, end_time FROM elections WHERE id = ? LIMIT 1',
        'i',
        [$electionId]
    );
    $election = $elStmt->get_result()->fetch_assoc();
    if (!$election) {
        throw new RuntimeException('Election not found.');
    }

    $closed = (int) $election['status'] === 2 || strtotime((string) $election['end_time']) < time();

    $ballots = [];
    $vStmt = db_query(
        'SELECT id, candidate_id, UNIX_TIMESTAMP(voted_at) AS voted_at FROM votes WHERE election_id = ? ORDER BY id ASC',
        'i',
        [$electionId]
    );
    $res = $vStmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $ballots[] = [
            'vote_id' => (int) $row['id'],
            'candidate_id' => (int) $row['candidate_id'],
            'voted_at' => (int) $row['voted_at'],
        ];
    }

    $results = [];
    $cStmt = db_query(
        'SELECT id AS candidate_id, vote_count FROM candidates WHERE election_id = ? ORDER BY id ASC',
        'i',
        [$electionId]
    );
    $cres = $cStmt->get_result();
    while ($row = $cres->fetch_assoc()) {
        $results[] = [
            'candidate_id' => (int) $row['candidate_id'],
            'vote_count' => (int) $row['vote_count'],
        ];
    }

    return [
        'election_id' => (int) $election['id'],
        'title' => (string) $election['title'],
        'closed' => $closed,
        'ballot_count' => count($ballots),
        'merkle_root' => anchor_compute_merkle_root((int) $election['id'], $ballots),
        'result_hash' => anchor_compute_result_hash((int) $election['id'], $results),
        'ballots' => $ballots,
        'results' => $results,
    ];
}
