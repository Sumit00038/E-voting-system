<?php
declare(strict_types=1);

require_once __DIR__ . '/../../evoting/src/totp.php';

if (getenv('APP_KEY') === false || getenv('APP_KEY') === '') {
    putenv('APP_KEY=' . base64_encode(random_bytes(32)));
}

/** Test constants and connection helper. The shell runner seeds the *_test database. */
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
    public const GROUP_ADMIN_UNENROLLED = 202;

    /** Test-only TOTP secret (base32 of "12345678901234567890"). Not a real secret. */
    public const GROUP_ADMIN_TOTP_SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    public const GROUP_ADMIN_RECOVERY_CODE = 'A1B2-C3D4-E5F6';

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
        self::GROUP_ADMIN_UNENROLLED => ['mobile' => '9000000011', 'name' => 'Unenrolled Admin', 'role' => 2, 'status' => 1],
    ];

    public static function connect(bool $withDatabase = true): mysqli
    {
        $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
        $port = (int) (getenv('TEST_DB_PORT') ?: 3306);
        $user = getenv('TEST_DB_USER') ?: 'root';
        $pass = (string) (getenv('TEST_DB_PASS') ?: '');
        $name = getenv('TEST_DB_NAME') ?: 'voting_test';
        if ($name === 'voting' || !preg_match('/_test$/', $name)) {
            throw new RuntimeException("Refusing to use test database name '{$name}'. TEST_DB_NAME must end with _test.");
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn = new mysqli($host, $user, $pass, $withDatabase ? $name : '', $port);
        $conn->set_charset('utf8mb4');
        return $conn;
    }

    public static function totpNow(int $offsetSteps = 0): string
    {
        return totp_code(self::GROUP_ADMIN_TOTP_SECRET, intdiv(time(), 30) + $offsetSteps);
    }
}

require_once __DIR__ . '/HttpTestClient.php';
