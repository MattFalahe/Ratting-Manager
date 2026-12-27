<?php

namespace RattingManager\Tests\Unit;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use RattingManager\Services\Diagnostic\JobRuns;

class JobRunsTest extends TestCase
{
    /** Two due runs ago. */
    private const LIMIT = '2026-12-25 11:20:00';

    private static function standing(?string $last, ?string $since): string
    {
        return JobRuns::standing($last, $since, Carbon::parse(self::LIMIT));
    }

    public function test_a_job_that_finished_since_is_fine(): void
    {
        $this->assertSame(JobRuns::OK, self::standing('2026-12-26 11:20:04', '2026-12-01 00:00:00'));
        $this->assertSame(JobRuns::OK, self::standing('2026-12-25 11:20:00', '2026-12-01 00:00:00'));
    }

    public function test_a_job_that_missed_two_runs_has_stopped(): void
    {
        $this->assertSame(JobRuns::STOPPED, self::standing('2026-12-24 11:20:04', '2026-12-01 00:00:00'));
    }

    public function test_a_job_with_no_run_on_record_gets_time_to_come_round(): void
    {
        $this->assertSame(JobRuns::WAITING, self::standing(null, null));
        $this->assertSame(JobRuns::WAITING, self::standing(null, '2026-12-25 18:00:00'));
        $this->assertSame(JobRuns::STOPPED, self::standing(null, '2026-12-24 18:00:00'));
    }

    public function test_a_schedule_that_cannot_be_read_is_never_called_late(): void
    {
        $this->assertSame(JobRuns::OK, JobRuns::standing('2020-01-01 00:00:00', null, null));
    }
}
