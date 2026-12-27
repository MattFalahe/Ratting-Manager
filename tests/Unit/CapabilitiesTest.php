<?php

namespace RattingManager\Tests\Unit;

use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RattingManager\Services\Ecosystem\Capabilities;

class CapabilitiesTest extends TestCase
{
    private static function at(string $when): Carbon
    {
        return Carbon::parse($when, 'UTC');
    }

    public function test_the_window_starts_at_the_start_of_the_day_and_runs_to_now(): void
    {
        [$from, $to] = Capabilities::window(6, self::at('2026-12-03 22:41:07'));

        $this->assertSame('2026-06-03 00:00:00', $from->toDateTimeString());
        $this->assertSame('2026-12-03 22:41:07', $to->toDateTimeString());
    }

    public function test_the_window_is_the_same_all_day(): void
    {
        [$morning] = Capabilities::window(6, self::at('2026-12-03 00:00:01'));
        [$night] = Capabilities::window(6, self::at('2026-12-03 23:59:59'));

        $this->assertSame($morning->toDateTimeString(), $night->toDateTimeString());
    }

    public function test_months_are_held_between_one_and_a_year(): void
    {
        $now = self::at('2026-12-03 12:00:00');

        $this->assertSame('2026-11-03 00:00:00', Capabilities::window(0, $now)[0]->toDateTimeString());
        $this->assertSame('2026-11-03 00:00:00', Capabilities::window(-4, $now)[0]->toDateTimeString());
        $this->assertSame(Capabilities::window(12, $now)[0]->toDateTimeString(), Capabilities::window(60, $now)[0]->toDateTimeString());
    }

    public function test_a_year_back_never_starts_before_the_first_day_kept(): void
    {
        // Twelve months back is a day further than the 365 days kept.
        [$from] = Capabilities::window(12, self::at('2026-12-03 12:00:00'));

        $this->assertSame('2025-12-04 00:00:00', $from->toDateTimeString());
    }

    public function test_calendar_months_are_whole_and_this_one_is_the_last(): void
    {
        $now = self::at('2026-12-31 23:00:00');

        $this->assertSame('2026-12', Capabilities::firstMonth(1, $now));
        $this->assertSame('2026-01', Capabilities::firstMonth(12, $now));
        $this->assertSame('2026-12', Capabilities::firstMonth(0, $now));
        $this->assertSame('2024-12', Capabilities::firstMonth(500, $now));
    }

    public function test_a_calendar_month_adds_up_its_systems_and_names_them_most_first(): void
    {
        $row = fn (int $id, string $month, int $system, float $bounty, float $ess, float $tax) => (object) [
            'character_id' => $id, 'month' => $month, 'solar_system_id' => $system,
            'bounty' => $bounty, 'ess' => $ess, 'estimated' => 0, 'corp_tax' => $tax,
        ];
        $months = Capabilities::byMonth([
            $row(93000001, '2026-11', 30000001, 100.0, 50.0, 15.0),
            $row(93000001, '2026-11', 30000002, 900.0, 0.0, 90.0),
            $row(93000001, '2026-12', 0, 10.0, 0.0, 1.0),
            $row(93000002, '2026-11', 30000001, 5.0, 0.0, 0.5),
        ]);

        $this->assertSame(1050.0, $months[93000001]['2026-11']['received']);
        $this->assertSame(50.0, $months[93000001]['2026-11']['ess']);
        $this->assertSame(105.0, $months[93000001]['2026-11']['corp_tax']);
        $this->assertSame(1155.0, $months[93000001]['2026-11']['ratted']);
        $this->assertSame([30000002 => 900.0, 30000001 => 150.0], $months[93000001]['2026-11']['systems']);
        $this->assertSame([], $months[93000001]['2026-12']['systems']);
        $this->assertSame(5.0, $months[93000002]['2026-11']['received']);
    }

    public function test_the_end_of_a_long_month_does_not_run_into_the_next(): void
    {
        [$from] = Capabilities::window(1, self::at('2026-03-31 08:00:00'));

        $this->assertSame('2026-02-28 00:00:00', $from->toDateTimeString());
    }

    public function test_character_ids_are_kept_once_in_the_order_given(): void
    {
        $this->assertSame([93000001, 93000002, 93000003], Capabilities::characterIds([93000001, '93000002', 93000001, 0, -5, '93000003']));
        $this->assertSame([], Capabilities::characterIds([]));
    }

    public function test_more_characters_than_one_call_takes_are_refused_not_cut_short(): void
    {
        $this->assertCount(Capabilities::MAX_CHARACTERS, Capabilities::characterIds(range(1, Capabilities::MAX_CHARACTERS)));

        $this->expectException(InvalidArgumentException::class);
        Capabilities::characterIds(range(1, Capabilities::MAX_CHARACTERS + 1));
    }

    public function test_nothing_has_every_figure_at_zero(): void
    {
        $nothing = Capabilities::nothing();

        $this->assertSame(
            ['received', 'bounty', 'ess', 'estimated', 'corp_tax', 'ratted', 'ticks', 'minutes', 'active_days', 'isk_per_hour', 'last_tick'],
            array_keys($nothing)
        );
        $this->assertNull($nothing['last_tick']);
        foreach (['received', 'bounty', 'ess', 'estimated', 'corp_tax', 'ratted', 'isk_per_hour'] as $isk) {
            $this->assertSame(0.0, $nothing[$isk], $isk);
        }
        foreach (['ticks', 'minutes', 'active_days'] as $count) {
            $this->assertSame(0, $nothing[$count], $count);
        }
    }

    public function test_the_provider_registers_exactly_what_the_manifest_lists(): void
    {
        $root = dirname(__DIR__, 2);
        $manifest = json_decode(file_get_contents($root . '/ecosystem.json'), true);
        preg_match_all("/registerCapability\\('ratting-manager', '([a-zA-Z.]+)'/", file_get_contents($root . '/src/RattingManagerServiceProvider.php'), $m);

        $listed = $manifest['capabilities']['provides'];
        sort($listed);
        $registered = $m[1];
        sort($registered);

        $this->assertSame($listed, $registered);
        $this->assertCount(5, $registered);
    }
}
