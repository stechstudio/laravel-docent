<?php

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use STS\Docent\Contact\ContactSubmission;
use STS\Docent\Contact\Events\ContactSubmitted;
use STS\Docent\Contact\Mail\ContactSubmissionMail;
use STS\Docent\Facades\Docent;

beforeEach(function () {
    Mail::fake();
});

it('emails support with the visitor as the reply-to address', function () {
    $this->postJson('/docs/_contact', $this->contactPayload())
        ->assertOk()
        ->assertJson(['message' => __('docent::ui.contact.sent')]);

    Mail::assertSent(ContactSubmissionMail::class, function (ContactSubmissionMail $mail) {
        return $mail->hasTo('support@acme.test')
            && $mail->hasReplyTo('ada@example.test', 'Ada Lovelace')
            && $mail->hasSubject('[Fixture Docs] Invoices are missing')
            && $mail->submission['page']['slug'] === 'guides/setup';
    });
});

it('sends to every address in a comma-separated list, with a custom subject prefix', function () {
    config(['docent.contact.mail.to' => 'one@acme.test, two@acme.test', 'docent.contact.mail.subject_prefix' => 'Help:']);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    Mail::assertSent(ContactSubmissionMail::class, fn (ContactSubmissionMail $mail) => $mail->hasTo('one@acme.test')
        && $mail->hasTo('two@acme.test')
        && $mail->hasSubject('Help: Invoices are missing'));
});

it('requires the built-in fields from a guest', function () {
    $this->postJson('/docs/_contact', $this->contactPayload(['name' => '', 'email' => 'not-an-email', 'subject' => '', 'message' => '']))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name', 'email', 'subject', 'message']);

    Mail::assertNothingSent();
});

