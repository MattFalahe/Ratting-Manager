<?php

namespace RattingManager\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RattingManager\Services\Diagnostic\JobRuns;
use RattingManager\Services\Ecosystem\Events;
use RattingManager\Services\Notification\Alerts\Alerts;
use RattingManager\Services\Notification\AlertState;
use RattingManager\Services\Notification\NotificationTypes;
use RattingManager\Services\Notification\WebhookDeliveryService;

/**
 * Checks every alert and sends what is new. Each alert remembers what it has
 * sent, so running this often never sends the same thing twice.
 */
class NotifyCommand extends Command
{
    protected $signature = 'ratting-manager:notify
                            {--only= : One alert type, such as special_spawn}';

    protected $description = 'Send Ratting Manager alerts: special spawns, ships and capsules lost, outsiders, stalled data, untracked ratters and players gone quiet';

    public function handle(): int
    {
        $only = $this->option('only');
        if ($only && !isset(Alerts::CLASSES[$only])) {
            $this->error('Unknown alert type. One of: ' . implode(', ', array_keys(Alerts::CLASSES)));

            return Command::FAILURE;
        }

        // Its own lock: alerts only read the ratting data, so they need not
        // wait for an import, but two runs at once could send twice.
        $lock = Cache::lock('ratting-manager:notify', 900);
        if (!$lock->get()) {
            $this->warn('Another alert run is going. Skipping.');

            return Command::SUCCESS;
        }

        try {
            NotificationTypes::ensureRows();
            $failed = [];

            foreach (Alerts::CLASSES as $type => $class) {
                if ($only && $only !== $type) {
                    continue;
                }

                try {
                    $sent = Alerts::make($type)->run();
                    $this->line(sprintf('  %-18s %d post(s)', $type, $sent));
                } catch (\Throwable $e) {
                    // One alert failing must not stop the others.
                    report($e);
                    $failed[] = $type;
                    $this->error(sprintf('  %-18s failed: %s', $type, $e->getMessage()));
                }
            }

            // For plugins subscribed through Manager Core, which need the
            // event whether or not a webhook here posts it.
            if (!$only) {
                try {
                    $published = app(Events::class)->goneQuiet();
                    $this->line(sprintf('  %-18s %d event(s) for other plugins', 'gone_quiet', $published));
                } catch (\Throwable $e) {
                    report($e);
                    $failed[] = 'gone_quiet events';
                    $this->error(sprintf('  %-18s events failed: %s', 'gone_quiet', $e->getMessage()));
                }
            }

            WebhookDeliveryService::prune();
            app(AlertState::class)->prune();

            if (!$only) {
                app(JobRuns::class)->finished('ratting-manager:notify', $failed);
            }
        } finally {
            $lock->release();
        }

        return Command::SUCCESS;
    }
}
