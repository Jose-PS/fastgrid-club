<?php

declare(strict_types=1);

namespace App\Integration\Server\Data;

use App\Enums\AccSessionType;

/** Form of the ACC agent; an empty password means an open server. */
final readonly class AccConfig
{
    /**
     * @param  list<AccSession>  $sessions
     */
    public function __construct(
        public string $serverName,
        #[\SensitiveParameter] public string $password,
        public string $track,
        public string $carGroup,
        public int $maxCarSlots,
        public int $ambientTemp,
        public float $cloudLevel,
        public float $rain,
        public int $weatherRandomness,
        public int $preRaceWaitingTimeSeconds,
        public int $sessionOverTimeSeconds,
        public array $sessions,
    ) {}

    /**
     * @param  array<string, mixed>  $form
     */
    public static function fromForm(array $form): self
    {
        $sessions = [];

        foreach ((array) ($form['sessions'] ?? []) as $session) {
            $type = is_array($session) ? AccSessionType::tryFrom((string) ($session['sessionType'] ?? '')) : null;

            if ($type === null) {
                continue;
            }

            $sessions[] = new AccSession(
                $type,
                (int) ($session['sessionDurationMinutes'] ?? 0),
                (int) ($session['hourOfDay'] ?? 0),
                (int) ($session['dayOfWeekend'] ?? 1),
                (int) ($session['timeMultiplier'] ?? 1),
            );
        }

        return new self(
            (string) ($form['serverName'] ?? ''),
            (string) ($form['password'] ?? ''),
            (string) ($form['track'] ?? ''),
            (string) ($form['carGroup'] ?? ''),
            (int) ($form['maxCarSlots'] ?? 0),
            (int) ($form['ambientTemp'] ?? 0),
            (float) ($form['cloudLevel'] ?? 0),
            (float) ($form['rain'] ?? 0),
            (int) ($form['weatherRandomness'] ?? 0),
            (int) ($form['preRaceWaitingTimeSeconds'] ?? 0),
            (int) ($form['sessionOverTimeSeconds'] ?? 0),
            $sessions,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toForm(): array
    {
        return [
            'serverName' => $this->serverName,
            'password' => $this->password,
            'track' => $this->track,
            'carGroup' => $this->carGroup,
            'maxCarSlots' => $this->maxCarSlots,
            'ambientTemp' => $this->ambientTemp,
            'cloudLevel' => $this->cloudLevel,
            'rain' => $this->rain,
            'weatherRandomness' => $this->weatherRandomness,
            'preRaceWaitingTimeSeconds' => $this->preRaceWaitingTimeSeconds,
            'sessionOverTimeSeconds' => $this->sessionOverTimeSeconds,
            'sessions' => array_map(fn (AccSession $session): array => $session->toForm(), $this->sessions),
        ];
    }

    public function withPassword(#[\SensitiveParameter] string $password): self
    {
        return new self(
            $this->serverName,
            $password,
            $this->track,
            $this->carGroup,
            $this->maxCarSlots,
            $this->ambientTemp,
            $this->cloudLevel,
            $this->rain,
            $this->weatherRandomness,
            $this->preRaceWaitingTimeSeconds,
            $this->sessionOverTimeSeconds,
            $this->sessions,
        );
    }

    public function hasSession(AccSessionType $type): bool
    {
        foreach ($this->sessions as $session) {
            if ($session->sessionType === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['password' => '[redacted]'] + get_object_vars($this);
    }
}
