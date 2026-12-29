<?php
/**
 * CLI: export the public anchor record and ballot list for one election.
 *
 *   php evoting/bin/anchor_data.php 404 > election-404.json
 *
 * The output has no names, mobile numbers, voter IDs or email addresses.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/bootstrap.php';

$electionId = isset($argv[1]) ? (int) $argv[1] : 0;
if ($electionId <= 0) {
    fwrite(STDERR, "Usage: php evoting/bin/anchor_data.php <election_id>\n");
    exit(2);
}

try {
    $export = anchor_election_export($electionId);
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}

echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
