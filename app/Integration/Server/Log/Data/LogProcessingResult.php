<?php

declare(strict_types=1);

namespace App\Integration\Server\Log\Data;

final readonly class LogProcessingResult
{
    /**
     * @param  list<AttributedLap>  $laps
     * @param  list<LoggedSession>  $sessions
     * @param  list<SeenDriver>  $drivers
     * @param  list<DriverJoined>  $joins
     * @param  list<LapCorrection>  $corrections  for laps stored by an earlier run
     */
    public function __construct(
        public array $laps,
        public array $sessions,
        public array $drivers,
        public LogMetrics $metrics,
        public array $joins = [],
        public array $corrections = [],
    ) {}

    public function withoutDriver(?string $steamId): self
    {
        if ($steamId === null) {
            return $this;
        }

        $isOther = static fn (AttributedLap|SeenDriver|DriverJoined $entry): bool => $entry->steamId !== $steamId;

        return new self(
            array_values(array_filter($this->laps, $isOther)),
            $this->sessions,
            array_values(array_filter($this->drivers, $isOther)),
            $this->metrics,
            array_values(array_filter($this->joins, $isOther)),
            $this->corrections,
        );
    }
}
