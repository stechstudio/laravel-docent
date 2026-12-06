<?php

namespace Workbench\App\Providers;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Prism\Prism\Enums\Provider as ProviderEnum;
use Prism\Prism\PrismManager;
use STS\Docent\Facades\Docent;
use STS\Docent\Runtime\DocumentationContext;
use Workbench\App\Ai\GroundedAnswersFake;
use Workbench\App\Docs\DemoCaptcha;
use Workbench\App\Docs\PlanUsageComponent;
use Workbench\App\Models\User;

class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config([
            // Site-only sections live inside the site entry on a multi-site config.
            'docent.sites.docs.name' => 'Acme Ledger Docs',
            'docent.sites.docs.filesystem.path' => dirname(__DIR__, 2).'/resources/docs',
            // Demo the admin panel (gated below to the account owner).
            'docent.sites.docs.admin.enabled' => true,
            // Share links, so the top bar's share panel is there to dogfood.
            // Add 'auth' to route.middleware below to see the whole flow: a
            // signed-out visitor is turned away, a share link gets through.
            'docent.share.enabled' => true,
            'docent.sites.docs.navigation.links' => [
                ['label' => 'Support', 'icon' => 'lifebuoy', 'url' => 'https://example.com/support'],
                ['label' => 'Quickstart', 'icon' => 'rocket-launch', 'page' => 'getting-started/quickstart'],
                ['label' => 'Billing settings', 'icon' => 'wrench', 'route' => 'workbench.billing.settings', 'can' => 'billing.manage'],
            ],
            'docent.sites.docs.navigation.topbar' => [
                ['label' => 'GitHub', 'icon' => 'github', 'url' => 'https://github.com/stechstudio/laravel-docent'],
            ],
            // Shared sections cascade from the top level to every site.
            // Demo the composite store: database pages compose over the files.
            'docent.database.enabled' => true,
            'docent.insights.enabled' => true,
            // Dogfood the same-origin help widget on the demo dashboard.
            'docent.widget.enabled' => true,
            // Browser-verifiable grounded answers without a key or network call.
            'docent.ai.enabled' => true,
            'docent.ai.provider' => 'fake',
            'docent.ai.model' => 'workbench',
            // The contact form, delivered to the log mailer so nothing leaves
            // the machine. Set DOCENT_CONTACT_CAPTCHA=turnstile with Cloudflare's
            // test keys to see the captcha.
            'docent.contact.enabled' => true,
            'docent.contact.mail.to' => 'support@acme.test',
            // Generous, so repeated browser-test runs never hit the limit.
            'docent.contact.throttle' => '200,1',
            // Keep messages for the admin's Messages page as well.
            'docent.contact.inbox.enabled' => true,
            'mail.default' => 'log',
            'docent.contact.fields' => [
                ['name' => 'topic', 'label' => 'Topic', 'type' => 'select', 'required' => true,
                    'options' => ['billing' => 'Billing and invoices', 'bug' => 'Something isn’t working', 'account' => 'My account', 'other' => 'Something else']],
            ],
        ]);

        // A captcha for the contact form, switched by a cookie so the browser
        // tests can turn it on per test: `demo` is the offline stand-in, and
        // the others use each provider's public always-pass test keys.
        match ($_COOKIE['docent_demo_captcha'] ?? null) {
            'demo' => config(['docent.contact.captcha.driver' => DemoCaptcha::class]),
            'turnstile' => config([
                'docent.contact.captcha.driver' => 'turnstile',
                'docent.contact.captcha.site_key' => '1x00000000000000000000AA',
                'docent.contact.captcha.secret_key' => '1x0000000000000000000000000000000AA',
            ]),
            // Both providers' documented always-pass test keys.
            'hcaptcha' => config([
                'docent.contact.captcha.driver' => 'hcaptcha',
                'docent.contact.captcha.site_key' => '10000000-ffff-ffff-ffff-000000000001',
                'docent.contact.captcha.secret_key' => '0x0000000000000000000000000000000000000000',
            ]),
            'recaptcha' => config([
                'docent.contact.captcha.driver' => 'recaptcha',
                'docent.contact.captcha.site_key' => '6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI',
                'docent.contact.captcha.secret_key' => '6LeIxAcTAAAAAGG-vFI1TnRWxMZNFuojJ4WifJWe',
            ]),
            default => null,
        };

        // Try a different feel — theming tokens are pure config, no rebuild:
        // config([
        //     'docent.theme.accent' => '#e11d48',
        //     'docent.theme.gray' => 'zinc',
        //     'docent.theme.radius' => 'soft',
        //     'docent.theme.font.sans' => "'Inter', ui-sans-serif, system-ui, sans-serif",
        //     'docent.theme.font.href' => 'https://fonts.bunny.net/css?family=inter:400,500,600,700',
        // ]);
    }

    public function boot(): void
    {
        $fake = new GroundedAnswersFake;
        app()->instance(PrismManager::class, new class($fake) extends PrismManager
        {
            public function __construct(private readonly GroundedAnswersFake $fake) {}

            /** @param array<string, mixed> $providerConfig */
            public function resolve(ProviderEnum|string $name, array $providerConfig = []): GroundedAnswersFake
            {
                $this->fake->setProviderConfig($providerConfig);

                return $this->fake;
            }
        });

        // The database store is opt-in, so its migrations load only for the demo.
        $this->loadMigrationsFrom(dirname(__DIR__, 3).'/database/migrations');

        // Demo gates: only the account owner may manage billing or view reports.
        Gate::define('billing.manage', fn (?User $user) => $user?->email === 'admin@acme.test');
        Gate::define('reports.view', fn (?User $user) => $user?->email === 'admin@acme.test');

        // The admin panel is gated to the account owner; guests are denied.
        Gate::define('viewDocentAdmin', fn (?User $user) => $user?->email === 'admin@acme.test');
        Gate::define('viewDocentInbox', fn (?User $user) => $user?->email === 'admin@acme.test');

        // Share links, so the top bar's share panel is there to dogfood.
        Gate::define('shareDocentPage', fn (?User $user) => $user?->email === 'admin@acme.test');

        // Teach Docent about this application.
        Docent::value('account.plan', fn () => 'Team Plan', label: 'Account plan name')
            ->link('billing.settings', fn () => route('workbench.billing.settings'), label: 'Billing settings')
            ->component('plan-usage', PlanUsageComponent::class, label: 'Plan usage box')
            ->condition('beta-features', fn (DocumentationContext $context) => (bool) session('beta', false), label: 'Beta program')
            ->suggest('dashboard.*', ['getting-started/quickstart', 'billing/payment-methods']);
    }
}
