<?php

use STS\Docent\Contact\Models\ContactMessage;

it('lists open messages, newest first, for someone who passes both gates', function () {
    $this->storeMessage(['subject' => 'Older question', 'created_at' => now()->subDay()]);
    $this->storeMessage(['subject' => 'Newer question']);
    $this->storeMessage(['subject' => 'Already answered', 'handled_at' => now()]);

    $this->actingAs($this->supportUser())
        ->get('/docs/admin/messages')
        ->assertOk()
        ->assertSeeInOrder(['Newer question', 'Older question'])
        ->assertDontSee('Already answered')
        ->assertSee('2 open messages waiting for a reply.');
});

it('filters to handled and all messages', function () {
    $this->storeMessage(['subject' => 'Still open']);
    $this->storeMessage(['subject' => 'Already answered', 'handled_at' => now()]);

    $this->actingAs($this->supportUser());

    $this->get('/docs/admin/messages?status=handled')->assertOk()->assertSee('Already answered')->assertDontSee('Still open');
    $this->get('/docs/admin/messages?status=all')->assertOk()->assertSee('Already answered')->assertSee('Still open');
});

it('shows a message with its details, escaping what the visitor typed', function () {
    $message = $this->storeMessage([
        'subject' => '<script>alert(1)</script>',
        'message' => "Line one\n<img src=x onerror=alert(2)>",
        'host_url' => 'javascript:alert(3)',
        'page_url' => 'https://docs.acme.test/guides/setup',
        'fields' => ['topic' => ['label' => 'Topic', 'value' => 'billing', 'display' => 'Billing']],
        'user_type' => 'App\\Models\\User',
        'user_id' => '42',
    ]);

    $this->actingAs($this->supportUser())
        ->get("/docs/admin/messages/{$message->id}")
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('<img src=x', false)
        ->assertDontSee('href="javascript:', false)
        ->assertSee('href="https://docs.acme.test/guides/setup"', false)
        ->assertSee('Billing')
        ->assertSee('User #42')
        ->assertSee('href="mailto:ada@example.test?subject=Re%3A%20%3Cscript%3Ealert%281%29', false);
});

it('marks a message handled, reopens it, and deletes it', function () {
    $message = $this->storeMessage();
    $this->actingAs($this->supportUser());

    $this->post("/docs/admin/messages/{$message->id}/handled")->assertRedirect('/docs/admin/messages');
    expect($message->fresh()->handled_at)->not->toBeNull();

    $this->post("/docs/admin/messages/{$message->id}/reopen")->assertRedirect("/docs/admin/messages/{$message->id}");
    expect($message->fresh()->handled_at)->toBeNull();

    $this->delete("/docs/admin/messages/{$message->id}")->assertRedirect('/docs/admin/messages');
    expect(ContactMessage::query()->count())->toBe(0);
});

it('never reaches another site’s messages', function () {
    $other = $this->storeMessage(['site' => 'other']);
    $this->actingAs($this->supportUser());

    $this->get("/docs/admin/messages/{$other->id}")->assertNotFound();
    $this->post("/docs/admin/messages/{$other->id}/handled")->assertNotFound();
    $this->delete("/docs/admin/messages/{$other->id}")->assertNotFound();

    expect($other->fresh())->not->toBeNull()->handled_at->toBeNull();
});

it('keeps messages from an editor who lacks the inbox gate', function () {
    $message = $this->storeMessage();
    $this->actingAs($this->adminUser());

    $this->get('/docs/admin/messages')->assertForbidden();
    $this->get("/docs/admin/messages/{$message->id}")->assertForbidden();
    $this->delete("/docs/admin/messages/{$message->id}")->assertForbidden();
    $this->get('/docs/admin')->assertOk()->assertDontSee('data-docent-admin-messages', false);
});

it('keeps messages from someone without admin access', function () {
    $user = $this->memberUser();
    $user->can_read_inbox = true;

    $this->actingAs($user)->get('/docs/admin/messages')->assertForbidden();
});

it('admits nobody when the inbox gate is undefined', function () {
    config(['docent.contact.inbox.gate' => 'aGateNobodyDefined']);
    $this->resetDocentScope();

    $this->actingAs($this->supportUser())->get('/docs/admin/messages')->assertForbidden();
    $this->get('/docs/admin')->assertOk()->assertDontSee('data-docent-admin-messages', false);
});

it('links the inbox from the admin header with the open count', function () {
    $this->storeMessage();
    $this->storeMessage();
    $this->storeMessage(['handled_at' => now()]);

    $this->actingAs($this->supportUser())
        ->get('/docs/admin')
        ->assertOk()
        ->assertSee('data-docent-admin-messages', false)
        ->assertSeeInOrder(['Messages', '2', 'open']);
});

it('shows which pages lead to messages on the insights page', function () {
    $this->storeMessage(['page_slug' => 'billing/invoices']);
    $this->storeMessage(['page_slug' => 'billing/invoices']);
    $this->storeMessage(['page_slug' => 'guides/setup']);

    $this->actingAs($this->adminUser())
        ->get('/docs/admin/insights')
        ->assertOk()
        ->assertSee('Pages that lead to messages')
        ->assertSeeInOrder(['billing/invoices', '2 messages', 'guides/setup', '1 message'])
        ->assertDontSee('ada@example.test');
});
