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
        ->not->toContain('<code>')
        ->toContain('[click me](https://evil.test)')
        ->toContain('a|b')
        ->toContain('href="http://localhost/docs/welcome"')
        ->toContain('Reply to this email to answer Eve directly.');

    // The plain-text part carries the message as typed, with no escaping.
    $mail->assertSeeInText('[click me](https://evil.test)', false)
        ->assertSeeInText('Mozilla/5.0', false)
        ->assertDontSeeInText('\\.', false);
});
