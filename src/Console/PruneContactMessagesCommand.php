<?php

declare(strict_types=1);

namespace STS\Docent\Console;

use Illuminate\Console\Command;
use LogicException;
use STS\Docent\Contact\ContactForm;
use STS\Docent\Sites\SiteRegistry;

final class PruneContactMessagesCommand extends Command
{
    protected $signature = 'docent:contact:prune
        {--days= : Override the configured retention window}
        {--site= : Prune only the selected Docent site}';

    protected $description = 'Delete stored Docent contact messages older than the configured retention window';

    public function handle(SiteRegistry $sites): int
    {
        $days = $this->option('days');
        $retention = $days === null ? null : max(1, (int) $days);
        $keys = $this->selectedSites($sites);

        if ($keys === null) {
            return self::FAILURE;
        }

        $deleted = 0;

        foreach ($keys as $key) {
            $form = $sites->serviceFor($key, ContactForm::class);

            if (! $form instanceof ContactForm) {
                throw new LogicException("The Docent site [{$key}] did not provide a contact form.");
            }

            if ($form->storesMessages()) {
                $deleted += $form->pruneMessages($retention);
            }
        }

        $this->components->info("Pruned {$deleted} Docent contact message".($deleted === 1 ? '.' : 's.'));

        return self::SUCCESS;
    }

    /** @return null|list<string> */
    private function selectedSites(SiteRegistry $sites): ?array
    {
        $selected = $this->option('site');
        $keys = $sites->keys();

        if ($selected === null) {
            return $keys;
        }

        if (! in_array($selected, $keys, true)) {
            $this->components->error('Unknown Docent site ['.$selected.'].');

            return null;
        }

        return [$selected];
    }
}
