<?php

declare(strict_types=1);

namespace App\Integration\Server;

use App\Integration\Server\Data\LiveDriver;
use App\Integration\Server\Data\LiveSnapshot;
use App\Integration\Server\Data\LogEvent;
use App\Integration\Server\Data\LogEvents;
use App\Integration\Server\Data\LogTail;
use App\Integration\Server\Data\OperationResult;
use App\Integration\Server\Data\ServerStatusReport;
use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Transport shared by the drivers that talk to the proton-game-server agent API. */
abstract class GameAgentDriver
{
    protected const CONNECT_TIMEOUT = 3;

    protected const READ_TIMEOUT = 8;

    protected const APPLY_TIMEOUT = 30;

    protected const RETRY_DELAYS_MS = [200, 400];

    protected const PANEL_TEXT_LIMIT = 300;

    protected const SECRET_KEY_PATTERN = '/pass|secret|token/i';

    protected const REDACTED = '[redacted]';

    /**
     * @var list<string>
     */
    protected array $formSecrets = [];

    public function __construct(
        protected readonly Server $server,
        protected readonly string $baseUrl,
        #[\SensitiveParameter] protected readonly ?string $token,
        protected readonly ServerCircuitBreaker $breaker,
    ) {}

    abstract protected function label(): string;

    public function status(): ServerStatusReport
    {
        $data = $this->read('status', '/api/server/status');

        return new ServerStatusReport(
            (bool) ($data['running'] ?? false),
            (string) ($data['state'] ?? 'unknown'),
            isset($data['last_exit_code']) ? (int) $data['last_exit_code'] : null,
        );
    }

