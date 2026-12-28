<?php
declare(strict_types=1);

/**
 * Test database helper. It always uses a separate database whose name ends in "_test".
 * It refuses to run against the application's real database.
 */
final class TestDatabase
{
    public const PASSWORD = 'TestPass123!';

    public const VOTER_A = 101;
    public const VOTER_B = 102;
    public const VOTER_C = 103;
    public const VOTER_D = 104;
    public const VOTER_E = 106;
    public const VOTER_F = 107;
    public const VOTER_UNAPPROVED = 105;
    public const GROUP_ADMIN = 201;

    public const ELECTION_OPEN = 401;
    public const ELECTION_UPCOMING = 402;
    public const ELECTION_ENDED = 403;
    public const ELECTION_CLOSED = 404;

    public const CANDIDATE_OPEN_A = 501;
    public const CANDIDATE_OPEN_B = 502;
    public const CANDIDATE_UPCOMING = 503;
    public const CANDIDATE_ENDED = 504;
    public const CANDIDATE_CLOSED = 505;

    public const USERS = [
        self::VOTER_A => ['mobile' => '9000000001', 'name' => 'Approved Voter A', 'role' => 1, 'status' => 1],
        self::VOTER_B => ['mobile' => '9000000002', 'name' => 'Approved Voter B', 'role' => 1, 'status' => 1],
        self::VOTER_C => ['mobile' => '9000000003', 'name' => 'Approved Voter C', 'role' => 1, 'status' => 1],
        self::VOTER_D => ['mobile' => '9000000004', 'name' => 'Approved Voter D', 'role' => 1, 'status' => 1],
        self::VOTER_E => ['mobile' => '9000000006', 'name' => 'Approved Voter E', 'role' => 1, 'status' => 1],
        self::VOTER_F => ['mobile' => '9000000007', 'name' => 'Approved Voter F', 'role' => 1, 'status' => 1],
        self::VOTER_UNAPPROVED => ['mobile' => '9000000005', 'name' => 'Unapproved Voter', 'role' => 1, 'status' => 0],
        self::GROUP_ADMIN => ['mobile' => '9000000010', 'name' => 'Group Admin', 'role' => 2, 'status' => 1],
    ];

    public static function rootDir(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function readEnvFile(string $path): array
    {
        $vars = [];
        if (!is_file($path)) {
            return $vars;
        }
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $vars[trim($key)] = trim($value);
        }
        return $vars;
    }

    /** Configuration comes from real environment variables first, then .env.test. */
    public static function config(): array
    {
        $file = self::readEnvFile(self::rootDir() . '/.env.test');
        $get = static function (string $key, string $default = '') use ($file): string {
            $value = getenv($key);
            if ($value !== false && $value !== '') {
                return (string) $value;
            }
            return (string) ($file[$key] ?? $default);
        };

        $name = $get('TEST_DB_NAME', 'voting_test');
        if ($name === 'voting' || !preg_match('/_test$/', $name)) {
            throw new RuntimeException("Refusing to use test database name '{$name}'. TEST_DB_NAME must end with _test.");
        }

        return [
            'host' => $get('TEST_DB_HOST', '127.0.0.1'),
            'port' => (int) $get('TEST_DB_PORT', '3306'),
            'user' => $get('TEST_DB_USER', 'root'),
            'pass' => (string) (getenv('TEST_DB_PASS') !== false ? getenv('TEST_DB_PASS') : ($file['TEST_DB_PASS'] ?? '')),
            'name' => $name,
        ];
    }