it('validates custom fields and passes their values along', function () {
    config(['docent.contact.fields' => [
        ['name' => 'topic', 'label' => 'Topic', 'type' => 'select', 'required' => true, 'options' => ['billing' => 'Billing', 'bug' => 'Bug']],
        ['name' => 'order_number', 'label' => 'Order number'],
        ['name' => 'urgent', 'label' => 'Urgent', 'type' => 'checkbox'],
    ]]);

    $this->postJson('/docs/_contact', $this->contactPayload(['fields' => ['topic' => 'refunds']]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['fields.topic']);

    $received = null;
    Docent::contact(function (ContactSubmission $submission) use (&$received) {
        $received = $submission;
    });

    $this->postJson('/docs/_contact', $this->contactPayload(['fields' => ['topic' => 'billing', 'order_number' => ' 10042 ', 'urgent' => true]]))
        ->assertOk();

    expect($received->field('topic'))->toBe('billing')
        ->and($received->field('order_number'))->toBe('10042')
        ->and($received->field('urgent'))->toBeTrue()
        ->and($received->toArray()['fields']['topic'])->toBe(['label' => 'Topic', 'value' => 'billing', 'display' => 'Billing']);
});

it('rejects a malformed custom field definition loudly', function () {
    config(['docent.contact.fields' => [['name' => 'Bad Name']]]);

    $this->withoutExceptionHandling();
    $this->postJson('/docs/_contact', $this->contactPayload());
})->throws(InvalidArgumentException::class, 'lowercase letters');

it('replies to a signed-in reader’s own address, whatever was posted', function () {
    $this->actingAs($this->memberUser());

    $this->postJson('/docs/_contact', $this->contactPayload(['name' => '', 'email' => 'spoofed@evil.test']))
        ->assertOk();

    Mail::assertSent(ContactSubmissionMail::class, fn (ContactSubmissionMail $mail) => $mail->hasReplyTo('member@acme.test', 'Member'));
});

it('pretends to accept a submission that filled the honeypot', function () {
    $this->postJson('/docs/_contact', $this->contactPayload(['docent_contact_ref' => 'https://spam.test']))
        ->assertOk()
        ->assertJson(['message' => __('docent::ui.contact.sent')]);

    Mail::assertNothingSent();
});

it('pretends to accept a submission sent faster than a person could type', function () {
    $this->postJson('/docs/_contact', $this->contactPayload(['started' => encrypt_started(time())]))->assertOk();
    $this->postJson('/docs/_contact', $this->contactPayload(['started' => 'forged']))->assertOk();
    $this->postJson('/docs/_contact', $this->contactPayload(['started' => null]))->assertOk();

    Mail::assertNothingSent();
});

it('skips the timing check when min_seconds is zero', function () {
    config(['docent.contact.min_seconds' => 0]);

    $this->postJson('/docs/_contact', $this->contactPayload(['started' => null]))->assertOk();

    Mail::assertSentCount(1);
});

it('runs global and site callbacks alongside email, then fires the event', function () {
    Event::fake([ContactSubmitted::class]);
    $calls = [];
    Docent::contact(function (ContactSubmission $submission) use (&$calls) {
        $calls[] = 'global:'.$submission->site;
    });
    Docent::site('docs')->contact(function (ContactSubmission $submission) use (&$calls) {
        $calls[] = 'site:'.$submission->email;
    });

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect($calls)->toBe(['global:docs', 'site:ada@example.test']);
    Event::assertDispatched(ContactSubmitted::class, fn (ContactSubmitted $event) => $event->submission->subject === 'Invoices are missing');
    Mail::assertSentCount(1);
});

it('accepts a callback as the only destination', function () {
    config(['docent.contact.mail.to' => false]);
    $count = 0;
    Docent::contact(function () use (&$count) {
        $count++;
    });

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    expect($count)->toBe(1);
    Mail::assertNothingSent();
});

it('fails loudly when there is nowhere to send a submission', function () {
    config(['docent.contact.mail.to' => false]);
    // A listener is not a destination, even a catch-all one like Telescope's.
    Event::listen('*', fn () => null);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertStatus(500);
});

it('tells the visitor it failed when every destination fails', function () {
    config(['docent.contact.mail.to' => false]);
    Event::listen('*', fn () => null);
    Docent::contact(fn () => throw new RuntimeException('Ticketing is down'));

    $this->postJson('/docs/_contact', $this->contactPayload())
        ->assertStatus(503)
        ->assertJson(['message' => __('docent::ui.contact.failed')]);
});

it('still reports success when one of several destinations fails', function () {
    Docent::contact(fn () => throw new RuntimeException('Ticketing is down'));

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    Mail::assertSentCount(1);
});

it('queues email when asked', function () {
    config(['docent.contact.mail.queue' => true]);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    Mail::assertQueued(ContactSubmissionMail::class);
    Mail::assertNotSent(ContactSubmissionMail::class);
});

it('answers with the site’s own confirmation message', function () {
    config(['docent.contact.sent_message' => 'Thanks! We reply within one business day.']);

    $this->postJson('/docs/_contact', $this->contactPayload())
        ->assertOk()
        ->assertJson(['message' => 'Thanks! We reply within one business day.']);
});

it('throttles repeated submissions', function () {
    config(['docent.contact.throttle' => '2,1']);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();
    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();
    $this->postJson('/docs/_contact', $this->contactPayload())->assertStatus(429)->assertHeader('Retry-After');
});

it('records the widget surface and the host page', function () {
    $received = null;
    Docent::contact(function (ContactSubmission $submission) use (&$received) {
        $received = $submission;
    });

    $this->postJson('/docs/_contact', $this->contactPayload([
        'mode' => 'widget',
        'host_url' => 'http://localhost/billing/invoices',
    ]))->assertOk();

    expect($received->surface)->toBe('widget')
        ->and($received->hostUrl)->toBe('http://localhost/billing/invoices');
});

it('drops a page URL that is not http', function () {
    $received = null;
    Docent::contact(function (ContactSubmission $submission) use (&$received) {
        $received = $submission;
    });

    $this->postJson('/docs/_contact', $this->contactPayload(['page_url' => 'javascript:alert(1)']))->assertOk();

    expect($received->pageUrl)->toBeNull();
});

function encrypt_started(int $time): string
{
    return Crypt::encryptString((string) $time);
}

it('shows validation errors even when the form was sent straight away', function () {
    $this->postJson('/docs/_contact', $this->contactPayload(['subject' => '', 'started' => encrypt_started(time())]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['subject']);
});

it('adds the application’s own rows to the email', function () {
    Docent::contactDetails(fn (ContactSubmission $submission) => [
        'Workspace' => 'Acme & <Co>',
        'Admin' => 'https://admin.acme.test/users/2',
        'Ticket' => ['text' => 'Open ticket', 'url' => 'https://desk.acme.test/t/9'],
        'Script' => ['text' => 'Not a link', 'url' => 'javascript:alert(1)'],
        'Empty' => null,
    ]);
    Docent::site('docs')->contactDetails(fn (ContactSubmission $submission) => ['Site' => $submission->site]);

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    Mail::assertSent(ContactSubmissionMail::class, function (ContactSubmissionMail $mail) {
        $html = $mail->render();

        expect($html)
            ->toContain('Acme &amp; &lt;Co&gt;')
            ->toContain('href="https://admin.acme.test/users/2"')
            ->toContain('href="https://desk.acme.test/t/9"')
            ->toContain('>Open ticket</a>')
            ->toContain('Not a link')
            ->not->toContain('javascript:')
            ->not->toContain('Empty')
            ->and(strip_tags($html))->toContain('admin.acme.test/users/2')->not->toContain('https://admin');

        $mail->assertSeeInOrderInText(['Workspace: Acme & <Co>', 'Admin: https://admin.acme.test/users/2', 'Ticket: https://desk.acme.test/t/9', 'Script: Not a link', 'Site: docs'], false);

        return true;
    });
});

it('still emails support when an application row fails', function () {
    Docent::contactDetails(fn () => throw new RuntimeException('Account lookup failed'));

    $this->postJson('/docs/_contact', $this->contactPayload())->assertOk();

    Mail::assertSent(ContactSubmissionMail::class, fn (ContactSubmissionMail $mail) => $mail->details === []);
});
