<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Events;

use Illuminate\Foundation\Events\Dispatchable;
use STS\Docent\Contact\ContactSubmission;

/**
 * Fired for every contact form submission that passes validation and the spam
 * checks, after Docent has tried each destination. It is a notification, not
 * a destination: a form still needs email, a webhook, or a `Docent::contact()`
 * callback.
 */
final class ContactSubmitted
{
    use Dispatchable;

    public function __construct(public readonly ContactSubmission $submission) {}
}
