<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../evoting/src/totp.php';
require_once __DIR__ . '/../../evoting/vendor/autoload.php';
require_once __DIR__ . '/../../evoting/src/webauthn.php';

if (!function_exists('config')) {
    function config(?string $key = null): mixed
    {
        $cfg = $GLOBALS['deploy_test_config'] ?? [];
        return $key === null ? $cfg : ($cfg[$key] ?? null);
    }
}

final class DeployConfigTest extends TestCase
{
    public function testTotpMatchesRfc6238Vector(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890"
        $this->assertSame('94287082', totp_code($secret, 1, 8));
        $this->assertSame('287082', totp_code($secret, 1, 6));
        $this->assertSame(1, totp_verify($secret, '287082', 59));
        $this->assertNull(totp_verify($secret, '000000', 59));
    }

    public function testProductionDisablesDebugAndUsesConfiguredWebAuthnValues(): void
    {
        $env = [
            'APP_ENV' => 'production',
            'APP_DEBUG' => 'true',
            'APP_URL' => 'https://vote.example.test',
            'WEBAUTHN_RP_ID' => 'vote.example.test',
            'WEBAUTHN_ORIGIN' => 'https://vote.example.test',
            'APP_KEY' => '',
        ];
        $old = [];
        foreach ($env as $key => $value) {
            $old[$key] = getenv($key);
            putenv($key . '=' . $value);
        }
        try {
            $cfg = require __DIR__ . '/../../evoting/config/config.php';
            $this->assertFalse($cfg['app_debug'], 'Production must never display detailed errors.');
            $this->assertSame('vote.example.test', $cfg['webauthn_rp_id']);
            $this->assertSame('https://vote.example.test', $cfg['webauthn_origin']);
        } finally {
            foreach ($old as $key => $value) {
                putenv($value === false ? $key : $key . '=' . $value);
            }
        }
    }

    public function testWebAuthnRpIdIgnoresHostHeader(): void
    {
        $GLOBALS['deploy_test_config'] = [
            'app_env' => 'production',
            'webauthn_rp_id' => 'vote.example.test',
            'webauthn_origin' => 'https://vote.example.test',
        ];
        $oldHost = $_SERVER['HTTP_HOST'] ?? null;
        $_SERVER['HTTP_HOST'] = 'attacker.example';
        try {
            $this->assertSame('vote.example.test', webauthn_rp_id());
            $this->assertSame('https://vote.example.test', webauthn_origin());
            webauthn_assert_config();
        } finally {
            if ($oldHost === null) {
                unset($_SERVER['HTTP_HOST']);
            } else {
                $_SERVER['HTTP_HOST'] = $oldHost;
            }
        }
    }

    public function testProductionRequiresHttpsOrigin(): void
    {
        $GLOBALS['deploy_test_config'] = [
            'app_env' => 'production',
            'webauthn_rp_id' => 'vote.example.test',
            'webauthn_origin' => 'http://vote.example.test',
        ];
        $this->expectException(RuntimeException::class);
        webauthn_assert_config();
    }
}
