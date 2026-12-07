<?php

declare(strict_types=1);

namespace App\Integration\Server\Data;

use App\Enums\AccSessionType;

final readonly class AccSession
{
    public function __construct(
        public AccSessionType $sessionType,
        public int $sessionDurationMinutes,
        public int $hourOfDay,
        public int $dayOfWeekend,
        public int $timeMultiplier,
    ) {}

    /**
     * @return array{hourOfDay: int, dayOfWeekend: int, timeMultiplier: int, sessionType: string, sessionDurationMinutes: int}
     */
    public function toForm(): array
    {
        return [
            'hourOfDay' => $this->hourOfDay,
            'dayOfWeekend' => $this->dayOfWeekend,
            'timeMultiplier' => $this->timeMultiplier,
            'sessionType' => $this->sessionType->value,
            'sessionDurationMinutes' => $this->sessionDurationMinutes,
        ];
    }
}
