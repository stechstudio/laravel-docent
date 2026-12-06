<?php

use STS\Docent\Contact\ContactForm;
use STS\Docent\Facades\Docent;
use STS\Docent\Runtime\DocumentationMode;

it('adds a contact button and panel to the docs', function () {
    $this->get('/docs/welcome')
        ->assertOk()
        ->assertSee('data-docent-contact-button', false)
        ->assertSee('data-docent-contact', false)
        ->assertSee(__('docent::ui.contact.title'));
});

it('asks a guest for a name and email', function () {
    $this->get('/docs/welcome')
        ->assertSee('docent-contact-name-r', false)
        ->assertSee('docent-contact-email-r', false)
        ->assertDontSee(__('docent::ui.contact.replying_to'));
});

it('shows a signed-in reader who the reply goes to instead of asking', function () {
    $this->actingAs($this->memberUser())
        ->get('/docs/welcome')
        ->assertSee(__('docent::ui.contact.replying_to'))
        ->assertSee('member@acme.test')
        ->assertDontSee('docent-contact-email-r', false)
        ->assertDontSee('docent-contact-name-r', false);
});

it('renders custom fields', function () {
    config(['docent.contact.fields' => [
        ['name' => 'topic', 'label' => 'Topic', 'type' => 'select', 'options' => ['billing' => 'Billing']],
        ['name' => 'agree', 'label' => 'I read the FAQ', 'type' => 'checkbox', 'help' => 'Most answers are there.'],
    ]]);

    $this->get('/docs/welcome')
        ->assertSee('docent-contact-field-topic-r', false)
        ->assertSee('<option value="billing"', false)
        ->assertSee('I read the FAQ')
        ->assertSee('Most answers are there.');
});

it('adds a contact button and view to the widget', function () {
    $this->get('/docs/_widget')
        ->assertOk()
        ->assertSee('data-docent-contact-button', false)
        ->assertSee('docent-contact-name-w', false);
});

it('describes the captcha to the browser only when one is configured', function () {
    $this->get('/docs/welcome')->assertDontSee('data-docent-contact-captcha', false);

    config([
        'docent.contact.captcha.driver' => 'hcaptcha',
        'docent.contact.captcha.site_key' => 'public-site-key',
        'docent.contact.captcha.secret_key' => 'private-secret',
    ]);
    $this->resetDocentScope();

    $this->get('/docs/welcome')
        ->assertSee('data-docent-contact-captcha', false)
        ->assertSee('public-site-key')
        ->assertDontSee('private-secret');
});

it('is not offered to a share-link reader', function () {
    app(DocumentationMode::class)->enableShare(time() + 86400);

    expect(app(ContactForm::class)->enabled())->toBeFalse();
});

it('uses a site’s own title and description', function () {
    config(['docent.contact.title' => 'Talk to a human', 'docent.contact.description' => 'We answer within a day.']);

    $this->get('/docs/welcome')
        ->assertSee('aria-label="Talk to a human"', false)
        ->assertSee('Talk to a human</h2>', false)
        ->assertSee('We answer within a day.')
        ->assertDontSee(__('docent::ui.contact.description'));
});

it('lets each site set its own text', function () {
    config([
        'docent.contact.title' => 'Contact us',
        'docent.sites.admin' => [
            'name' => 'Admin Docs',
            'route' => ['prefix' => 'admin/docs', 'middleware' => ['web']],
            'filesystem' => ['path' => dirname(__DIR__).'/fixtures/docs'],
            'contact' => ['title' => 'Ask the platform team'],
        ],
    ]);

    expect(Docent::site('docs')->contactForm()->text('title'))->toBe('Contact us')
        ->and(Docent::site('admin')->contactForm()->text('title'))->toBe('Ask the platform team')
        ->and(Docent::site('admin')->contactForm()->text('sent_message'))->toBe(__('docent::ui.contact.sent'));
});

it('offers the form from search with no results, in the docs and the widget', function () {
    $this->get('/docs/welcome')->assertSee('data-docent-contact-handoff', false)->assertSee(__('docent::ui.contact.have_question'));
    $this->get('/docs/_widget')->assertSee('data-docent-contact-handoff', false);
});
