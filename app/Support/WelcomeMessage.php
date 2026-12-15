<?php

declare(strict_types=1);

namespace App\Support;

final readonly class WelcomeMessage
{
    public const MAX_LENGTH = 200;

    private const VOTE = "Vote next week's track at fastgrid.club";

    private const ELLIPSIS = '...';

    public function __construct(
        private ?string $driver,
        private ?string $car = null,
        private ?string $track = null,
        private ?int $recordMs = null,
        private ?string $holder = null,
        private bool $holdsRecord = false,
        private ?int $bestMs = null,
    ) {}

    public function text(): string
    {
        $car = $this->clean($this->car);

        if ($car === '' || $this->clean($this->track) === '') {
            return $this->greetingOnly();
        }

        foreach ([[true, true, true], [false, true, true], [false, false, true], [false, false, false]] as [$gap, $holder, $best]) {
            $text = $this->compose($car, $gap, $holder, $best);

            if (mb_strlen($text) <= self::MAX_LENGTH) {
                return $text;
            }
        }

        $available = self::MAX_LENGTH - mb_strlen($this->compose('', false, false, false)) - mb_strlen(self::ELLIPSIS);

        return $available > 0
            ? $this->compose(rtrim(mb_substr($car, 0, $available)).self::ELLIPSIS, false, false, false)
            : $this->greetingOnly();
    }

    private function compose(string $car, bool $withGap, bool $withHolder, bool $withBest): string
    {
        if ($this->recordMs === null) {
            return $this->greeting()." No record yet with the {$car} here, set the first one! ".self::VOTE;
        }

        $holder = $withHolder ? $this->clean($this->holder) : '';
        $record = " {$car} @ {$this->clean($this->track)} record: {$this->lapTime($this->recordMs)}".($holder === '' ? '' : " ({$holder})").'.';

        return $this->greeting().$record.($withBest ? $this->personal($this->recordMs, $withGap) : '').' '.self::VOTE;
    }

    private function personal(int $recordMs, bool $withGap): string
    {
        if ($this->holdsRecord) {
            return ' You hold the record!';
        }

        if ($this->bestMs === null) {
            return '';
        }

        return " Your best: {$this->lapTime($this->bestMs)}".($withGap ? " (+{$this->gap($this->bestMs - $recordMs)})" : '').'.';
    }

    private function greetingOnly(): string
    {
        $text = $this->greeting().' '.self::VOTE;

        return mb_strlen($text) <= self::MAX_LENGTH ? $text : 'Welcome! '.self::VOTE;
    }

    private function greeting(): string
    {
        $driver = $this->clean($this->driver);

        return $driver === '' ? 'Welcome!' : "Welcome {$driver}!";
    }

    private function clean(?string $text): string
    {
        return trim((string) preg_replace('/[\p{C}\s]+/u', ' ', (string) $text));
    }

    private function lapTime(int $milliseconds): string
    {
        return sprintf('%d:%02d.%03d', intdiv($milliseconds, 60000), intdiv($milliseconds % 60000, 1000), $milliseconds % 1000);
    }

    private function gap(int $milliseconds): string
    {
        return $milliseconds < 60000
            ? sprintf('%d.%03d', intdiv($milliseconds, 1000), $milliseconds % 1000)
            : $this->lapTime($milliseconds);
    }
}
