<?php

declare(strict_types=1);

namespace STS\Docent\Contact\Events;

use Illuminate\Foundation\Events\Dispatchable;
use STS\Docent\Contact\ContactSubmission;

/**
 * Fired for every contact form submission that passes validation and the spam
 * checks. Listening counts as a delivery channel, so a form whose only
 * destination is a listener is a valid setup.
 */
final class ContactSubmitted
{
    use Dispatchable;

    public function __construct(public readonly ContactSubmission $submission) {}
}
