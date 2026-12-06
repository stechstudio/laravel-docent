<?php

declare(strict_types=1);

namespace STS\Docent\Tests;

use Illuminate\Support\Facades\Crypt;

abstract class ContactTestCase extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('docent.contact.enabled', true);
        $app['config']->set('docent.contact.mail.to', 'support@acme.test');
        $app['config']->set('docent.contact.throttle', '100,1');
        $app['config']->set('docent.widget.enabled', true);
    }

    /**
     * A submission a person could have sent: every built-in field, and a
     * start time comfortably past the minimum.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function contactPayload(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.test',
            'subject' => 'Invoices are missing',
            'message' => 'I cannot find last month’s invoice.',
            'started' => Crypt::encryptString((string) (time() - 30)),
            'page_slug' => 'guides/setup',
            'page_url' => 'http://localhost/docs/guides/setup',
        ], $overrides);
    }
}
