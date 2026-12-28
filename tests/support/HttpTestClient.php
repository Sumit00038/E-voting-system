<?php
declare(strict_types=1);

/** Small curl client with a cookie jar. It does not follow redirects unless asked. */
final class HttpClient
{
    private string $cookieFile;
    private string $base;

    public function __construct(string $base)
    {
        $this->base = rtrim($base, '/');
        $this->cookieFile = tempnam(sys_get_temp_dir(), 'evoting-cookie-') ?: (sys_get_temp_dir() . '/evoting-cookie');
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    /** @return array{status:int, headers:string, body:string, location:string} */
    public function request(string $method, string $path, array $fields = [], array $headers = [], ?array $json = null, bool $follow = false): array
    {
        $ch = curl_init($this->base . $path);
        $responseHeaders = '';
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_COOKIEJAR => $this->cookieFile,
            CURLOPT_COOKIEFILE => $this->cookieFile,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $responseHeaders .= $line;
                return strlen($line);
            },
            CURLOPT_TIMEOUT => 20,
        ]);

        if ($json !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json));
        } elseif ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        if ($headers) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }

        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            throw new RuntimeException('HTTP request failed: ' . $error);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);

        $location = '';
        if (preg_match('/^Location:\s*(.+)$/mi', $responseHeaders, $m)) {
            $location = trim($m[1]);
        }
        return ['status' => $status, 'headers' => $responseHeaders, 'body' => (string) $body, 'location' => $location];
    }

    public function get(string $path, bool $follow = false): array
    {
        return $this->request('GET', $path, [], [], null, $follow);
    }

    public function post(string $path, array $fields = [], array $headers = [], bool $follow = false): array
    {
        return $this->request('POST', $path, $fields, $headers, null, $follow);
    }

    public function postJson(string $path, array $data = [], array $headers = [], bool $follow = false): array
    {
        return $this->request('POST', $path, [], $headers, $data, $follow);
    }

    public function csrfFrom(string $html): string
    {
        if (!preg_match('/name="csrf_token"\s+value="([a-f0-9]+)"/', $html, $m)) {
            throw new RuntimeException('CSRF token not found in page.');
        }
        return $m[1];
    }

    public function login(string $mobile, int $role, string $password = TestDatabase::PASSWORD): array
    {
        $page = $this->get('/index.php');
        $token = $this->csrfFrom($page['body']);
        return $this->post('/api/login.php', [
            'csrf_token' => $token,
            'mobile' => $mobile,
            'password' => $password,
            'role' => (string) $role,
        ]);
    }

    /** Submit the admin second factor after the password step. */
    public function completeAdminMfa(?string $code = null): array
    {
        $page = $this->get('/admin_mfa.php');
        $token = $this->csrfFrom($page['body']);
        return $this->post('/api/admin_mfa_verify.php', [
            'csrf_token' => $token,
            'code' => $code ?? TestDatabase::totpNow(),
        ]);
    }
}
