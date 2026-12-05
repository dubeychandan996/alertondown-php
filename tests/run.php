<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Client.php';

use AlertOnDown\Client;
use AlertOnDown\Heartbeat;

$calls = [];
$mockTransport = static function (string $url, string $method, array $headers, ?string $body) use (&$calls): array {
    $calls[] = [
        'url' => $url,
        'method' => $method,
        'headers' => $headers,
        'body' => $body !== null ? json_decode($body, true) : null,
    ];
    return [200, '{"ok":true}'];
};

// 1. Heartbeat wrap success
$hb = new Heartbeat('hb_laravel_cron', 'https://alertondown.com', false, 10, $mockTransport);
$val = $hb->wrap(static fn (): string => 'synced');
assert($val === 'synced', 'Expected wrapped value');
assert($calls[0]['url'] === 'https://alertondown.com/hb/hb_laravel_cron/start');
assert($calls[1]['url'] === 'https://alertondown.com/hb/hb_laravel_cron');
assert($calls[1]['body']['status'] === 'ok');

// 2. Heartbeat wrap failure
$calls = [];
$caught = false;
try {
    $hb->wrap(static function (): void {
        throw new RuntimeException('Queue stalled');
    });
} catch (RuntimeException) {
    $caught = true;
}
assert($caught === true, 'Expected exception to rethrow');
assert($calls[1]['url'] === 'https://alertondown.com/hb/hb_laravel_cron/fail');
assert(str_contains((string) $calls[1]['body']['message'], 'Queue stalled'));

// 3. Client auth & free tool
$calls = [];
$client = new Client('aod_mcp_php', 'https://alertondown.com', 15, $mockTransport);
$client->listMonitors();
$client->checkTool('headers', 'https://alertondown.com');
assert(in_array('Authorization: Bearer aod_mcp_php', $calls[0]['headers'], true));
assert(!in_array('Authorization: Bearer aod_mcp_php', $calls[1]['headers'], true));

echo "ALL PHP SDK TESTS PASSED (3/3)\n";
