<?php

declare(strict_types=1);

namespace STS\Docent\Validation\Checks;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use STS\Docent\Validation\Check;
use STS\Docent\Validation\CheckContext;
use STS\Docent\Validation\Issue;

/**
 * Catches contact form configuration that would otherwise surface in
 * production. A bad custom field or captcha setting throws while the form
 * renders, and the form renders on every docs page, so one typo takes the
 * whole help center down. A form with nowhere to send fails only when the
 * first visitor presses Send.
 */
final class ContactConfigCheck implements Check
{
    public function run(CheckContext $context): iterable
    {
        $docent = $context->docent;

        if ($docent === null || ! $docent->config('contact.enabled', false)) {
            return;
        }

        $form = $docent->contactForm();

        foreach ([static fn (): mixed => $form->fields(), static fn (): mixed => $form->captcha()] as $build) {
            try {
                $build();
            } catch (InvalidArgumentException $e) {
                yield Issue::error('contact-config', 'docent.contact', $e->getMessage());
            }
        }

        $recipients = $form->recipients();

        foreach ($recipients as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                yield Issue::error('contact-config', 'docent.contact', "docent.contact.mail.to has an invalid address [{$address}].");
            }
        }

        if ($docent->config('contact.inbox.enabled', false)) {
            yield from $this->inbox($docent->config('database.enabled', false), $docent->config('database.connection'), (bool) $docent->config('admin.enabled', false), $form->inboxGate());
        }

        if ($recipients === [] && ! $form->inboxEnabled() && $context->registry()->contactHandlers() === []) {
            yield Issue::error(
                'contact-no-destination',
                'docent.contact',
                'The contact form is on but has nowhere to send messages. Set docent.contact.mail.to, turn on docent.contact.inbox, or register a handler with Docent::contact().',
            );
        }
    }

    /** @return iterable<Issue> */
    private function inbox(mixed $database, mixed $connection, bool $admin, string $gate): iterable
    {
        if (! $database) {
            yield Issue::error('contact-config', 'docent.contact', 'docent.contact.inbox needs Docent\'s database. Set docent.database.enabled and run the migrations.');

            return;
        }

        if (! Schema::connection(is_string($connection) ? $connection : null)->hasTable('docent_contact_messages')) {
            yield Issue::error('contact-config', 'docent.contact', 'docent.contact.inbox is on but the docent_contact_messages table is missing, so every message would fail. Publish and run its migration: php artisan vendor:publish --tag=docent-contact-migrations && php artisan migrate.');
        }

        if (! $admin) {
            yield Issue::warning('contact-inbox-unreadable', 'docent.contact', 'docent.contact.inbox keeps messages, but the admin panel is off, so nobody can read them. Turn on admin.enabled for this site.');
        } elseif (! Gate::has($gate)) {
            yield Issue::warning('contact-inbox-unreadable', 'docent.contact', "docent.contact.inbox keeps messages, but the [{$gate}] gate isn't defined, so nobody can read them. Define it with Gate::define('{$gate}', ...).");
        }
    }
}
