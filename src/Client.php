<?php

declare(strict_types=1);

namespace AlertOnDown;

use RuntimeException;
use Throwable;

final class AlertOnDownException extends RuntimeException
{
    public function __construct(string $message, public readonly int $statusCode = 0, public readonly mixed $body = null)
    {
        parent::__construct($message, $statusCode);
    }
}

final class Heartbeat
{
    private string $hbUrl;
    /** @var callable|null */
    private $transport;

    public function __construct(
        string $tokenOrUrl,
        string $baseUrl = 'https://alertondown.com',
        private readonly bool $swallowErrors = true,
        private readonly int $timeoutSec = 10,
        ?callable $transport = null
    ) {
        $trimmed = rtrim(trim($tokenOrUrl), '/');
        if (str_starts_with($trimmed, 'http://') || str_starts_with($trimmed, 'https://')) {
            $this->hbUrl = $trimmed;
        } else {
            $this->hbUrl = rtrim($baseUrl, '/') . '/hb/' . rawurlencode($trimmed);
        }
        $this->transport = $transport;
    }

    /** @return array<string, mixed>|null */
    private function send(string $suffix, array $payload): ?array
    {
        $url = $this->hbUrl . $suffix;
        $json = json_encode($payload, JSON_THROW_ON_ERROR);
        try {
            [$status, $raw] = $this->execute($url, 'POST', ['Content-Type: application/json', 'User-Agent: alertondown-php/1.0.0'], $json);
            $decoded = $raw !== '' ? json_decode($raw, true) : ['ok' => true];
            if ($status >= 400) {
                throw new AlertOnDownException((string) ($decoded['error'] ?? "Heartbeat HTTP {$status}"), $status, $decoded);
            }
            return is_array($decoded) ? $decoded : ['ok' => true];
        } catch (Throwable $e) {
            if (!$this->swallowErrors) {
                throw $e;
            }
            return null;
        }
    }

    /** @return array{0: int, 1: string} */
    private function execute(string $url, string $method, array $headers, ?string $body): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($url, $method, $headers, $body);
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $this->timeoutSec,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            throw new AlertOnDownException("cURL transport error: {$err}");
        }
        return [$status, (string) $raw];
    }

    public function start(): ?array
    {
        return $this->send('/start', ['status' => 'start']);
    }

    public function ping(?int $durationMs = null, ?string $message = null): ?array
    {
        $payload = ['status' => 'ok', 'exitCode' => 0];
        if ($durationMs !== null) {
            $payload['durationMs'] = max(1, $durationMs);
        }
        if ($message !== null && $message !== '') {
            $payload['message'] = substr($message, 0, 500);
        }
        return $this->send('', $payload);
    }

    public function fail(int $exitCode = 1, ?int $durationMs = null, ?string $message = null): ?array
    {
        $payload = ['status' => 'fail', 'exitCode' => $exitCode === 0 ? 1 : $exitCode];
        if ($durationMs !== null) {
            $payload['durationMs'] = max(1, $durationMs);
        }
        if ($message !== null && $message !== '') {
            $payload['message'] = substr($message, 0, 500);
        }
        return $this->send('/fail', $payload);
    }

    /**
     * Execute a callable with automatic /start, durationMs on success, or /fail on throw.
     *
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public function wrap(callable $fn): mixed
    {
        $this->start();
        $started = hrtime(true);
        try {
            $result = $fn();
            $durMs = max(1, (int) round((hrtime(true) - $started) / 1_000_000));
            $this->ping($durMs);
            return $result;
        } catch (Throwable $e) {
            $durMs = max(1, (int) round((hrtime(true) - $started) / 1_000_000));
            $this->fail(1, $durMs, get_class($e) . ': ' . $e->getMessage());
            throw $e;
        }
    }
}

final class Client
{
    private string $apiKey;
    private string $baseUrl;
    /** @var callable|null */
    private $transport;

    public function __construct(
        ?string $apiKey = null,
        string $baseUrl = 'https://alertondown.com',
        private readonly int $timeoutSec = 15,
        ?callable $transport = null
    ) {
        $this->apiKey = trim($apiKey ?? (getenv('ALERTONDOWN_API_KEY') ?: ''));
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->transport = $transport;
    }

    /** @return array<string, mixed> */
    public function request(string $path, string $method = 'GET', ?array $body = null, bool $auth = true): array
    {
        $headers = ['Content-Type: application/json', 'User-Agent: alertondown-php/1.0.0'];
        if ($auth) {
            if ($this->apiKey === '') {
                throw new AlertOnDownException('Missing AlertOnDown API key.', 401);
            }
            $headers[] = 'Authorization: Bearer ' . $this->apiKey;
        }
        $jsonBody = $body !== null ? json_encode($body, JSON_THROW_ON_ERROR) : null;

        if ($this->transport !== null) {
            [$status, $raw] = ($this->transport)($this->baseUrl . $path, $method, $headers, $jsonBody);
        } else {
            $ch = curl_init($this->baseUrl . $path);
            curl_setopt_array($ch, [
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $this->timeoutSec,
            ]);
            if ($jsonBody !== null) {
                curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonBody);
            }
            $raw = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $err = curl_error($ch);
            curl_close($ch);
            if ($raw === false) {
                throw new AlertOnDownException("cURL error: {$err}");
            }
            $raw = (string) $raw;
        }

        $decoded = $raw !== '' ? json_decode($raw, true) : [];
        if ($status >= 400) {
            throw new AlertOnDownException((string) ($decoded['error'] ?? "HTTP {$status}"), $status, $decoded);
        }
        return is_array($decoded) ? $decoded : ['raw' => $raw];
    }

    public function listMonitors(): array
    {
        return $this->request('/api/v1/monitors');
    }

    public function recordDeploy(string $title, ?string $version = null, string $environment = 'production'): array
    {
        $payload = ['title' => $title, 'environment' => $environment];
        if ($version !== null && $version !== '') {
            $payload['version'] = $version;
        }
        return $this->request('/api/v1/deploys', 'POST', $payload);
    }

    public function checkTool(string $mode, string $target): array
    {
        return $this->request('/api/v1/tools/check', 'POST', ['mode' => $mode, 'target' => $target], false);
    }

    public function heartbeat(string $tokenOrUrl): Heartbeat
    {
        return new Heartbeat($tokenOrUrl, $this->baseUrl, true, 10, $this->transport);
    }
}
