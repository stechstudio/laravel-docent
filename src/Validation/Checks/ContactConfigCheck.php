<?php

declare(strict_types=1);

namespace STS\Docent\Validation\Checks;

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

        if ($recipients === [] && $context->registry()->contactHandlers() === []) {
            yield Issue::error(
                'contact-no-destination',
                'docent.contact',
                'The contact form is on but has nowhere to send messages. Set docent.contact.mail.to, or register a handler with Docent::contact().',
            );
        }
    }
}
