<?php

declare(strict_types=1);

use App\Actions\Donations\DonationPayload;
use App\Models\DonationMethod;
use App\Models\Proposal;
use App\Models\Server;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Server::factory()->create(['is_active' => true]);
});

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
        ->get('/es/evo/calendar')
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

    $this->actingAs($user)->get('/es/evo/proposals')
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'es'));
});

test('the old english urls redirect permanently to the url without prefix and keep the query', function (string $from, string $to) {
    $this->get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    ['/en', '/'],
    ['/en/calendar', '/evo/calendar'],
    ['/en/proposals/new', '/evo/proposals/new'],
    ['/en/proposals?x=1&y=2', '/evo/proposals?x=1&y=2'],
    ['/en?utm=a', '/?utm=a'],
    ['/en/donate', '/donate'],
]);

test('the urls without game redirect permanently to the evo page and keep the query', function (string $from, string $to) {
    $this->get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    ['/calendar', '/evo/calendar'],
    ['/proposals?x=1&y=2', '/evo/proposals?x=1&y=2'],
    ['/proposals/new', '/evo/proposals/new'],
    ['/es/calendar?utm=a', '/es/evo/calendar?utm=a'],
    ['/es/proposals', '/es/evo/proposals'],
    ['/es/proposals/new', '/es/evo/proposals/new'],
]);

test('game pages answer 404 for an unknown game or a game without active server', function (string $path) {
    Server::factory()->acc()->create(['is_active' => false]);

    $this->get($path)->assertNotFound();
})->with(['/gt7/calendar', '/es/gt7/proposals', '/acc', '/es/acc', '/acc/calendar', '/acc/proposals', '/es/acc/proposals/new']);

test('the sitemap lists the home, calendar and proposals of every game with an active server', function () {
    $base = rtrim(config('app.url'), '/');
    Server::factory()->acc()->create(['is_active' => true]);

    $xml = simplexml_load_string($this->get('/sitemap.xml')->getContent());
    $locations = array_map('strval', iterator_to_array($xml->xpath('//*[local-name()="url"]/*[local-name()="loc"]'), false));

    expect($locations)->toHaveCount(14)->toContain(
        "{$base}/acc",
        "{$base}/es/evo",
        "{$base}/evo/calendar",
        "{$base}/es/evo/proposals",
        "{$base}/acc/calendar",
        "{$base}/es/acc/calendar",
        "{$base}/acc/proposals",
        "{$base}/es/acc/proposals",
    );
});

test('a first visit without saved preference and with a spanish browser goes to the spanish version', function (string $from, string $to) {
    $this->withHeader('Accept-Language', 'es-ES,es;q=0.9,en;q=0.8')
        ->get($from)
        ->assertStatus(302)
        ->assertRedirect($to)
        ->assertHeader('Vary');
})->with([
    ['/', '/es'],
    ['/evo/calendar', '/es/evo/calendar'],
    ['/evo/proposals?x=1', '/es/evo/proposals?x=1'],
]);

test('the browser detection never redirects when there is a saved preference, no header or a partial request', function () {
    $this->withCookie('locale', 'en')->withHeader('Accept-Language', 'es')->get('/')->assertOk();
    $this->withHeader('Accept-Language', 'en-US,en;q=0.9,es;q=0.8')->get('/')->assertOk();
    $this->withHeader('Accept-Language', 'fr-FR,es;q=0.5')->get('/')->assertOk();
    $this->get('/')->assertOk();
    $version = $this->get('/evo/calendar')->inertiaPage()['version'];
    $this->withHeader('Accept-Language', 'es')->withHeader('X-Inertia', 'true')->withHeader('X-Inertia-Version', $version)->get('/evo/calendar')->assertOk();
    $this->actingAs(User::factory()->create(['locale' => 'en']))->withHeader('Accept-Language', 'es')->get('/')->assertOk();
});

test('the browser detection does not redirect a cookie in spanish that lands on the english root', function () {
    $this->withCookie('locale', 'es')->withHeader('Accept-Language', 'es')->get('/')->assertOk();
});

test('the public pages without prefix vary on language and cookie', function () {
    $response = $this->get('/');

    expect($response->headers->get('Vary'))->toContain('Accept-Language')->toContain('Cookie');
});

test('every public page declares canonical and hreflang alternates in both languages', function (string $path, string $slug) {
    $base = rtrim(config('app.url'), '/');
    Server::factory()->acc()->create(['is_active' => true]);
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
    ['/', ''],
    ['/es', ''],
    ['/evo/calendar', 'evo/calendar'],
    ['/es/evo/calendar', 'evo/calendar'],
    ['/evo/proposals', 'evo/proposals'],
    ['/es/evo/proposals', 'evo/proposals'],
    ['/evo/proposals/new', 'evo/proposals/new'],
    ['/es/evo/proposals/new', 'evo/proposals/new'],
    ['/acc/calendar', 'acc/calendar'],
    ['/es/acc/calendar', 'acc/calendar'],
    ['/acc/proposals', 'acc/proposals'],
    ['/es/acc/proposals', 'acc/proposals'],
    ['/acc/proposals/new', 'acc/proposals/new'],
    ['/es/acc/proposals/new', 'acc/proposals/new'],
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
    expect($entries)->toHaveCount(8);

    $calendar = $xml->xpath("//s:url[s:loc='{$base}/es/evo/calendar']")[0];
    $calendar->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
    $links = [];
    foreach ($calendar->xpath('x:link') as $link) {
        $links[(string) $link['hreflang']] = (string) $link['href'];
    }

    expect($links)->toBe(['en' => "{$base}/evo/calendar", 'es' => "{$base}/es/evo/calendar", 'x-default' => "{$base}/evo/calendar"]);
});

test('the sitemap adds donate in both languages only when it is visible', function () {
    $base = rtrim(config('app.url'), '/');
    DonationMethod::factory()->create();
    expect(app(DonationPayload::class)->get()['visible'])->toBeTrue();

    $xml = simplexml_load_string($this->get('/sitemap.xml')->getContent());
    $locations = array_map('strval', iterator_to_array($xml->xpath('//*[local-name()="url"]/*[local-name()="loc"]'), false));

    expect($locations)->toHaveCount(10)->toContain("{$base}/donate", "{$base}/es/donate");
});

test('actions keep the language of the page they come from', function () {
    $this->post(route('logout'), [], ['Referer' => url('/es/evo/proposals')])->assertRedirect(url('/es'));
    $this->post(route('logout'), [], ['Referer' => url('/evo/calendar')])->assertRedirect(url('/'));
});

test('a guest vote intent from the spanish page returns to the spanish page after login', function () {
    $proposal = Proposal::factory()->create();

    $this->post(route('proposals.intent', ['evo', $proposal]), [], ['Referer' => url('/es/evo/proposals')]);

    expect(session('url.intended'))->toBe('/es/evo/proposals');
});
