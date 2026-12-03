<?php

declare(strict_types=1);

use App\Actions\Donations\DonationPayload;
use App\Models\DonationMethod;
use App\Models\Proposal;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function linkHrefOf(string $html, string $rel): ?string
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $nodes = (new DOMXPath($document))->query("//link[@rel='{$rel}']");

    return $nodes->length === 0 ? null : $nodes->item(0)->getAttribute('href');
}

function ogUrlOf(string $html): ?string
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $nodes = (new DOMXPath($document))->query("//meta[@property='og:url']");

    return $nodes->length === 0 ? null : $nodes->item(0)->getAttribute('content');
}

function alternatesOf(string $html): array
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $alternates = [];

    foreach ((new DOMXPath($document))->query("//link[@rel='alternate']") as $node) {
        $alternates[$node->getAttribute('hreflang')] = $node->getAttribute('href');
    }

    return $alternates;
}

test('the spanish url is spanish even when the cookie says english', function () {
    $this->withCookie('locale', 'en')->withHeader('Accept-Language', 'en')
        ->get('/es/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('calendar')->where('locale', 'es'));
});

test('the root url is english even when the cookie and the header say spanish', function () {
    $this->withCookie('locale', 'es')->withHeader('Accept-Language', 'es')
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('welcome')->where('locale', 'en'));
});

test('the url wins over the stored locale of the user', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $this->actingAs($user)->get('/es/proposals')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'es'));
});

test('the old english urls redirect permanently to the url without prefix and keep the query', function (string $from, string $to) {
    $this->get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    ['/en', '/'],
    ['/en/calendar', '/calendar'],
    ['/en/proposals/new', '/proposals/new'],
    ['/en/proposals?x=1&y=2', '/proposals?x=1&y=2'],
    ['/en?utm=a', '/?utm=a'],
]);

test('a first visit without saved preference and with a spanish browser goes to the spanish version', function (string $from, string $to) {
    $this->withHeader('Accept-Language', 'es-ES,es;q=0.9,en;q=0.8')
        ->get($from)
        ->assertStatus(302)
        ->assertRedirect($to)
        ->assertHeader('Vary');
})->with([
    ['/', '/es'],
    ['/calendar', '/es/calendar'],
    ['/proposals?x=1', '/es/proposals?x=1'],
]);

test('the browser detection never redirects when there is a saved preference, no header or a partial request', function () {
    $this->withCookie('locale', 'en')->withHeader('Accept-Language', 'es')->get('/')->assertOk();
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9,es;q=0.8')->get('/')->assertOk();
    $this->withHeader('Accept-Language', 'fr-FR,es;q=0.5')->get('/')->assertOk();
    $this->get('/')->assertOk();
    $version = $this->get('/calendar')->inertiaPage()['version'];
    $this->withHeader('Accept-Language', 'es')->withHeader('X-Inertia', 'true')->withHeader('X-Inertia-Version', $version)->get('/calendar')->assertOk();
    $this->actingAs(User::factory()->create(['locale' => 'en']))->withHeader('Accept-Language', 'es')->get('/')->assertOk();
});

test('the browser detection does not redirect a cookie in spanish that lands on the english root', function () {
    $this->withCookie('locale', 'es')->withHeader('Accept-Language', 'es')->get('/')->assertOk();
});

test('the public pages without prefix vary on language and cookie', function () {
    $response = $this->get('/');

    expect($response->headers->get('Vary'))->toContain('Accept-Language')->toContain('Cookie');
});

test('every public page declares canonical and hreflang alternates in both languages', function (string $path, string $name) {
    $base = rtrim(config('app.url'), '/');
    $slug = ['home' => '', 'proposals.create' => 'proposals/new'][$name] ?? $name;
    $en = $base.'/'.$slug;
    $es = $base.'/es'.($slug === '' ? '' : '/'.$slug);
    $isSpanish = str_starts_with($path, '/es');
    $expectedCanonical = $isSpanish ? $es : $en;

    DonationMethod::factory()->create();
    $html = $this->get($path)->assertOk()->getContent();

    expect(linkHrefOf($html, 'canonical'))->toBe($expectedCanonical)
        ->and(alternatesOf($html))->toBe(['en' => $en, 'es' => $es, 'x-default' => $en])
        ->and(ogUrlOf($html))->toBe($expectedCanonical)
        ->and($html)->toContain('<html lang="'.($isSpanish ? 'es' : 'en').'"');
})->with([
    ['/', 'home'],
    ['/es', 'home'],
    ['/calendar', 'calendar'],
    ['/es/calendar', 'calendar'],
    ['/proposals', 'proposals'],
    ['/es/proposals', 'proposals'],
    ['/proposals/new', 'proposals.create'],
    ['/es/proposals/new', 'proposals.create'],
    ['/donate', 'donate'],
    ['/es/donate', 'donate'],
]);

test('non public pages do not declare alternates', function () {
    expect(alternatesOf($this->get('/login')->getContent()))->toBe([]);
});

test('the sitemap lists both versions with their alternates', function () {
    $base = rtrim(config('app.url'), '/');
    $xml = simplexml_load_string($this->get('/sitemap.xml')->getContent());
    $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');

    $entries = $xml->xpath('//s:url');
    expect($entries)->toHaveCount(6);

    $calendar = $xml->xpath("//s:url[s:loc='{$base}/es/calendar']")[0];
    $calendar->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
    $links = [];
    foreach ($calendar->xpath('x:link') as $link) {
        $links[(string) $link['hreflang']] = (string) $link['href'];
    }

    expect($links)->toBe(['en' => "{$base}/calendar", 'es' => "{$base}/es/calendar", 'x-default' => "{$base}/calendar"]);
});

test('the sitemap adds donate in both languages only when it is visible', function () {
    $base = rtrim(config('app.url'), '/');
    DonationMethod::factory()->create();
    expect(app(DonationPayload::class)->get()['visible'])->toBeTrue();

    $xml = simplexml_load_string($this->get('/sitemap.xml')->getContent());
    $locations = array_map('strval', iterator_to_array($xml->xpath('//*[local-name()="url"]/*[local-name()="loc"]'), false));

    expect($locations)->toHaveCount(8)->toContain("{$base}/donate", "{$base}/es/donate");
});

test('actions keep the language of the page they come from', function () {
    $this->post(route('logout'), [], ['Referer' => url('/es/proposals')])->assertRedirect(url('/es'));
    $this->post(route('logout'), [], ['Referer' => url('/calendar')])->assertRedirect(url('/'));
});

test('a guest vote intent from the spanish page returns to the spanish page after login', function () {
    $proposal = Proposal::factory()->create();

    $this->post(route('proposals.intent', $proposal), [], ['Referer' => url('/es/proposals')]);

    expect(session('url.intended'))->toBe('/es/proposals');
});
