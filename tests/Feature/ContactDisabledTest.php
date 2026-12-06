<?php

it('has no contact route or button by default', function () {
    // Only the catch-all page route (GET) matches the path, so a POST is
    // refused as the wrong method rather than handled.
    $this->postJson('/docs/_contact', [])->assertMethodNotAllowed();

    $this->get('/docs')->assertOk()->assertDontSee('docent:contact-open');
});

it('offers no contact link from search when the form is off', function () {
    $this->get('/docs/welcome')->assertDontSee('data-docent-contact-handoff', false);
});
