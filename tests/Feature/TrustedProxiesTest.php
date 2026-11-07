<?php

use Illuminate\Http\Middleware\TrustProxies;

/**
 * Request a page as a visitor that the reverse proxy forwarded over HTTPS and return where the app redirects to.
 */
function redirectLocationBehindReverseProxy(): string
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'])
        ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'plan.example.com'])
        ->get('/calendar')
        ->assertRedirect()
        ->headers->get('Location');
}

afterEach(function () {
    TrustProxies::flushState();
});

test('it ignores the headers of the reverse proxy when TRUSTED_PROXIES is empty', function () {
    config(['app.trusted_proxies' => null]);

    expect(redirectLocationBehindReverseProxy())->toStartWith('http://')->not->toContain('plan.example.com');
});

test('it follows the headers of the reverse proxy when TRUSTED_PROXIES is *', function () {
    config(['app.trusted_proxies' => '*']);

    expect(redirectLocationBehindReverseProxy())->toStartWith('https://plan.example.com/');
});

test('it follows the headers of a proxy listed in TRUSTED_PROXIES', function () {
    config(['app.trusted_proxies' => '192.168.1.10,10.0.0.0/24']);

    expect(redirectLocationBehindReverseProxy())->toStartWith('https://plan.example.com/');
});

test('it ignores the headers of a proxy that is not listed in TRUSTED_PROXIES', function () {
    config(['app.trusted_proxies' => '192.168.1.10']);

    expect(redirectLocationBehindReverseProxy())->toStartWith('http://')->not->toContain('plan.example.com');
});
