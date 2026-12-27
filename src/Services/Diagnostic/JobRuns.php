<?php

namespace RattingManager\Services\Diagnostic;

use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Support\Facades\DB;
use RattingManager\Services\Configuration\Settings;

/**
 * When each scheduled job last finished, so Diagnostics can say that one has
 * stopped. SeAT's schedules table only says a job is meant to run.
 */
class JobRuns
{
    /**
     * Schedule line => the setting its last finish is kept under. One each,
     * since jobs finish side by side and would overwrite each other in one.
     */
    public const JOBS = [
        'ratting-manager:process' => 'state.ran_process',
        'ratting-manager:process --days=31' => 'state.ran_process_wide',
        'ratting-manager:resolve-characters --requested' => 'state.ran_resolve_requested',
        'ratting-manager:resolve-characters' => 'state.ran_resolve_characters',
        'ratting-manager:notify' => 'state.ran_notify',
        'ratting-manager:poll-system-kills' => 'state.ran_poll_system_kills',
        'ratting-manager:send-reports' => 'state.ran_send_reports',
        'ratting-manager:plugin-health' => 'state.ran_plugin_health',
        'ratting-manager:track-departures' => 'state.ran_track_departures',
        'ratting-manager:drop-old-ticks' => 'state.ran_drop_old_ticks',
    ];

    public const OK = 'ok';
    public const WAITING = 'waiting';
    public const STOPPED = 'stopped';

    /** However often a job runs, it has this long before it counts as stopped: a lookup or an import can take a while. */
    private const SLACK_MINUTES = 60;

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;
    }

    /**
     * Called by a command once the work its schedule line stands for is done.
     * A run that stepped aside for another, or did only part of it, is not one.
     *
     * @param string[] $failed the parts of the job that did not work
     */
    public function finished(string $job, array $failed = []): void
    {
        // A job with no run on record is only late once it has had the time to
        // come round, so this says since when they are kept.
        if ($this->settings->get('state.job_runs_since') === null) {
            $this->settings->set('state.job_runs_since', now()->toDateTimeString());
        }

        $this->settings->set(self::JOBS[$job], ['at' => now()->toDateTimeString(), 'failed' => $failed]);
    }

    /**
     * Every job on SeAT's schedule, held against the times it is due there,
     * since an operator can change those.
     *
     * @return array<string, array{last: ?string, standing: string, failed: string[]}>
     */
    public function report(): array
    {
        $schedules = DB::table('schedules')->whereIn('command', array_keys(self::JOBS))->pluck('expression', 'command');
        $since = $this->settings->get('state.job_runs_since');
        $report = [];

        foreach (self::JOBS as $job => $key) {
            if (!isset($schedules[$job])) {
                continue;
            }

            $run = $this->settings->get($key);
            $last = $run['at'] ?? null;
            $report[$job] = [
                'last' => $last,
                'standing' => self::standing($last, $since, self::limit((string) $schedules[$job], now())),
                'failed' => $run['failed'] ?? [],
            ];
        }

        return $report;
    }

    /**
     * Whether a job that last finished then has stopped. One that never has is
     * held against when runs were first kept.
     */
    public static function standing(?string $last, ?string $since, ?Carbon $limit): string
    {
        $from = $last ?? $since;

        if ($limit !== null && $from !== null && Carbon::parse($from)->lt($limit)) {
            return self::STOPPED;
        }

        return $last === null ? self::WAITING : self::OK;
    }

    /**
     * A last finish before this means two due runs in a row have not finished.
     * Two, because the latest may still be going, or have been missed while
     * the containers restarted.
     */
    private static function limit(string $expression, Carbon $now): ?Carbon
    {
        if (!CronExpression::isValidExpression($expression)) {
            return null;
        }

        $due = Carbon::instance((new CronExpression($expression))->getPreviousRunDate($now, 1, true));

        return $due->min($now->copy()->subMinutes(self::SLACK_MINUTES));
    }
}