    public function live(): LiveSnapshot
    {
        $data = $this->read('live', '/api/server/live');

        return new LiveSnapshot((bool) ($data['running'] ?? false), (int) ($data['players'] ?? 0), $this->liveDrivers($data));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<LiveDriver>
     */
    protected function liveDrivers(array $data): array
    {
        return array_map(
            fn (array $driver): LiveDriver => new LiveDriver(
                (string) ($driver['car'] ?? ''),
                (string) ($driver['name'] ?? ''),
                isset($driver['number']) ? (int) $driver['number'] : null,
                (int) ($driver['laps'] ?? 0),
                isset($driver['last_lap_ms']) ? (int) $driver['last_lap_ms'] : null,
                isset($driver['best_lap_ms']) ? (int) $driver['best_lap_ms'] : null,
            ),
            array_values(array_filter((array) ($data['drivers'] ?? []), 'is_array')),
        );
    }

    public function logTail(int $lines): LogTail
    {
        $data = $this->read('logs', '/api/server/logs', ['tail' => max(1, $lines)]);

        $text = (string) ($data['lines'] ?? '');

        if ($text === '') {
            return new LogTail([]);
        }

        $all = explode("\n", $text);

        if (end($all) === '') {
            array_pop($all);
        }

        return new LogTail($all);
    }

    public function logEvents(int $afterId, int $limit): LogEvents
    {
        $data = $this->read('events', '/api/server/events', ['after' => max(0, $afterId), 'limit' => min(5000, max(1, $limit))]);

        $events = [];

        foreach ((array) ($data['events'] ?? []) as $event) {
            if (is_array($event) && isset($event['id'], $event['line'])) {
                $events[] = new LogEvent((int) $event['id'], (string) $event['line']);
            }
        }

        return new LogEvents(
            $events,
            isset($data['first_id']) ? (int) $data['first_id'] : null,
            isset($data['last_id']) ? (int) $data['last_id'] : null,
        );
    }

    public function start(): OperationResult
    {
        try {
            $response = $this->send('start', 'POST', '/api/server/start', [], [], false, self::READ_TIMEOUT);
        } catch (ServerDriverException $exception) {
            return new OperationResult(false, $exception->getMessage());
        }

        return $this->operationResult('start', 'started', $response);
    }

    /** Chat is best effort: it bypasses send() so its failures never reach the circuit breaker. */
    public function sendChat(string $message): OperationResult
    {
        try {
            $response = $this->pending(false, self::READ_TIMEOUT)->post('/api/chat', ['message' => $message]);
        } catch (ConnectionException $exception) {
            return new OperationResult(false, "{$this->label()} chat: ".($this->isTimeout($exception) ? 'timeout' : 'connection failed'));
        }

        return $response->json('sent') === true
            ? new OperationResult(true, 'sent')
            : new OperationResult(false, "{$this->label()} chat: HTTP {$response->status()}");
    }

    protected function operationResult(string $operation, string $okMessage, Response $response): OperationResult
    {
        if ($response->json('ok') === true) {
            return new OperationResult(true, $okMessage);
        }

        $reason = $this->panelReason($response) ?? 'rejected by panel';

        return new OperationResult(false, "{$this->label()} {$operation}: {$reason}");
    }

    protected function panelReason(Response $response): ?string
    {
        $error = $this->panelError($response);

        if ($error !== null) {
            return $error;
        }

        $warnings = array_filter(
            (array) $response->json('warnings'),
            fn (mixed $warning): bool => is_string($warning) && trim($warning) !== '',
        );

        return $warnings === [] ? null : $this->panelText(implode('; ', $warnings));
    }

    protected function panelError(Response $response): ?string
    {
        $error = $response->json('error');

        if (! is_string($error) || trim($error) === '') {
            return null;
        }

        return $this->panelText(trim($error));
    }

    protected function panelText(string $text): string
    {
        $secrets = array_filter(
            [$this->token, ...$this->formSecrets],
            fn (?string $secret): bool => $secret !== null && $secret !== '',
        );

        usort($secrets, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return mb_substr(str_replace($secrets, self::REDACTED, $text), 0, self::PANEL_TEXT_LIMIT);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @return list<string>
     */
    protected function collectSecrets(array $data): array
    {
        $secrets = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                array_push($secrets, ...$this->collectSecrets($value));
            } elseif (is_string($value) && $value !== '' && is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key) === 1) {
                $secrets[] = $value;
            }
        }

        return $secrets;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    protected function read(string $operation, string $path, array $query = []): array
    {
        $data = $this->send($operation, 'GET', $path, $query, [], true, self::READ_TIMEOUT)->json();

        if (! is_array($data)) {
            $this->breaker->recordFailure($this->server);

            throw $this->failure($operation, 'invalid response');
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>  $body
     */
    protected function send(string $operation, string $method, string $path, array $query, array $body, bool $retry, int $timeout): Response
    {
        try {
            $response = $this->pending($retry, $timeout)->send($method, $path, $method === 'GET' ? ['query' => $query] : ['json' => $body]);
        } catch (ConnectionException $exception) {
            $this->breaker->recordFailure($this->server);

            throw $this->failure($operation, $this->isTimeout($exception) ? 'timeout' : 'connection failed');
        } catch (RequestException $exception) {
            $this->breaker->recordFailure($this->server);

            throw $this->failure($operation, 'HTTP '.$exception->response->status());
        }

        if ($response->failed()) {
            $this->breaker->recordFailure($this->server);

            $error = $this->panelError($response);

            throw $this->failure($operation, 'HTTP '.$response->status().($error === null ? '' : ": {$error}"));
        }

        $this->breaker->recordSuccess($this->server);

        return $response;
    }

    private function pending(bool $retry, int $timeout): PendingRequest
    {
        $pending = Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->connectTimeout(self::CONNECT_TIMEOUT)
            ->timeout($timeout);

        if ($this->token !== null && $this->token !== '') {
            $pending = $pending->withToken($this->token);
        }

        if ($retry) {
            $pending = $pending->retry(
                self::RETRY_DELAYS_MS,
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
            );
        }

        return $pending;
    }

    private function isTimeout(ConnectionException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'timed out') || str_contains($message, 'error 28');
    }

    protected function failure(string $operation, string $reason): ServerDriverException
    {
        return new ServerDriverException("{$this->label()} {$operation}: {$reason}");
    }
}
