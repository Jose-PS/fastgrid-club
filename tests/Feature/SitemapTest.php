<?php

declare(strict_types=1);

use App\Models\Server;

test('the sitemap lists both language versions of the public pages with absolute urls', function () {
    Server::factory()->create();

    $response = $this->get('/sitemap.xml');

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('application/xml');

    $xml = simplexml_load_string($response->getContent());
    expect($xml)->not->toBeFalse();

    $base = rtrim(config('app.url'), '/');
    $locations = [];
    foreach ($xml->url as $url) {
        $locations[] = (string) $url->loc;
    }

    expect($locations)->toBe([
        "{$base}/", "{$base}/es",
        "{$base}/evo", "{$base}/es/evo",
        "{$base}/evo/calendar", "{$base}/es/evo/calendar",
        "{$base}/evo/proposals", "{$base}/es/evo/proposals",
    ]);
});
