<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use STS\Docent\Contact\Captcha\CaptchaProvider;
use STS\Docent\Contact\ContactForm;

beforeEach(function () {
    Mail::fake();
    config([
        'docent.contact.captcha.driver' => 'turnstile',
        'docent.contact.captcha.site_key' => 'site-key',
        'docent.contact.captcha.secret_key' => 'secret-key',
    ]);
});

it('accepts a token the provider verifies', function () {
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'good-token']))->assertOk();

    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request['secret'] === 'secret-key'
        && $request['response'] === 'good-token');
    Mail::assertSentCount(1);
});

it('turns away a token the provider rejects', function () {
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'bad-token']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['captcha']);

    Mail::assertNothingSent();
});

it('turns away a missing token without asking the provider', function () {
    Http::fake();

    $this->postJson('/docs/_contact', $this->contactPayload())->assertStatus(422);

    Http::assertNothingSent();
});

it('turns submissions away while the provider is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('timed out'));

    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'token']))->assertStatus(422);

    Mail::assertNothingSent();
});

it('verifies hCaptcha and reCAPTCHA against their own endpoints', function (string $driver, string $endpoint) {
    config(['docent.contact.captcha.driver' => $driver]);
    Http::fake(['*' => Http::response(['success' => true])]);

    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'token']))->assertOk();

    Http::assertSent(fn (ClientRequest $request) => $request->url() === $endpoint);
})->with([
    'hcaptcha' => ['hcaptcha', 'https://api.hcaptcha.com/siteverify'],
    'recaptcha' => ['recaptcha', 'https://www.google.com/recaptcha/api/siteverify'],
]);

it('requires both keys for a built-in captcha', function () {
    config(['docent.contact.captcha.secret_key' => null]);

    app(ContactForm::class)->captcha();
})->throws(InvalidArgumentException::class, 'secret_key');

it('uses a host captcha class', function () {
    config(['docent.contact.captcha.driver' => AlwaysHuman::class]);

    expect(app(ContactForm::class)->browserConfig('/docs/_contact', 'reader')['captcha'])->toBeNull();

    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'human']))->assertOk();
    $this->postJson('/docs/_contact', $this->contactPayload(['captcha_token' => 'robot']))->assertStatus(422);
});

it('rejects an unknown driver', function () {
    config(['docent.contact.captcha.driver' => 'nope']);

    app(ContactForm::class)->captcha();
})->throws(InvalidArgumentException::class, 'Unknown Docent contact captcha driver');

final class AlwaysHuman implements CaptchaProvider
{
    public function widget(): ?array
    {
        return null;
    }

    public function verify(string $token, Request $request): bool
    {
        return $token === 'human';
    }
}
