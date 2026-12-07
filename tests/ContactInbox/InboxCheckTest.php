<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

/** @return list<array{check: string, message: string}> */
function inboxIssues(): array
{
    Artisan::call('docent:check', ['--format' => 'json', '--site' => 'docs']);
    $issues = json_decode(Artisan::output(), true)['issues'] ?? [];

    return array_values(array_filter($issues, fn (array $issue) => str_starts_with($issue['check'], 'contact-')));
}

it('accepts the inbox as the only destination', function () {
    config(['docent.contact.mail.to' => null]);

    expect(inboxIssues())->toBe([]);
});

it('flags an inbox without Docent’s database', function () {
    config(['docent.database.enabled' => false, 'docent.contact.mail.to' => null]);

    expect(array_column(inboxIssues(), 'check'))->toBe(['contact-config', 'contact-no-destination'])
        ->and(inboxIssues()[0]['message'])->toContain('database');
});

it('flags a missing table, which would fail every message', function () {
    Schema::drop('docent_contact_messages');

    $issues = inboxIssues();

    expect(array_column($issues, 'check'))->toBe(['contact-config'])
        ->and($issues[0]['message'])->toContain('php artisan migrate');
});

it('warns when nobody could read the messages', function () {
    config(['docent.contact.inbox.gate' => 'aGateNobodyDefined']);
    $issues = inboxIssues();

    expect(array_column($issues, 'check'))->toBe(['contact-inbox-unreadable'])
        ->and($issues[0]['message'])->toContain('aGateNobodyDefined');

    config(['docent.sites.docs.admin.enabled' => false]);
    $this->resetDocentScope();
    $issues = inboxIssues();

    expect(array_column($issues, 'check'))->toBe(['contact-inbox-unreadable'])
        ->and($issues[0]['message'])->toContain('admin panel is off');
});
