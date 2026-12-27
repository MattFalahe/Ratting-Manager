<?php

namespace RattingManager\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use RattingManager\Services\Diagnostic\JobRuns;
use RattingManager\Services\Notification\NotificationTypes;
use RattingManager\Services\Notification\PluginHealth;

/**
 * Sends the Plugin Health post when the list behind it has changed, or when
 * something has been left on it for a week.
 */
class PluginHealthCommand extends Command
{
    protected $signature = 'ratting-manager:plugin-health
                            {--show : List the findings here and send nothing}
                            {--force : Send the list even if nothing on it has changed}';

    protected $description = 'Report notifications that reach nobody, webhooks that refuse posts and settings still to make';

    public function handle(PluginHealth $health): int
    {
        if ($this->option('show')) {
            return $this->show($health);
        }

        $lock = Cache::lock('ratting-manager:plugin-health', 300);
        if (!$lock->get()) {
            $this->warn('The plugin health check is already running. Skipping.');

            return Command::SUCCESS;
        }

        try {
            NotificationTypes::ensureRows();
            $sent = $health->run((bool) $this->option('force'));
            app(JobRuns::class)->finished('ratting-manager:plugin-health');
        } finally {
            $lock->release();
        }

        if ($sent === false) {
            $this->error('No webhook took the Plugin Health post. The next run tries again.');

            return Command::FAILURE;
        }

        $this->line($sent
            ? 'Plugin Health sent.'
            : 'Nothing sent: no webhook is ticked for Plugin Health, or nothing has changed since the last one.');

        return Command::SUCCESS;
    }

    private function show(PluginHealth $health): int
    {
        $findings = $health->findings();
        if ($findings === []) {
            $this->info('Nothing outstanding.');
        }

        foreach ($findings as $finding) {
            $this->line($finding['title']);
            $this->line('    ' . $finding['detail']);
            $this->line('    Where: ' . $finding['action']);
        }

        if (!$health->hasRecipients()) {
            $this->warn('No webhook is ticked for Plugin Health, so this is not sent anywhere. Tick one under Settings, Notifications.');
        }

        return Command::SUCCESS;
    }
}
