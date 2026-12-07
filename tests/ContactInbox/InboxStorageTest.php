<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use STS\Docent\Contact\Mail\ContactSubmissionMail;
use STS\Docent\Contact\Models\ContactMessage;
use STS\Docent\Facades\Docent;

beforeEach(function () {
    Mail::fake();
});

it('keeps each message with what the admin shows', function () {
    config(['docent.contact.fields' => [
        ['name' => 'topic', 'type' => 'select', 'options' => ['billing' => 'Billing', 'bug' => 'Bug']],
    ]]);

    $this->withHeader('User-Agent', 'TestBrowser/1.0')
        ->postJson('/docs/_contact', $this->contactPayload([
            'fields' => ['topic' => 'billing'],
            'host_url' => 'https://app.acme.test/billing',
        ]))
        ->assertOk();

    $message = ContactMessage::query()->sole();

    expect($message->site)->toBe('docs')
        ->and($message->name)->toBe('Ada Lovelace')
        ->and($message->email)->toBe('ada@example.test')
        ->and($message->subject)->toBe('Invoices are missing')
        ->and($message->page_slug)->toBe('guides/setup')
        ->and($message->page_url)->toBe('http://localhost/docs/guides/setup')
        ->and($message->host_url)->toBe('https://app.acme.test/billing')
        ->and($message->user_agent)->toBe('TestBrowser/1.0')
        ->and($message->handled_at)->toBeNull()
        ->and($message->details())->toBe([['label' => 'Topic', 'value' => 'billing', 'display' => 'Billing']])
        ->and(array_keys($message->getAttributes()))->not->toContain('ip');

    Mail::assertSent(ContactSubmissionMail::class);
});

it('counts the inbox as a destination on its own', function () {
    config(['docent.contact.mail.to' => null]);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect(ContactMessage::query()->count())->toBe(1);
    Mail::assertNothingSent();
});

it('keeps the message and tells the visitor it was sent when every other destination fails', function () {
    Docent::contact(fn () => throw new RuntimeException('help desk down'));
    Mail::shouldReceive('to')->andThrow(new RuntimeException('mail down'));

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect(ContactMessage::query()->count())->toBe(1);
});

it('fails loudly, sending nothing, when the message cannot be saved', function () {
    Schema::drop('docent_contact_messages');

    $this->withoutExceptionHandling();

    expect(fn () => $this->postJson('/docs/_contact', $this->contactPayload()))->toThrow(QueryException::class);
    Mail::assertNothingSent();
});

it('keeps nothing from a bot', function () {
    $this->postJson('/docs/_contact', $this->contactPayload(['docent_contact_ref' => 'http://spam.test']))->assertOk();

    expect(ContactMessage::query()->count())->toBe(0);
});

it('keeps nothing without Docent’s database', function () {
    config(['docent.database.enabled' => false]);
    $this->resetDocentScope();

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect(ContactMessage::query()->count())->toBe(0);
    Mail::assertSent(ContactSubmissionMail::class);
});

it('deletes this site’s expired messages as new ones arrive', function () {
    $expired = $this->storeMessage(['created_at' => now()->subDays(91)]);
    $recent = $this->storeMessage(['created_at' => now()->subDays(89)]);
    $otherSite = $this->storeMessage(['site' => 'other', 'created_at' => now()->subDays(200)]);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect(ContactMessage::query()->pluck('id')->all())
        ->not->toContain($expired->id)
        ->toContain($recent->id, $otherSite->id)
        ->toHaveCount(3);
});

it('prunes from the command with an override', function () {
    $this->storeMessage(['created_at' => now()->subDays(10)]);
    $this->storeMessage(['created_at' => now()->subDays(2)]);

    Artisan::call('docent:contact:prune', ['--days' => 5]);

    expect(Artisan::output())->toContain('Pruned 1 Docent contact message.')
        ->and(ContactMessage::query()->count())->toBe(1);
});

it('still prunes a site after its inbox is turned off', function () {
    $this->storeMessage(['created_at' => now()->subDays(100)]);
    config(['docent.contact.inbox.enabled' => false]);
    $this->resetDocentScope();

    Artisan::call('docent:contact:prune');

    expect(ContactMessage::query()->count())->toBe(0);
});

it('caps a signed-in reader’s name and email to the columns', function () {
    $user = $this->memberUser();
    $user->name = str_repeat('N', 300);

    $this->actingAs($user)
        ->postJson('/docs/_contact', $this->contactPayload(['name' => null, 'email' => null]))
        ->assertOk();

    expect(mb_strlen(ContactMessage::query()->sole()->name))->toBe(255);
});
