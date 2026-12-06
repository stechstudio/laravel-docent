<?php

use Illuminate\Support\Facades\Artisan;
use STS\Docent\Facades\Docent;

/** @return list<array{check: string, message: string}> */
function contactIssues(): array
{
    Artisan::call('docent:check', ['--format' => 'json', '--site' => 'docs']);
    $issues = json_decode(Artisan::output(), true)['issues'] ?? [];

    return array_values(array_filter($issues, fn (array $issue) => str_starts_with($issue['check'], 'contact-')));
}

it('passes a working contact setup', function () {
    expect(contactIssues())->toBe([]);
});

it('flags a form with nowhere to send', function () {
    config(['docent.contact.mail.to' => false]);

    expect(array_column(contactIssues(), 'check'))->toBe(['contact-no-destination']);
});

it('accepts a callback as the destination', function () {
    config(['docent.contact.mail.to' => false]);
    Docent::contact(fn () => null);

    expect(contactIssues())->toBe([]);
});

it('flags settings that would break every docs page', function () {
    config([
        'docent.contact.fields' => [['name' => 'topic', 'type' => 'radio']],
        'docent.contact.captcha.driver' => 'turnstile',
        'docent.contact.mail.to' => 'support@acme.test, not-an-address',
    ]);

    $messages = array_column(contactIssues(), 'message');

    expect($messages)->toHaveCount(3)
        ->and($messages[0])->toContain('unknown type')
        ->and($messages[1])->toContain('site_key')
        ->and($messages[2])->toContain('not-an-address');
});

it('stays quiet when the form is off', function () {
    config(['docent.contact.enabled' => false, 'docent.contact.mail.to' => false]);

    expect(contactIssues())->toBe([]);
});
