<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AdminMfaTest extends TestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = getenv('TEST_BASE_URL') ?: 'http://localhost:8091';
    }

    private function adminMobile(): string
    {
        return TestDatabase::USERS[TestDatabase::GROUP_ADMIN]['mobile'];
    }

    public function testAdminPasswordAloneDoesNotGrantAccess(): void
    {
        $client = new HttpClient($this->base);
        $login = $client->login($this->adminMobile(), 2);
        $this->assertSame(302, $login['status']);
        $this->assertStringContainsString('admin_mfa.php', $login['location']);

        $dashboard = $client->get('/group/dashboard.php');
        $this->assertSame(302, $dashboard['status'], 'Admin must not enter the dashboard before the second factor.');

        $api = $client->get('/api/group_actions.php?action=profile');
        $this->assertSame(401, $api['status'], 'The password step alone must not create an admin session.');
    }

    public function testWrongCodeThenValidTotpThenReplayIsRejected(): void
    {
        $client = new HttpClient($this->base);
        $login = $client->login($this->adminMobile(), 2);
        $this->assertSame(302, $login['status']);
        $this->assertStringContainsString('admin_mfa.php', $login['location']);

        $wrong = $client->completeAdminMfa('000000');
        $this->assertSame(302, $wrong['status']);
        $this->assertStringContainsString('admin_mfa.php', $wrong['location']);
        $this->assertSame(302, $client->get('/group/dashboard.php')['status']);

        $code = TestDatabase::totpNow();
        $good = $client->completeAdminMfa($code);
        $this->assertSame(302, $good['status']);
        $this->assertStringContainsString('group/dashboard.php', $good['location']);
        $this->assertSame(200, $client->get('/group/dashboard.php')['status']);

        // Same TOTP code cannot be used for a second login in the same time step.
        $replayClient = new HttpClient($this->base);
        $replayClient->login($this->adminMobile(), 2);
        $replay = $replayClient->completeAdminMfa($code);
        $this->assertSame(302, $replay['status']);
        $this->assertStringContainsString('admin_mfa.php', $replay['location']);
        $this->assertSame(302, $replayClient->get('/group/dashboard.php')['status']);
    }

    public function testRecoveryCodeWorksOnce(): void
    {
        $client = new HttpClient($this->base);
        $client->login($this->adminMobile(), 2);
        $first = $client->completeAdminMfa(TestDatabase::GROUP_ADMIN_RECOVERY_CODE);
        $this->assertSame(302, $first['status']);
        $this->assertStringContainsString('group/dashboard.php', $first['location']);
        $this->assertSame(200, $client->get('/group/dashboard.php')['status']);

        $again = new HttpClient($this->base);
        $again->login($this->adminMobile(), 2);
        $second = $again->completeAdminMfa(TestDatabase::GROUP_ADMIN_RECOVERY_CODE);
        $this->assertSame(302, $second['status']);
        $this->assertStringContainsString('admin_mfa.php', $second['location']);
        $this->assertSame(302, $again->get('/group/dashboard.php')['status']);
    }

    public function testAdminWithoutEnrollmentCannotSignIn(): void
    {
        $client = new HttpClient($this->base);
        $login = $client->login(TestDatabase::USERS[TestDatabase::GROUP_ADMIN_UNENROLLED]['mobile'], 2);
        $this->assertSame(302, $login['status']);
        $this->assertStringContainsString('index.php', $login['location']);
        $this->assertSame(302, $client->get('/group/dashboard.php')['status']);
    }

    public function testMfaVerifyRejectsMissingCsrf(): void
    {
        $client = new HttpClient($this->base);
        $client->login($this->adminMobile(), 2);
        $page = $client->get('/admin_mfa.php');
        $this->assertSame(200, $page['status']);
        $response = $client->post('/api/admin_mfa_verify.php', ['code' => TestDatabase::totpNow()]);
        $this->assertSame(403, $response['status']);
        $this->assertSame(302, $client->get('/group/dashboard.php')['status']);
    }
}