    public static function connect(bool $withDatabase = true): mysqli
    {
        $cfg = self::config();
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $withDatabase ? $cfg['name'] : '', $cfg['port']);
        $conn->set_charset('utf8mb4');
        return $conn;
    }

    /** Recreate only the test database, then load the fresh schema. */
    public static function reset(): void
    {
        $cfg = self::config();
        $name = $cfg['name'];
        $conn = self::connect(false);
        $conn->query("DROP DATABASE IF EXISTS `{$name}`");
        $conn->query("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db($name);

        $schema = (string) file_get_contents(self::rootDir() . '/evoting/database.sql');
        $schema = preg_replace('/^\s*CREATE DATABASE[^;]*;/mi', '', $schema) ?? $schema;
        $schema = preg_replace('/^\s*USE\s+`?[^;]+;/mi', '', $schema) ?? $schema;

        if (!$conn->multi_query($schema)) {
            throw new RuntimeException('Could not load schema: ' . $conn->error);
        }
        do {
            if ($result = $conn->store_result()) {
                $result->free();
            }
        } while ($conn->more_results() && $conn->next_result());
        if ($conn->errno !== 0) {
            throw new RuntimeException('Could not load schema: ' . $conn->error);
        }
        $conn->close();
    }

    /** Replace all rows with deterministic test fixtures. */
    public static function seed(): void
    {
        $conn = self::connect();
        $conn->query('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['votes', 'webauthn_credentials', 'candidates', '`groups`', 'elections', 'users', 'login_attempts', 'rate_limits', 'password_resets', 'ballots', 'election_participation'] as $table) {
            $rows = $conn->query("SHOW TABLES LIKE '{$table}'");
            if ($rows && $rows->num_rows === 0) {
                continue;
            }
            $conn->query("TRUNCATE TABLE {$table}");
        }
        $conn->query('SET FOREIGN_KEY_CHECKS = 1');

        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        $stmt = $conn->prepare(
            'INSERT INTO users (id, name, mobile, email, password, address, role, status, auth_version)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0)'
        );
        foreach (self::USERS as $id => $u) {
            $email = $u['mobile'] . '@example.test';
            $address = 'Test address';
            $stmt->bind_param('isssssii', $id, $u['name'], $u['mobile'], $email, $hash, $address, $u['role'], $u['status']);
            $stmt->execute();
        }
        $stmt->close();

        $conn->query("INSERT INTO `groups` (id, name, description, admin_id) VALUES (301, 'Test Party', 'Test group', 201)");

        $now = time();
        $fmt = static fn(int $offsetSeconds): string => date('Y-m-d H:i:s', $now + $offsetSeconds);
        $eStmt = $conn->prepare(
            'INSERT INTO elections (id, title, description, start_time, end_time, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $elections = [
            [self::ELECTION_OPEN, 'Open Test Election', 'Open for voting', $fmt(-86400), $fmt(86400), 1],
            [self::ELECTION_UPCOMING, 'Upcoming Test Election', 'Not open yet', $fmt(86400), $fmt(172800), 1],
            [self::ELECTION_ENDED, 'Ended Test Election', 'Past end time', $fmt(-172800), $fmt(-86400), 1],
            [self::ELECTION_CLOSED, 'Closed Test Election', 'Status closed', $fmt(-86400), $fmt(86400), 2],
        ];
        foreach ($elections as $row) {
            $eStmt->bind_param('issssi', $row[0], $row[1], $row[2], $row[3], $row[4], $row[5]);
            $eStmt->execute();
        }
        $eStmt->close();

        $cStmt = $conn->prepare('INSERT INTO candidates (id, name, group_id, election_id, manifesto) VALUES (?, ?, ?, ?, ?)');
        $candidates = [
            [self::CANDIDATE_OPEN_A, 'Candidate Alpha', 301, self::ELECTION_OPEN, 'Alpha manifesto'],
            [self::CANDIDATE_OPEN_B, 'Candidate Beta', 301, self::ELECTION_OPEN, 'Beta manifesto'],
            [self::CANDIDATE_UPCOMING, 'Candidate Gamma', 301, self::ELECTION_UPCOMING, 'Gamma manifesto'],
            [self::CANDIDATE_ENDED, 'Candidate Delta', 301, self::ELECTION_ENDED, 'Delta manifesto'],
            [self::CANDIDATE_CLOSED, 'Candidate Epsilon', 301, self::ELECTION_CLOSED, 'Epsilon manifesto'],
        ];
        foreach ($candidates as $row) {
            $cStmt->bind_param('isiis', $row[0], $row[1], $row[2], $row[3], $row[4]);
            $cStmt->execute();
        }
        $cStmt->close();
        $conn->close();
    }
}
