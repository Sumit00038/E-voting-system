<?php
/**
 * Read-only Sepolia anchor client for the verify page and PHPUnit tests.
 * This file never signs a transaction and never reads a wallet private key.
 */
declare(strict_types=1);

const ANCHOR_GET_RECORD_SELECTOR = '0x03e9e609';
const ANCHOR_EVENT_TOPIC = '0x114ed6823ab57bd95b39c1c3cddc305cfee7beb343cf6b50af54b4be822d1ab7';

function anchor_uint_word(int $value): string
{
    return str_pad(dechex(max(0, $value)), 64, '0', STR_PAD_LEFT);
}

/**
 * @param array<int, mixed> $params
 * @return mixed
 */
function anchor_rpc_call(string $method, array $params)
{
    $url = trim((string) config('anchor_rpc_url'));
    if ($url === '') {
        throw new RuntimeException('Anchor RPC URL is not configured.');
    }
    $payload = json_encode([
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => $method,
        'params' => $params,
    ], JSON_UNESCAPED_SLASHES);

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('Could not start the RPC request.');
    }
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $body = curl_exec($ch);
    $error = curl_error($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('RPC request failed: ' . $error);
    }
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException('RPC HTTP status ' . $status . '.');
    }
    $decoded = json_decode((string) $body, true);
    if (!is_array($decoded) || isset($decoded['error'])) {
        $message = is_array($decoded) && isset($decoded['error']['message'])
            ? (string) $decoded['error']['message']
            : 'Invalid RPC response.';
        throw new RuntimeException('RPC error: ' . $message);
    }
    return $decoded['result'] ?? null;
}

function anchor_valid_address(string $value): bool
{
    return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', $value);
}

function anchor_valid_tx_hash(string $value): bool
{
    return (bool) preg_match('/^0x[0-9a-fA-F]{64}$/', $value);
}

/**
 * Find the transaction that published this election. Uses only public chain data.
 */
function anchor_find_publish_tx(int $electionId): ?string
{
    $contract = strtolower((string) config('anchor_contract_address'));
    $latestHex = anchor_rpc_call('eth_blockNumber', []);
    if (!is_string($latestHex)) {
        return null;
    }
    $latest = (int) hexdec($latestHex);
    $start = max(0, (int) config('anchor_deploy_block'));
    // Avoid scanning the whole chain when the deployment block was not set.
    if ($start === 0 && $latest > 200000) {
        return null;
    }

    $electionTopic = '0x' . anchor_uint_word($electionId);
    $step = 5000;
    for ($cursor = $start; $cursor <= $latest; $cursor += $step) {
        $end = min($latest, $cursor + $step - 1);
        $logs = anchor_rpc_call('eth_getLogs', [[
            'address' => $contract,
            'fromBlock' => '0x' . dechex($cursor),
            'toBlock' => '0x' . dechex($end),
            'topics' => [ANCHOR_EVENT_TOPIC, $electionTopic],
        ]]);
        if (is_array($logs) && $logs !== []) {
            $last = $logs[count($logs) - 1];
            $hash = is_array($last) ? (string) ($last['transactionHash'] ?? '') : '';
            return anchor_valid_tx_hash($hash) ? $hash : null;
        }
    }
    return null;
}

/**
 * Read one election record from Sepolia.
 *
 * @return array<string, mixed>
 */
function anchor_get_onchain_record(int $electionId): array
{
    $result = [
        'configured' => false,
        'published' => false,
        'merkle_root' => null,
        'ballot_count' => null,
        'result_hash' => null,
        'publisher' => null,
        'published_at' => null,
        'tx_hash' => null,
        'error' => null,
    ];

    $contract = trim((string) config('anchor_contract_address'));
    $rpcUrl = trim((string) config('anchor_rpc_url'));
    if ($contract === '' || $rpcUrl === '' || !anchor_valid_address($contract)) {
        $result['error'] = 'not_configured';
        return $result;
    }
    $result['configured'] = true;

    try {
        $data = ANCHOR_GET_RECORD_SELECTOR . anchor_uint_word($electionId);
        $raw = anchor_rpc_call('eth_call', [['to' => strtolower($contract), 'data' => $data], 'latest']);
        if (!is_string($raw) || !preg_match('/^0x[0-9a-fA-F]+$/', $raw)) {
            throw new RuntimeException('Invalid contract response.');
        }
        $hex = substr($raw, 2);
        if (strlen($hex) < 6 * 64) {
            throw new RuntimeException('Short contract response.');
        }
        $words = str_split(substr($hex, 0, 6 * 64), 64);
        $exists = hexdec($words[0]) === 1;
        if (!$exists) {
            return $result;
        }

        $result['published'] = true;
        $result['merkle_root'] = '0x' . strtolower($words[1]);
        $result['ballot_count'] = (int) hexdec($words[2]);
        $result['result_hash'] = '0x' . strtolower($words[3]);
        $result['publisher'] = '0x' . strtolower(substr($words[4], 24));
        $result['published_at'] = (int) hexdec($words[5]);
        $result['tx_hash'] = anchor_find_publish_tx($electionId);
    } catch (Throwable $e) {
        app_log('anchor', 'Chain read failed: ' . $e->getMessage());
        $result['published'] = false;
        $result['error'] = 'unavailable';
    }
    return $result;
}

/**
 * Compare the app record with the on-chain record.
 *
 * @param array<string, mixed> $app
 * @param array<string, mixed> $chain
 * @return array{status:string,message:string,checks:array<string,bool>}
 */
function anchor_compare(array $app, array $chain): array
{
    if (empty($chain['configured'])) {
        return [
            'status' => 'not_configured',
            'message' => 'The blockchain record is not configured on this server yet.',
            'checks' => [],
        ];
    }
    if (!empty($chain['error'])) {
        return [
            'status' => 'error',
            'message' => 'The blockchain record could not be read right now. Try again later.',
            'checks' => [],
        ];
    }
    if (empty($chain['published'])) {
        return [
            'status' => 'not_published',
            'message' => 'This election is closed, but its record has not been published to Sepolia yet.',
            'checks' => [],
        ];
    }

    $appRoot = strtolower((string) ($app['merkle_root'] ?? ''));
    $chainRoot = strtolower((string) ($chain['merkle_root'] ?? ''));
    $appResult = strtolower((string) ($app['result_hash'] ?? ''));
    $chainResult = strtolower((string) ($chain['result_hash'] ?? ''));

    $checks = [
        'merkle_root' => $appRoot !== '' && hash_equals($chainRoot, $appRoot),
        'ballot_count' => (int) ($app['ballot_count'] ?? -1) === (int) ($chain['ballot_count'] ?? -2),
        'result_hash' => $appResult !== '' && hash_equals($chainResult, $appResult),
    ];
    $ok = !in_array(false, $checks, true);

    return [
        'status' => $ok ? 'verified' : 'mismatch',
        'message' => $ok
            ? 'The app record matches the published on-chain record.'
            : 'The app record does not match the published on-chain record. Stored election data may have changed.',
        'checks' => $checks,
    ];
}

function anchor_tx_url(?string $txHash): ?string
{
    if (!is_string($txHash) || !anchor_valid_tx_hash($txHash)) {
        return null;
    }
    return rtrim((string) config('anchor_explorer_url'), '/') . '/tx/' . $txHash;
}

function anchor_address_url(): ?string
{
    $contract = trim((string) config('anchor_contract_address'));
    if (!anchor_valid_address($contract)) {
        return null;
    }
    return rtrim((string) config('anchor_explorer_url'), '/') . '/address/' . strtolower($contract);
}
