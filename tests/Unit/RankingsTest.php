<?php

namespace RattingManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RattingManager\Services\Configuration\Settings;
use RattingManager\Services\Configuration\SettingsRegistry;
use RattingManager\Services\Notification\AlertState;
use RattingManager\Services\Notification\Notifier;
use RattingManager\Services\Notification\Reports\RankingChoices;
use RattingManager\Services\Notification\Reports\RattingReports;
use RattingManager\Services\Ratting\Insights;
use RattingManager\Services\Ratting\RattingMetrics;

/** The Rankings posts as an admin set them up, built by the code that sends them. */
class RankingsTest extends TestCase
{
    /** @param array<string, array> $stored */
    private function settings(array $stored = []): Settings
    {
        $settings = $this->createStub(Settings::class);
        $settings->method('get')->willReturnCallback(fn ($key) => $stored[$key] ?? SettingsRegistry::default($key));

        return $settings;
    }

    private function embed(array $stored = [], string $type = 'rankings_weekly'): array
    {
        $reports = new RattingReports(
            $this->createStub(Notifier::class),
            $this->createStub(AlertState::class),
            $this->settings($stored),
            $this->createStub(RattingMetrics::class),
            $this->createStub(Insights::class)
        );

        return $reports->sample($type)->toDiscord()['embeds'][0];
    }

    private static function choices(array $figures): array
    {
        $choices = [];
        foreach (RankingChoices::BY as $by) {
            $choices[$by] = ['on' => array_key_exists($by, $figures), 'figures' => $figures[$by] ?? false];
        }

        return $choices;
    }

    public function test_nothing_changes_until_an_admin_picks_something(): void
    {
        $embed = $this->embed();

        $this->assertSame('Ranked by hours ratted, alts counted with their main. 3 player(s) ratted 50h 40m in total.', $embed['description']);
        $this->assertSame(['Most hours'], array_column($embed['fields'], 'name'));
        $this->assertStringContainsString('**Rykel Fairchilde** 20h 40m', $embed['fields'][0]['value']);
        $this->assertStringNotContainsString('ISK', json_encode($embed));
    }

    public function test_all_three_rank_by_their_own_figure(): void
    {
        $embed = $this->embed(['notifications.rankings_weekly' => self::choices(['hours' => true, 'isk' => true, 'rate' => true])]);

        $this->assertSame('Ranked by hours ratted, ISK earned and ISK per hour, alts counted with their main. 3 player(s) ratted 50h 40m and earned 4.29B ISK in total.', $embed['description']);
        $this->assertSame(['Most hours', 'Top earners', 'Best ISK per hour, an hour or more'], array_column($embed['fields'], 'name'));

        $first = fn ($i) => explode("\n", $embed['fields'][$i]['value'])[0];
        $this->assertStringEndsWith('**Rykel Fairchilde** 20h 40m', $first(0));
        $this->assertStringEndsWith('**Purpleshadez** 2.17B ISK', $first(1));
        $this->assertStringEndsWith('**Solo Ratter** 144.44M ISK/h', $first(2));
        $this->assertStringNotContainsString('tax', json_encode($embed));
    }

    public function test_hidden_figures_leave_names_in_order_and_no_total(): void
    {
        $embed = $this->embed(['notifications.rankings_weekly' => self::choices(['isk' => false, 'rate' => false])]);

        $this->assertSame('Ranked by ISK earned and ISK per hour, alts counted with their main. 3 player(s) ratted.', $embed['description']);
        $this->assertSame(['Top earners', 'Best ISK per hour, an hour or more'], array_column($embed['fields'], 'name'));
        foreach ($embed['fields'] as $field) {
            foreach (explode("\n", $field['value']) as $line) {
                $this->assertStringEndsWith('**', $line);
            }
        }
        $this->assertDoesNotMatchRegularExpression('/\d[MBhm]\b/', implode(' ', array_column($embed['fields'], 'value')) . $embed['description']);
    }

    public function test_each_ranking_hides_its_figures_on_its_own(): void
    {
        $embed = $this->embed(['notifications.rankings_weekly' => self::choices(['hours' => true, 'isk' => false])]);

        $this->assertStringContainsString('**Purpleshadez** 16h 40m', $embed['fields'][0]['value']);
        $this->assertStringNotContainsString('ISK', $embed['fields'][1]['value']);
        $this->assertStringEndsWith('3 player(s) ratted 50h 40m in total.', $embed['description']);
    }

    public function test_the_weekly_and_the_monthly_post_have_their_own_choices(): void
    {
        $stored = ['notifications.rankings_monthly' => self::choices(['rate' => true])];

        $this->assertSame(['Most hours'], array_column($this->embed($stored)['fields'], 'name'));
        $this->assertSame(['Best ISK per hour, an hour or more'], array_column($this->embed($stored, 'rankings_monthly')['fields'], 'name'));
    }

    public function test_a_choice_that_cannot_be_read_falls_back_to_hours(): void
    {
        foreach ([null, 'x', [], self::choices([])] as $stored) {
            $settings = $this->createStub(Settings::class);
            $settings->method('get')->willReturn($stored);
            $this->assertSame(['hours' => true], RankingChoices::chosen($settings, 'rankings_weekly'));
        }
    }
}
