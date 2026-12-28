<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = getenv('TEST_BASE_URL') ?: 'http://localhost:8091';
    }

    public function testLoginAndRegistrationWithoutCsrfAreRejected(): void
    {
        $client = new HttpClient($this->base);
        $client->get('/index.php');
        $login = $client->post('/api/login.php', [
            'mobile' => TestDatabase::USERS[TestDatabase::VOTER_A]['mobile'],
            'password' => TestDatabase::PASSWORD,
            'role' => '1',
        ]);
        $this->assertSame(403, $login['status'], 'Login without a CSRF token must be rejected.');
        $dashboard = $client->get('/voter/dashboard.php');
        $this->assertSame(302, $dashboard['status'], 'Rejected login must not create a session.');

        $conn = TestDatabase::connect();
        $before = (int) $conn->query('SELECT COUNT(*) AS c FROM users')->fetch_assoc()['c'];

        $anon = new HttpClient($this->base);
        $anon->get('/register.php');
        $register = $anon->post('/api/register.php', [
            'name' => 'No Token User',
            'mobile' => '9000099999',
            'email' => 'notoken@example.test',
            'password' => TestDatabase::PASSWORD,
            'cpassword' => TestDatabase::PASSWORD,
            'address' => 'Test',
        ]);
        $this->assertSame(403, $register['status'], 'Registration without a CSRF token must be rejected.');
        $after = (int) $conn->query('SELECT COUNT(*) AS c FROM users')->fetch_assoc()['c'];
        $this->assertSame($before, $after, 'Rejected registration must not add a user.');
    }

    public function testGroupAdminWriteRejectsMissingAndWrongCsrf(): void
    {
        $client = new HttpClient($this->base);
        TestDatabase::connect()->query('UPDATE admin_mfa SET last_totp_step = NULL WHERE user_id = ' . TestDatabase::GROUP_ADMIN);
        $login = $client->login(TestDatabase::USERS[TestDatabase::GROUP_ADMIN]['mobile'], 2);
        $this->assertSame(302, $login['status']);
        $this->assertStringContainsString('admin_mfa.php', $login['location']);
        $mfa = $client->completeAdminMfa();
        $this->assertSame(302, $mfa['status']);
        $this->assertStringContainsString('group/dashboard.php', $mfa['location']);

        $dashboard = $client->get('/group/dashboard.php');
        $this->assertSame(200, $dashboard['status']);
        $token = $client->csrfFrom($dashboard['body']);

        $missing = $client->post('/api/group_actions.php', ['action' => 'save_group', 'name' => 'Missing Token Group']);
        $this->assertSame(403, $missing['status']);
        $wrong = $client->post(
            '/api/group_actions.php',
            ['action' => 'save_group', 'name' => 'Wrong Token Group'],
            ['X-CSRF-Token: wrong-token']
        );
        $this->assertSame(403, $wrong['status']);

        $conn = TestDatabase::connect();
        $name = $conn->query('SELECT name FROM `groups` WHERE id = 301')->fetch_assoc()['name'];
        $this->assertSame('Test Party', $name, 'Rejected group writes must not change the group.');

        // Control: the same write succeeds with the valid token.
        try {
            $valid = $client->post('/api/group_actions.php', [
                'csrf_token' => $token,
                'action' => 'save_group',
                'name' => 'Valid Token Group',
            ]);
            $this->assertSame(200, $valid['status']);
            $data = json_decode($valid['body'], true);
            $this->assertTrue($data['success'] ?? false, 'The valid CSRF token must be accepted.');
        } finally {
            $conn->query("UPDATE `groups` SET name = 'Test Party' WHERE id = 301");
        }
    }

    public function testVoterWriteEndpointsRejectMissingAndWrongCsrf(): void
    {
        $client = new HttpClient($this->base);
        $login = $client->login(TestDatabase::USERS[TestDatabase::VOTER_A]['mobile'], 1);
        $this->assertSame(302, $login['status']);
        $dashboard = $client->get('/voter/dashboard.php');
        $this->assertSame(200, $dashboard['status']);
        $token = $client->csrfFrom($dashboard['body']);

        $conn = TestDatabase::connect();
        $votesBefore = (int) $conn->query('SELECT COUNT(*) AS c FROM votes')->fetch_assoc()['c'];

        foreach (['/api/webauthn/auth_challenge.php', '/api/webauthn/auth_verify.php', '/api/webauthn/register_challenge.php', '/api/webauthn/revoke.php'] as $path) {
            $missing = $client->postJson($path, ['candidate_id' => TestDatabase::CANDIDATE_OPEN_A]);
            $this->assertSame(403, $missing['status'], "{$path} must reject a missing CSRF token.");
            $decode = json_decode($missing['body'], true);
            $this->assertFalse($decode['success'] ?? true, "{$path} must report failure without CSRF.");

            $wrong = $client->postJson($path, ['candidate_id' => TestDatabase::CANDIDATE_OPEN_A], ['X-CSRF-Token: wrong-token']);
            $this->assertSame(403, $wrong['status'], "{$path} must reject a wrong CSRF token.");
        }

        // Control: valid CSRF reaches the authentication challenge, which rejects the missing passkey.
        $valid = $client->postJson('/api/webauthn/auth_challenge.php', [], ['X-CSRF-Token: ' . $token]);
        $this->assertSame(400, $valid['status']);
        $this->assertStringContainsString('No passkey set up', $valid['body']);

        $votesAfter = (int) $conn->query('SELECT COUNT(*) AS c FROM votes')->fetch_assoc()['c'];
        $this->assertSame($votesBefore, $votesAfter, 'Rejected CSRF requests must not save votes.');
        $this->assertSame(0, (int) $conn->query('SELECT COUNT(*) AS c FROM votes WHERE voter_id = ' . TestDatabase::VOTER_A)->fetch_assoc()['c']);
    }
}
