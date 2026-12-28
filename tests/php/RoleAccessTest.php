<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class RoleAccessTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = getenv('TEST_BASE_URL') ?: 'http://localhost:8091';
    }

    public function testVoterCannotCallGroupAdminActions(): void
    {
        $client = new HttpClient($this->base);
        $login = $client->login(TestDatabase::USERS[TestDatabase::VOTER_A]['mobile'], 1);
        $this->assertSame(302, $login['status']);
        $dashboard = $client->get('/voter/dashboard.php');
        $token = $client->csrfFrom($dashboard['body']);

        $api = $client->get('/api/group_actions.php?action=profile');
        $this->assertSame(403, $api['status']);
        $this->assertStringContainsString('Access denied', $api['body']);

        $write = $client->post(
            '/api/group_actions.php',
            ['action' => 'save_group', 'name' => 'Voter Tried To Change Group'],
            ['X-CSRF-Token: ' . $token]
        );
        $this->assertSame(403, $write['status']);

        $groupPage = $client->get('/group/dashboard.php');
        $this->assertSame(302, $groupPage['status'], 'A voter must not open the group dashboard.');
        $this->assertStringContainsString('index.php', $groupPage['location']);

        $conn = TestDatabase::connect();
        $name = $conn->query('SELECT name FROM `groups` WHERE id = 301')->fetch_assoc()['name'];
        $this->assertSame('Test Party', $name);
    }

    public function testGroupAdminCannotCallVoterActions(): void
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
        $token = $client->csrfFrom($dashboard['body']);

        $info = $client->get('/api/voter_info.php');
        $this->assertSame(403, $info['status']);
        $this->assertStringContainsString('Access denied', $info['body']);

        $challenge = $client->postJson('/api/webauthn/auth_challenge.php', [], ['X-CSRF-Token: ' . $token]);
        $this->assertSame(403, $challenge['status']);
        $this->assertStringContainsString('Access denied', $challenge['body']);

        $voterPage = $client->get('/voter/dashboard.php');
        $this->assertSame(302, $voterPage['status'], 'A group admin must not open the voter dashboard.');
        $this->assertStringContainsString('index.php', $voterPage['location']);
    }

    public function testGuestsAreRejectedFromProtectedApis(): void
    {
        $client = new HttpClient($this->base);
        $info = $client->get('/api/voter_info.php');
        $this->assertSame(401, $info['status']);
        $group = $client->get('/api/group_actions.php?action=profile');
        $this->assertSame(401, $group['status']);
        $challenge = $client->postJson('/api/webauthn/auth_challenge.php', []);
        $this->assertSame(401, $challenge['status']);
    }

    public function testSystemAdminActionsAreNotAvailableToVoterOrGroupAdmin(): void
    {
        $this->markTestSkipped('No system admin panel or system admin action endpoints exist in this repository, so there are no system admin actions to test.');
    }
}
