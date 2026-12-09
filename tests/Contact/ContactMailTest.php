<?php

use STS\Docent\Contact\Mail\ContactSubmissionMail;

it('renders visitor text without letting it become Markdown', function () {
    $mail = new ContactSubmissionMail([
        'id' => 'abc',
        'site' => 'docs',
        'name' => 'Eve',
        'email' => 'eve@example.test',
        'subject' => 'Help',
        'message' => "[click me](https://evil.test)\n# Not a heading\n    not code\n<script>alert(1)</script>",
        'fields' => ['topic' => ['label' => 'Topic', 'value' => 'a|b', 'display' => 'a|b']],
        'page' => ['slug' => 'welcome', 'url' => 'http://localhost/docs/welcome'],
        'host_url' => null,
        'surface' => 'reader',
        'user' => null,
        'user_agent' => 'Mozilla/5.0',
        'locale' => 'en',
        'submitted_at' => now()->toIso8601String(),
    ], 'Fixture Docs', '[Fixture Docs] Help');

    $html = $mail->render();

    expect($html)
        ->not->toContain('href="https://evil.test"')
        ->not->toContain('<script>')
        ->not->toContain('<h1>Not a heading')
        ->toContain('# Not a heading')
        ->not->toContain('<code>')
        ->toContain('[click me](https://evil.test)')
        ->toContain('a|b')
        ->toContain('Eve &lt;eve@example.test&gt;')
        ->toContain('href="http://localhost/docs/welcome"')
        ->toContain('Reply to this email to answer Eve directly.');

    // The plain-text part carries the message as typed, with no escaping.
    $mail->assertSeeInText('[click me](https://evil.test)', false)
        ->assertSeeInText('Mozilla/5.0', false)
        ->assertDontSeeInText('\\.', false);
});

it('opens with the visitor’s message and keeps the details short', function () {
    $mail = new ContactSubmissionMail([
        'id' => 'abc',
        'site' => 'docs',
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.test',
        'subject' => 'Invoices are missing',
        'message' => "I cannot find last month’s invoice.\nThanks!",
        'fields' => [],
        'page' => ['slug' => 'guides/setup', 'url' => 'https://acme.test/docs/guides/setup?s=abc#billing'],
        'host_url' => 'https://app.acme.test/3e/lib/yXnY',
        'surface' => 'widget',
        'user' => ['id' => 2, 'type' => 'App\\Models\\User'],
        'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36',
        'locale' => 'en',
        'submitted_at' => now()->toIso8601String(),
    ], 'Fixture Docs', '[Fixture Docs] Invoices are missing');

    $html = $mail->render();

    expect($html)
        ->not->toContain('contact form')
        ->not->toContain('User #2')
        ->toContain('Ada Lovelace &lt;ada@example.test&gt; <span')
        ->toContain('· signed in</span>')
        ->toContain('href="https://acme.test/docs/guides/setup?s=abc#billing"')
        ->toContain('Chrome 158 on macOS')
        // A bold subject, then the message as typed, both in the body text color.
        ->toContain('font-weight: 600; line-height: 24px;">Invoices are missing</div>')
        ->toContain('line-height: 24px;">I cannot find last month’s invoice.<br>Thanks!</div>')
        ->and(strpos($html, 'Invoices are missing'))->toBeLessThan(strpos($html, 'last month’s invoice'))
        // Links show their host and path, and can break after each slash.
        ->and(strip_tags($html))
        ->toContain('acme.test/docs/guides/setup')
        ->toContain('app.acme.test/3e/lib/yXnY')
        ->not->toContain('https://')
        ->and($html)->toContain('acme.test/<wbr');

    $mail->assertSeeInOrderInText(['Invoices are missing', 'I cannot find last month’s invoice.', 'From: Ada Lovelace <ada@example.test> (signed in)'], false)
        ->assertSeeInText('Sent from: https://acme.test/docs/guides/setup?s=abc#billing', false)
        ->assertSeeInText('Browser: Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', false)
        ->assertDontSeeInText('contact form', false);
});

it('names the browser the way a person would', function (string $userAgent, string $expected) {
    expect(ContactSubmissionMail::browserName($userAgent))->toBe($expected);
})->with([
    'Chrome on a Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/158.0.0.0 Safari/537.36', 'Chrome 158 on macOS'],
    'Edge, which also claims Chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'Edge 131 on Windows'],
    'Safari on an iPhone, which also claims Mac OS X' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'Safari 18 on iOS'],
    'Chrome on Android, which also claims Linux' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'Chrome 131 on Android'],
    'Firefox on Linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0', 'Firefox 133 on Linux'],
    'something unrecognised' => ['curl/8.4.0', 'curl/8.4.0'],
]);
