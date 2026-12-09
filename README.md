# Docent

[![CI](https://github.com/stechstudio/laravel-docent/actions/workflows/ci.yml/badge.svg)](https://github.com/stechstudio/laravel-docent/actions/workflows/ci.yml)

**Give your Laravel app a guide.**

Docent installs a beautiful, fast, searchable documentation site inside your Laravel application. And unlike a static docs generator, the documentation *participates* in your app: pages can respond to who the viewer is, what they're authorized to see, which features are enabled, and what's actually happening in their account.

```bash
composer require stechstudio/laravel-docent
php artisan docent:install
```

Visit `/docs`. Done.

## Why in-app documentation?

A hosted docs platform renders your Markdown. Docent renders your Markdown *inside your application's runtime*, which means documentation can:

- Require your app's authentication, using your guards and middleware
- Hide entire pages behind gates and policies, from the page, the navigation, **and search**
- Show admins different instructions than members, in the same document
- Render live values from the viewer's account ("You've used 7,450 of 10,000 transactions")
- Link to named routes that survive refactors
- Embed real Blade-rendered components from your app
- Deploy atomically with the features it describes, validated in CI

## Writing documentation

Docs are Markdown files with YAML front matter, living in `resources/docs`:

```markdown
---
title: Payment Methods
description: Add, update, and remove payment methods.
authorize: billing.view        # gate the whole page
order: 2
---

You can store multiple payment methods and designate one as the default.

:::can ability="billing.manage"
Head to [billing settings]({{ link:billing.settings }}) to add a card.
:::

:::cannot ability="billing.manage"
Only an account administrator can change the payment method.
:::

Your account is on the **{{ value:account.plan }}** plan.

<docs-component name="plan-usage" />
```

Directories become navigation groups (customize with a `_group.yml`), `_partials/` holds reusable fragments for `:::include`, and callouts use the same fence syntax: `:::note`, `:::tip`, `:::info`, `:::warning`, `:::danger`.

### Screenshots live next to the page

Reference an image with a path relative to the Markdown file, and Docent serves
it for you:

```
resources/docs/
  billing/
    payment-methods.md    ![The billing screen](images/billing.png)
    images/billing.png
```

The screenshot moves with the page it illustrates, and no file needs copying
into `public/`. Docent streams it through the docs route, so it inherits the
same middleware — a documentation site behind auth keeps its screenshots behind
auth. `/`-rooted paths still resolve against `public/` as before, and external
URLs are left alone.

PNG, JPEG, GIF, WebP, AVIF, and SVG are served; anything else `docent:check`
reports rather than silently accepting. That allowlist is a filename check, not
content inspection — documentation files are reviewed repository code under the
same trust model as raw HTML in Markdown, so a file named `.png` is served as
one.

Protection is at the route group, not per page: an image referenced from a gated
page is reachable by anyone who can reach the docs site at all, so treat a
screenshot as visible to every reader of that site. Responses are marked private
and revalidated, so a shared cache never holds one.

Inside a `:::include`d partial, relative paths resolve against the *including*
page's directory, not the partial's — the same partial included from two places
resolves differently. Use a `/`-rooted path for an image a partial always needs;
`docent:check` reports the cases that don't resolve.

### Move a page without breaking saved links

Leave a small redirect stub at the old slug after moving its content:

```markdown
---
title: Previous payment guide
redirect: billing/payment-methods
---
```

The old URL returns a permanent redirect only when the viewer can open the
destination. Redirect stubs stay out of navigation, search, agent-readable
output, and Assistant retrieval. Query strings carry across the redirect;
fragments remain client-side because browsers do not send them to the server.
Keep the destination as an internal Docent slug, then validate the move:

```text
$ php artisan docent:check
Docent looks great — no problems found in 24 pages.
```

The checker reports missing destinations, unsafe targets, self-redirects,
cycles, chains that should be flattened, narrower destination access, and
reserved-route or real-page collisions.

Task-focused guides can also use `:::steps` with titled `:::step` items,
collapsible `:::accordion` answers, `:::tabs` with labeled `:::tab` panels,
`:::frame caption="…"` around screenshots, click-to-load `:::video` embeds, and
`::::code-group` blocks for related examples. These remain readable in search,
print, and agent-facing Markdown; headings inside accordions and tabs keep their
normal deep links and table-of-contents entries.

Public reader pages include canonical, Open Graph, Twitter, and TechArticle
metadata. Each site also serves a cached `sitemap.xml` containing only pages a
guest can see; set shared or per-site `seo.sitemap` to `false` to disable it.
Point `seo.image` at a social-preview image (path or absolute URL) to enrich
link unfurls with a large card; any page can override it with an `image:`
front matter key.

Coding agents writing docs in your repository get their own entry point:
`php artisan docent:guide` prints the authoring dialect reference followed by
your application's inventory — every site with its content directory, plus the
registered values, links, conditions, audiences, and components an author may
reference. Point your agent instructions (CLAUDE.md, AGENTS.md) at it and pair
it with `php artisan docent:check` as the validation loop. The same reference
ships in the package at `vendor/stechstudio/laravel-docent/resources/guides/authoring.md`.

When the database-backed admin is enabled, editors can normally create an editable copy of a repository page. Add `locked: true` to a page's front matter when the repository version must always win. The same key in `_group.yml` locks every repository page and partial below that directory; a page-level `locked: false` cannot weaken the group lock. Locked pages remain visible in the admin as rendered, read-only content.

Admin image uploads support PNG, JPEG, GIF, WebP, and SVG on any configured
Laravel filesystem disk. Docent streams them through the documentation route
and uses private immutable browser caching by default. SVGs are sanitized at
upload — scripts, event handlers, and embedded foreign content never reach the
disk — and are additionally served with a restrictive document policy so they
remain safe when their raw URL is opened.
Only enable shared caching when the documentation and every uploaded image are
intentionally public:

```php
'sites' => [
    'docs' => [
        'admin' => [
            'uploads' => [
                'public_cache' => true,
            ],
        ],
    ],
],
```

Repository Markdown and browser-authored pages have separate HTML trust
policies. Raw HTML in repository files remains enabled by default because those
files are reviewed application code. Raw HTML entered through the database
admin—including previews, published pages, and database partials—is sanitized
by default: ordinary structural HTML, classes, links, and media remain useful,
while scripts, event handlers, unsafe URLs, embedded frames, and inline styles
are removed. The stored source remains unchanged. Applications whose publishing
editors are trusted to deploy code may explicitly disable sanitization:

```php
'content' => [
    'database' => [
        'sanitize_html' => false,
    ],
],
```

## Connecting your application

Documentation never contains raw PHP or Blade. Instead, your app registers stable, allowlisted integrations, typically in a service provider:

```php
use STS\Docent\Facades\Docent;

Docent::value('account.plan', fn ($context) => $context->user?->account->plan->name ?? 'Free');

Docent::link('billing.settings', fn () => route('billing.settings'));

Docent::condition('advanced-exports', fn ($context) => $context->user?->account->allowsAdvancedExports() ?? false);

Docent::component('plan-usage', PlanUsageComponent::class);

Docent::audience('billing-admin', fn ($context) => $context->user?->can('billing.manage') ?? false);
```

Registrations on the facade are available to every configured site. Register the
same identifier on one site's manager to override it only there:

```php
Docent::value('support.email', fn () => 'help@example.com');

Docent::site('admin')->value('support.email', fn () => 'ops@example.com');
```

Every integration closure receives a context whose `site` property exposes the
current site's `key` and `name`. That lets one global registration branch when
the value genuinely depends on the documentation surface:

```php
Docent::value('support.portal', fn ($context) => match ($context->site?->key) {
    'admin' => route('admin.support'),
    default => route('support'),
});
```

Site-scoped registrations win over global ones; all other identifiers fall back
to the global registry. Your internals can refactor freely, the identifiers your
docs reference stay stable, and `docent:check` catches any drift.

### Declaring your ability surface

To validate `authorize:` front matter and `:::can` blocks, `docent:check` needs
to know which abilities exist. By default it asks `Gate::has()`, which only sees
abilities passed to `Gate::define()`. If your application bridges permissions
with a single `Gate::before` callback — the natural shape when the permission
list is data rather than hand-written closures — you define no gates at all, and
every `authorize:` key in your content reads as unknown.

Declare the surface instead. A backed enum is the common case:

```php
// config/docent.php
'check' => [
    'abilities' => App\Enums\Permission::class,
],
```

A plain list of strings works too. When the list is dynamic, register a closure
from a service provider rather than putting it in config, since a closure in a
config file breaks `config:cache`:

```php
Docent::abilities(fn () => Permission::query()->pluck('name')->all());
```

A declared surface replaces `Gate::has()` rather than adding to it, so it should
name every ability your docs may reference. The admin editor offers the same
list when completing an `authorize:` key.

## Permission-safe by design

Authorization isn't a rendering detail. It's enforced at every surface:

- Pages: front matter `authorize` / `audience` gates the page (404 by default, configurable)
- Navigation: unauthorized pages simply don't appear
- Search: server-side, filtered through the same authorization before results are returned; conditional block content is never indexed, so a snippet can never leak gated text
- Table of contents: headings inside conditional blocks only appear for viewers who'd see them

A link whose readers aren't guaranteed to pass the target's gate is a dead end
for everyone it turns away, and it surfaces late — you can see both pages, so CI
stays green. Turn on the `gated-link` rule to catch it:

```php
'check' => [
    'rules' => ['gated-link' => 'warning'],
],
```

Each link carries the requirements its readers provably satisfy — the page's own
`authorize`/`audience`, plus any enclosing `:::can`/`:::audience` block. Anything
the target requires beyond that is reported, since Docent can't know whether one
of your abilities implies another.

That makes the escape hatch a statement rather than a trick: naming the target's
own requirement declares the guarantee, and the rule believes it.

```markdown
:::can ability="billing.manage"
Configure it in the [billing guide](billing).
:::
```

## When a token's closure fails

Your registered closures run against real application state, and some reader
states are odd — a freshly invited user with no tenant selected, a session
mid-account-switch. A value or link closure that throws for one of those
substitutes nothing, is handed to `report()`, and the rest of the page renders
normally. A help center is where someone goes when something is already wrong for
them, so one broken token shouldn't take down every paragraph around it.

This covers your closure failing, not Docent failing to call it: a resolver class
that doesn't exist, a resolver returning something that isn't a string, or a
`{{ route: }}` token missing a parameter all still raise, because those break for
every reader alike and are defects to fix rather than states to render around.

The exception still reaches your tracking, so the closure gets fixed rather than
quietly papered over. If you'd rather see the failure directly:

```php
'render' => [
    'strict_tokens' => true,
],
```
## Optional grounded answers

Docent can add an **Assistant** that answers from the help the current viewer
can read. Readers can hand a search query to it, open it from the top bar, or
press `Cmd/Ctrl+I`. Answers stream into a full-height panel with formatted
code, copy controls, feedback, and links limited to pages Docent supplied.
Readers can ask follow-up questions, follow a source without closing the panel,
and return to the same temporary conversation in the current browser tab.

The feature is off by default and uses your own Prism provider and key:

```bash
composer require prism-php/prism
```

```php
'ai' => [
    'enabled' => true,
    'provider' => env('DOCENT_AI_PROVIDER'),
    'model' => env('DOCENT_AI_MODEL'),
    'language' => 'viewer',
],
```

Set `language` to `viewer` to answer in the current application locale, to a
fixed BCP 47 locale such as `de` or `pt-BR` to always use that language, or to
`null` (the default) to answer in the documentation's language.

Run `php artisan migrate` after turning the Assistant on to log questions and
thumbs feedback. Set `log_questions` to `false` when no question analytics should be stored. The
question log never stores answer content or conversation transcripts.

Conversation memory is intentionally short-lived. Docent keeps complete turns
in your configured Laravel cache, binds them to the current viewer and docs
surface with a signed token, and drops the oldest pairs as the configured turn
or history budget is reached. It starts over if the session expires or the
viewer's visible documentation changes.

Before each answer, Docent ranks the viewer's searchable pages for that
question. The open page gets a modest boost, and a likely follow-up can reuse
the previous question as retrieval context. Only the selected, authorized
pages enter the prompt or citation list; hidden, search-excluded, and
unauthorized content stays out. Retrieval is local and uses the same lexical
index as search—no vector database or external search service is required.

```php
'conversation' => [
    'ttl' => 7200,
    'max_turns' => 10,
    'history_budget' => 12000,
],
'retrieval' => [
    'max_pages' => 8,
    'candidate_limit' => 24,
    'debug' => false,
],
```

## Contact support

Docent can add a contact form for readers who still need a person. It is off
by default. Turn it on and an envelope button appears in the docs top bar and
in the help widget's header. In the docs it opens a slide-over panel; in the
widget it opens inside the help frame. It is also offered as "Have a question?"
when a search finds nothing and after a thumbs-down on an Assistant answer,
with the reader's query filled in as the subject. A signed-in reader isn't
asked for a name or email: the form shows the address it will reply to. Every
message records the docs page it was sent from, plus the app page when sent
from the widget. A half-written message survives a reload until it is sent.

```php
'contact' => [
    'enabled' => true,
    'mail' => ['to' => 'support@example.com'],
],
```

A submission goes to every destination you set up, and you need at least one:

- **Email.** `mail.to` takes one address, a comma-separated string, or a list.
  Reply-To is the visitor, so answering is one click. Set `mail.queue` to
  `true` to send it through your queue.
- **The admin inbox.** Keep every message for a Messages page in the admin
  panel. See [Keeping messages in the admin](#keeping-messages-in-the-admin).
- **Your own code.** Register a callback in a service provider. It runs
  alongside email, not instead of it. This is also how you post to a help
  desk, a chat tool, or any other webhook; `toArray()` gives you a ready
  payload, and its `id` lets the receiver ignore a retry it has already seen.

```php
use Illuminate\Support\Facades\Http;
use STS\Docent\Contact\ContactSubmission;
use STS\Docent\Facades\Docent;

Docent::contact(function (ContactSubmission $submission) {
    Ticket::open(
        from: $submission->email,
        subject: $submission->subject,
        body: $submission->message,
        topic: $submission->field('topic'),
        user: $submission->user,
    );
});

Docent::contact(fn (ContactSubmission $submission) => Http::post(
    config('services.helpdesk.webhook'),
    $submission->toArray(),
)->throw());
```

`Docent::site('admin')->contact(...)` limits a callback to one site. The
`STS\Docent\Contact\Events\ContactSubmitted` event fires too, but a listener
doesn't count as a destination: anything can listen to an event, including a
debugging tool, so it proves nothing about the message reaching a person.

The email lists who sent the message, any custom fields, the docs page and
app page it came from, and the reader's browser. To add your own rows, such as
the account a signed-in reader belongs to or a link to them in your admin,
register `Docent::contactDetails()`. It returns rows keyed by label. A value
can be text, a URL (shown as a link), `['text' => ..., 'url' => ...]`, or null
to leave the row out. These rows appear only in the email.

```php
Docent::contactDetails(fn (ContactSubmission $submission) => $submission->user === null ? [] : [
    'Account' => $submission->user->account->name,
    'Admin' => route('admin.users.show', $submission->user),
]);
```

A callback that throws is reported and skipped, so the email still goes out
without its rows. `Docent::site('admin')->contactDetails(...)` limits one to a
site.

Each destination runs on its own. When one fails, Docent reports the exception
and still tells the visitor the message was sent if another destination
worked. When all of them fail, the visitor sees an error and keeps what they
typed. A callback that throws counts as failed, so call `->throw()` on an HTTP
request to have a bad response count too.

Add your own fields between the subject and the message. Types are `text`,
`textarea`, `email`, `url`, `tel`, `select`, and `checkbox`. Values arrive in
`$submission->fields`.

```php
'fields' => [
    ['name' => 'topic', 'label' => 'Topic', 'type' => 'select', 'required' => true,
     'options' => ['billing' => 'Billing', 'bug' => 'Something is broken']],
    ['name' => 'order_number', 'label' => 'Order number', 'placeholder' => 'e.g. 10042'],
],
```

To keep bots out, the form uses a hidden field only bots fill in, a minimum
time between loading the page and sending (`min_seconds`, default 3), and a
rate limit (`throttle`, default 5 per 10 minutes). A submission that fails the
hidden-field or timing check is dropped while the bot is told it was sent. For
a captcha, set `captcha.driver` to `turnstile`, `hcaptcha`, or `recaptcha`
(the v2 checkbox) and add your keys. The captcha script loads only when someone
opens the form. To use another service, implement
`STS\Docent\Contact\Captcha\CaptchaProvider` and name your class as the driver.

```php
'captcha' => [
    'driver' => 'turnstile',
    'site_key' => env('DOCENT_CONTACT_CAPTCHA_SITE_KEY'),
    'secret_key' => env('DOCENT_CONTACT_CAPTCHA_SECRET_KEY'),
],
```

To change the wording, set `title` (also the button's label), `description`,
or `sent_message` in the `contact` config; each site can set its own. Every
other string in the form, the confirmation, and the email is in the language
file. Publish it with `php artisan vendor:publish --tag=docent-lang`, or create
`lang/vendor/docent/en/ui.php` with only the keys you change:

```php
return [
    'contact' => [
        'message_placeholder' => 'Which screen were you on, and what went wrong?',
        'send' => 'Send to support',
    ],
];
```

Share-link readers never see the form, and its route refuses a share token.
Run `php artisan docent:check` after setting it up: a bad custom field or
captcha setting breaks every docs page, since each one draws the form.

### Keeping messages in the admin

With Docent's database on, the form can also keep every message for a
Messages page in the admin panel. It is off by default, because messages hold
names and email addresses:

```php
'contact' => [
    'inbox' => [
        'enabled' => true,
        'gate' => 'viewDocentInbox',
        'retention_days' => 90,
    ],
],
```

```php
Gate::define('viewDocentInbox', fn (User $user) => $user->isSupport());
```

The inbox counts as a destination, so it can replace email entirely. The
message is saved before anything else runs, so it survives a mail outage. If
the save itself fails, the visitor sees an error and keeps what they typed.

Reading messages takes the admin gate plus the inbox gate. Until you define the
inbox gate, nobody can read them, so an editor never sees customer emails by
accident. Support can open a message, reply through their own mail app, mark it
handled, or delete it. The insights page gains a "Pages that lead to messages"
list, which shows only page names and counts.

Messages older than `retention_days` are deleted whenever a new one arrives.
On a quiet site, schedule `php artisan docent:contact:prune` to enforce the
window anyway.

Run `php artisan migrate` after turning the inbox on to create its table.
`docent:check` reports a missing table, a missing database, and an inbox nobody
can read.

## Privacy-conscious insights

Docent can collect a small, first-party set of signals for improving the help
center: page views, searches and result clicks, no-click searches, Assistant
outcomes and citations, and thumbs feedback. It is off by default. A typeahead
session counts once: while a reader refines a query, Docent updates the same
search event, so reports reflect finished questions rather than keystroke
prefixes.

```php
'insights' => [
    'enabled' => true,
    'categories' => [
        'pages' => true,
        'search' => true,
        'assistant' => true,
    ],
    'retention_days' => 90,
    'store_query_text' => true,
    'redact_query_text' => true,
],
```

Run `php artisan migrate`, then open **Insights** in the gated
admin panel. The dashboard highlights top pages and searches, low-click
searches, unanswered questions, and negative feedback; the same privacy-safe
events can be exported as CSV. Schedule `php artisan docent:insights:prune` to
enforce retention.

The insight table never includes a user ID, IP address, session or conversation
ID, referrer, user agent, authorization/audience context, or generated answer
text. Common sensitive patterns in query and question text are redacted, and
the value is capped at 500 characters by default; set `store_query_text` to
`false` to omit it entirely. The existing
Assistant question log is separate, so also set `ai.log_questions` to `false`
when no raw Assistant questions should be retained anywhere.

## Search that understands questions

Docent ranks search results by title, section heading, description, author
keywords, and body content. It ignores common filler words, tolerates a small
typo in longer terms, and rewards pages that cover more of the query without
requiring every word to match. Everything stays local to your application; no
search service or AI provider is involved.

When readers use a different phrase than the guide itself, add a few quiet
aliases in front matter:

```yaml
search:
  keywords:
    - insert video
    - upload a movie
```

Keywords affect ranking only. They are not rendered, included in snippets, or
added to agent-readable output. Docent accepts up to 12 keywords of 80
characters each and validates them with `docent:check`.

Question-shaped English queries use a conservative stop-word list from
`docent.search.stop_words`. Replace the list—or set it to `[]`—for another
locale.

## Localize the reader UI

Docent translates its reader, search, Assistant, and widget interface from the
application locale. Publish the English source file with
`php artisan vendor:publish --tag=docent-lang`, then copy it to the locale you
support and translate its values. As with published Docent views, applications
that publish the language file own its drift and must merge new keys when they
upgrade Docent. Per-locale content trees are deliberately not supported; for
translated documentation content, configure a separate site per locale.

## Validate your docs like code

```bash
php artisan docent:check                       # check every site; errors exit 1
php artisan docent:check --site=admin          # check one site's corpus
php artisan docent:check --strict --site=admin # warnings fail too
```

The checker walks each selected tree and reports broken internal links, unknown
values, links, conditions, components, and audiences, nonexistent named routes,
missing includes and include cycles, missing images, duplicate slugs, heading
hierarchy jumps, and front matter problems. It also validates the complete site
map once, reporting invalid defaults, keys, paths, and overlapping routes. With
the contact form on, it reports a form with nowhere to send, and custom fields,
captcha settings, or recipient addresses that would break the form. Every
report has a file and line number, ready for CI.

The other maintenance commands follow the same selection rule: omitting
`--site` processes every configured site, while `--site=admin` processes only
that key. An unknown key exits with an error.

```bash
php artisan docent:clear --site=admin
php artisan docent:insights:prune --site=admin
```

`docent:install` is different by design: it scaffolds only the configured
default site's filesystem.

### Checks for host applications

Add the strict checker to your application's CI so documentation drift fails the build alongside your tests:

```yaml
- run: php artisan docent:check --strict
```

And test documentation visibility directly in your suite:

```php
use STS\Docent\Testing\InteractsWithDocs;

$this->docs()->page('billing/payment-methods')->as($admin)
    ->assertVisible()
    ->assertSee('Add a card');

$this->docs()->search('payroll', as: $member)
    ->assertMissing('Payroll Reports');
```

Per-page assertions cover intent; the sweep covers the whole tree. "Does my
entire docs site still return 200 for this role" is the single most useful
assertion in a permission-aware docs package:

```php
$this->docs()->as($member)->assertAllPagesRender();
```

Pages the viewer can't see are skipped rather than failed, and a failure names
every slug that broke along with its error. A sweep that reached no pages at all
fails too — otherwise a gate misconfigured to deny everything would report green.

For invariants of your own, `pages()` hands you the real slug list — Docent's own
derivation, including the `index.md` conventions — so you never have to
reconstruct it with a `Finder` loop:

```php
foreach ($this->docs()->pages() as $slug) {
    // every page is in navigation, has a description, whatever you need
}
```

## The UI

A polished reading experience out of the box, with no build step in your app:

- Three-column responsive layout with grouped sidebar and scroll-spy "On this page" rail
- ⌘K ranked search with section links, typo tolerance, keyboard navigation, and highlighted snippets
- Dark mode (system-aware, persisted)
- Server-side syntax highlighting (Phiki, dual light/dark themes), copy buttons, filename labels
- One accent color rebrands everything: `config/docent.php` → `theme.accent`
- Zero external requests; ~35KB CSS + ~51KB JS, shipped prebuilt
- An in-app help widget (`<x-docent::widget />`) that survives Livewire's `wire:navigate` and Turbo page changes with no glue code

Publish the views (`--tag=docent-views`) for deeper customization.

## Configuration

```php
// config/docent.php
return [
    'default' => 'public',

    // Shared defaults. Any site may override these sections.
    'database' => ['enabled' => true, 'connection' => null],
    'authorization' => ['denied_response' => 404],
    'search' => ['enabled' => true],
    'theme' => ['accent' => '#0284c7', 'logo' => null],

    'sites' => [
        'public' => [
            'name' => 'Help Center',
            'description' => 'Product documentation for customers.',
            'route' => [
                'prefix' => 'help',
                'domain' => null,
                'middleware' => ['web'],
            ],
            'filesystem' => ['path' => resource_path('docs-public')],
        ],

        'admin' => [
            'name' => 'Admin Docs',
            'description' => 'Internal operating documentation.',
            'route' => [
                'prefix' => 'admin/docs',
                'domain' => 'admin.example.com',
                'middleware' => ['web', 'auth'],
            ],
            'filesystem' => ['path' => resource_path('docs-admin')],
            'admin' => [
                'enabled' => true,
                'path' => 'admin',
                'gate' => 'manageAdminDocs',
            ],
            'theme' => ['accent' => '#e11d48'],
        ],
    ],
];
```

Configuration resolves in three levels: the site entry, then a top-level shared
value, then the package default. `theme`, `search`, `ai`, `insights`,
`contact`, `content`, `database`, `cache`, `authorization`, and `widget` can
therefore be shared or overridden per site. Site identity and routing never cascade: `name`,
`description`, `route`, `filesystem`, `admin`, `navigation`, and `layouts` must
live inside the site entry.

The shipped `docs` key keeps the zero-config filesystem fallback of
`resource_path('docs')`. Every other site key must set `filesystem.path`.

Every route name includes its site key, including the shipped default site:

```php
route('docent.public.home');
route('docent.admin.show', ['slug' => 'internal/runbook']);
```

The old unkeyed `docent.*` route names were intentionally removed during 0.1.0
development. Use `docent.{key}.*` names in application code.

Target a site from the in-app help widget with its `site` attribute. Omitting it
uses `docent.default`, and multiple widgets may target different sites on the
same host page.

```blade
<x-docent::widget site="public" />
```

### Database tables

Docent creates a table only when a site turns on a feature that uses it:
database pages, insights, the Assistant's question log, or the contact inbox.
Turn the feature on, then run `php artisan migrate`. Turning another feature on
later works the same way, and an app that never turns one on gets no tables.

Each table goes on the `database.connection` of every site that uses it. A
connection that already has a table keeps it, so tables you made another way
don't stop `migrate`. If you later point a site at a new connection, create
the tables there yourself. This command creates every Docent table on that
connection:

```bash
php artisan migrate --database=docs_db --path=vendor/stechstudio/laravel-docent/database/migrations
```

To own the migration files, publish them with
`php artisan vendor:publish --tag=docent-migrations`. A published copy replaces
the package's, and tables added in later versions still arrive with
`migrate`. To manage the tables yourself entirely, set
`database.migrations` to `false`.

Database-backed content, Assistant questions, and insight events share their
tables but are isolated by a `site` column. Page identity is `(site, slug)`, so
the same slug may exist once on every site while duplicates within one site are
rejected.

Admin image uploads are isolated the same way. Docent stores each file on the
site's configured disk under `docent/{site}/`, and each site's `_uploads` route
serves only its own directory. Two sites can safely share one disk: a private
site's images stay behind that site's middleware, even when a public site
serves uploads from the same disk.

One lifecycle rule for host code: Docent selects the current site when the
request's route is matched. Injecting `DocentManager` or any other Docent
service works everywhere inside a Docent request, controllers and route
middleware included. Code that runs before routing, such as a global
middleware, should call `Docent::site('key')` instead, because an injection
that early holds the default site's instance.

## Requirements

- PHP 8.3+
- Laravel 12 or 13

## Development

This repo ships a full demo app via [Testbench Workbench](https://packages.tools/testbench):

```bash
composer install
composer serve     # boots a demo SaaS with docs at /docs
composer test
composer lint      # Pint code style
composer analyse   # PHPStan (larastan), level 6
npx playwright install chromium
npm run test:browser  # Chromium browser and accessibility suite
```

Log in as `/demo/login/admin` or `/demo/login/member` to see contextual documentation change with the viewer.

## License

MIT
