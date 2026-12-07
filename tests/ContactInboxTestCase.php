<?php

declare(strict_types=1);

namespace STS\Docent\Tests;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use STS\Docent\Contact\Models\ContactMessage;
use Workbench\App\Models\User;

/**
 * The contact form with the admin inbox on: Docent's database, the admin
 * panel, and both gates, set before boot so the admin routes register. The
 * inbox gate admits only readers flagged `can_read_inbox`, so an admin
 * without it stands in for an editor who shouldn't see customer emails.
 */
abstract class ContactInboxTestCase extends ContactTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('docent.database.enabled', true);
        $app['config']->set('docent.sites.docs.admin.enabled', true);
        $app['config']->set('docent.insights.enabled', true);
        $app['config']->set('docent.contact.inbox.enabled', true);

        Gate::define('viewDocentAdmin', fn ($user) => (bool) ($user->is_admin ?? false));
        Gate::define('viewDocentInbox', fn ($user) => (bool) ($user->can_read_inbox ?? false));
    }

    public function supportUser(): User
    {
        $user = $this->adminUser();
        $user->can_read_inbox = true;

        return $user;
    }

    /** @param  array<string, mixed>  $overrides */
    public function storeMessage(array $overrides = []): ContactMessage
    {
        return ContactMessage::query()->create(array_replace([
            'site' => 'docs',
            'message_id' => (string) Str::uuid(),
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.test',
            'subject' => 'Invoices are missing',
            'message' => 'I cannot find last month’s invoice.',
            'page_slug' => 'guides/setup',
            'surface' => 'reader',
        ], $overrides));
    }
}
