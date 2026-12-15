<?php

declare(strict_types=1);

use App\Support\WelcomeMessage;

const WELCOME_VOTE = "Vote next week's track at fastgrid.club";

it('gives the record, its holder, the personal best and the gap', function () {
    $message = new WelcomeMessage('Ana', 'Ferrari 296 GT3', 'Imola GP', 102345, 'Luis', false, 103050);

    expect($message->text())->toBe('Welcome Ana! Ferrari 296 GT3 @ Imola GP record: 1:42.345 (Luis). Your best: 1:43.050 (+0.705). '.WELCOME_VOTE);
});

it('adapts the text to what is known', function (WelcomeMessage $message, string $expected) {
    expect($message->text())->toBe($expected);
})->with([
    'hidden holder' => [fn () => new WelcomeMessage('Ana', 'Ferrari 296 GT3', 'Imola GP', 102345, null, false, 165000), 'Welcome Ana! Ferrari 296 GT3 @ Imola GP record: 1:42.345. Your best: 2:45.000 (+1:02.655). '.WELCOME_VOTE],
    'record holder' => [fn () => new WelcomeMessage('Ana', 'Ferrari 296 GT3', 'Imola GP', 102345, 'Ana', true, 102345), 'Welcome Ana! Ferrari 296 GT3 @ Imola GP record: 1:42.345 (Ana). You hold the record! '.WELCOME_VOTE],
    'no own lap' => [fn () => new WelcomeMessage('Ana', 'Ferrari 296 GT3', 'Imola GP', 102345, 'Luis'), 'Welcome Ana! Ferrari 296 GT3 @ Imola GP record: 1:42.345 (Luis). '.WELCOME_VOTE],
    'no record' => [fn () => new WelcomeMessage('Ana', 'Ferrari 296 GT3', 'Imola GP'), 'Welcome Ana! No record yet with the Ferrari 296 GT3 here, set the first one! '.WELCOME_VOTE],
    'unknown car or track' => [fn () => new WelcomeMessage("  Ana\n"), 'Welcome Ana! '.WELCOME_VOTE],
]);

it('drops the gap, the holder and the personal best in that order, then shortens the car', function (int $carLength, string $contains, array $missing) {
    $text = (new WelcomeMessage('Ana', str_repeat('C', $carLength), 'Imola GP', 102345, 'Luis', false, 103050))->text();

    expect(mb_strlen($text))->toBeLessThanOrEqual(200)
        ->and($text)->toContain($contains)
        ->and($text)->toEndWith('. '.WELCOME_VOTE)
        ->and($text)->not->toContain(...$missing);
})->with([
    'everything fits at exactly 200' => [81, '(Luis). Your best: 1:43.050 (+0.705).', ['...']],
    'without gap' => [90, '(Luis). Your best: 1:43.050.', ['(+']],
    'without holder' => [97, 'record: 1:42.345. Your best: 1:43.050.', ['(+', 'Luis']],
    'without personal best' => [118, 'record: 1:42.345.', ['(+', 'Luis', 'Your best', '...']],
    'with a shortened car' => [119, 'C... @ Imola GP record: 1:42.345.', ['(+', 'Luis', 'Your best']],
]);

it('keeps the vote call when not even a shortened car fits', function () {
    expect((new WelcomeMessage('Ana', 'Ferrari', str_repeat('T', 190), 102345))->text())->toBe('Welcome Ana! '.WELCOME_VOTE)
        ->and((new WelcomeMessage(str_repeat('A', 200)))->text())->toBe('Welcome! '.WELCOME_VOTE);
});
