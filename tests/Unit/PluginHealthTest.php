<?php

namespace RattingManager\Tests\Unit;

use Carbon\Carbon;
use PHPUnit\Framework\TestCase;
use RattingManager\Services\Notification\NotificationTypes;
use RattingManager\Services\Notification\PluginHealth;

class PluginHealthTest extends TestCase
{
    private static function webhook(array $with = []): array
    {
        return $with + [
            'id' => 1, 'name' => 'Directors', 'enabled' => true, 'url_lost' => false, 'untracked' => null,
            'last_success' => null, 'last_failure' => null, 'last_error' => null,
        ];
    }

    private static function keys(bool $tracking, array $webhooks, array $unreached = [], bool $outsidersBlind = false): array
    {
        return array_column(PluginHealth::describe($tracking, $webhooks, $unreached, $outsidersBlind), 'key');
    }

    private static function sentFor(array $findings, string $at): array
    {
        return ['fingerprint' => PluginHealth::fingerprint($findings), 'sent_at' => $at];
    }

    public function test_it_has_a_group_of_its_own(): void
    {
        $this->assertSame([PluginHealth::TYPE], NotificationTypes::keys(NotificationTypes::PLUGIN));
        $this->assertNotContains(PluginHealth::TYPE, NotificationTypes::keys(NotificationTypes::ALERTS));
    }

    public function test_a_server_with_nothing_wrong_has_no_findings(): void
    {
        $this->assertSame([], self::keys(true, [self::webhook()]));
    }

    public function test_the_post_going_nowhere_is_not_a_finding_of_its_own(): void
    {
        $this->assertSame([], self::keys(true, [self::webhook()], [PluginHealth::TYPE => 'Plugin Health']));
        $this->assertSame(['types_unreached:gone_quiet'], self::keys(true, [self::webhook()], [PluginHealth::TYPE => 'Plugin Health', 'gone_quiet' => 'Ratter gone quiet']));
    }

    /** Every type goes nowhere then, so each of them would only be the same news again. */
    public function test_no_way_out_is_said_once(): void
    {
        $this->assertSame(['no_webhooks'], self::keys(true, [], ['gone_quiet' => 'Ratter gone quiet'], true));
        $this->assertSame(['webhooks_off'], self::keys(true, [self::webhook(['enabled' => false])], ['gone_quiet' => 'Ratter gone quiet']));
    }

    public function test_with_nothing_tracked_only_the_webhooks_themselves_are_looked_at(): void
    {
        $this->assertSame(
            ['no_corporations', 'webhook_url_lost:1'],
            self::keys(false, [self::webhook(['url_lost' => true, 'untracked' => 'Gone Corp'])], ['gone_quiet' => 'Ratter gone quiet'], true)
        );
    }

    public function test_a_webhook_is_failing_only_until_something_gets_through(): void
    {
        $failed = ['last_failure' => '2026-12-10 12:00:00', 'last_error' => 'HTTP 404: Unknown Webhook'];

        $this->assertSame(['webhook_failing:1'], self::keys(true, [self::webhook($failed)]));
        $this->assertSame(['webhook_failing:1'], self::keys(true, [self::webhook($failed + ['last_success' => '2026-12-10 11:00:00'])]));
        $this->assertSame([], self::keys(true, [self::webhook($failed + ['last_success' => '2026-12-10 13:00:00'])]));
        $this->assertSame([], self::keys(true, [self::webhook(['id' => 2]), self::webhook($failed + ['enabled' => false])]));
    }

    public function test_a_webhook_url_never_reaches_the_post(): void
    {
        $findings = PluginHealth::describe(true, [self::webhook([
            'last_failure' => '2026-12-10 12:00:00',
            'last_error' => "cURL error 28 for https://discord.com/api/webhooks/1/secret\n  timed out",
        ])], [], false);

        $this->assertStringNotContainsString('secret', json_encode(PluginHealth::message($findings)->toDiscord()));
        $this->assertStringContainsString('cURL error 28 for [URL] timed out', $findings[0]['detail']);
    }

    public function test_the_same_trouble_with_another_webhook_or_type_is_news(): void
    {
        $one = PluginHealth::describe(true, [self::webhook(['url_lost' => true])], [], false);
        $two = PluginHealth::describe(true, [self::webhook(['id' => 2, 'url_lost' => true])], [], false);
        $renamed = PluginHealth::describe(true, [self::webhook(['name' => 'Leads', 'url_lost' => true])], [], false);

        $this->assertNotSame(PluginHealth::fingerprint($one), PluginHealth::fingerprint($two));
        $this->assertSame(PluginHealth::fingerprint($one), PluginHealth::fingerprint($renamed));
    }

    public function test_when_the_list_is_due(): void
    {
        $now = Carbon::parse('2026-12-13 05:13:00');
        $findings = PluginHealth::describe(true, [self::webhook(['url_lost' => true])], [], false);
        $others = PluginHealth::describe(true, [self::webhook()], [], true);

        $this->assertFalse(PluginHealth::due([], null, $now), 'an all-clear nobody asked for');
        $this->assertTrue(PluginHealth::due($findings, null, $now), 'the first list');
        $this->assertFalse(PluginHealth::due($findings, self::sentFor($findings, '2026-12-12 05:13:04'), $now), 'nothing changed');
        $this->assertTrue(PluginHealth::due($others, self::sentFor($findings, '2026-12-12 05:13:04'), $now), 'the list changed');
        $this->assertTrue(PluginHealth::due([], self::sentFor($findings, '2026-12-12 05:13:04'), $now), 'the all-clear');
        $this->assertTrue(PluginHealth::due($findings, self::sentFor($findings, '2026-12-06 05:13:04'), $now), 'a week on, seconds early');
        $this->assertFalse(PluginHealth::due($findings, self::sentFor($findings, '2026-12-07 05:13:04'), $now), 'six days on');
    }

    public function test_every_finding_has_its_texts_and_fits_discord(): void
    {
        $webhooks = [];
        foreach (range(1, 6) as $id) {
            $webhooks[] = self::webhook(['id' => $id, 'name' => str_repeat('W', 255), 'untracked' => 'Gone Corp', 'last_failure' => '2026-12-10 12:00:00', 'last_error' => str_repeat('x', 500)]);
        }
        $webhooks[] = self::webhook(['id' => 7, 'url_lost' => true]);
        $types = array_combine(NotificationTypes::keys(), array_map([NotificationTypes::class, 'name'], NotificationTypes::keys()));

        $findings = array_merge(
            PluginHealth::describe(false, [], [], false),
            PluginHealth::describe(true, [self::webhook(['enabled' => false])], [], false),
            PluginHealth::describe(true, $webhooks, $types, true)
        );
        foreach ($findings as $finding) {
            foreach (['title', 'detail', 'action'] as $part) {
                $this->assertStringNotContainsString('ratting-manager::', $finding[$part]);
                $this->assertDoesNotMatchRegularExpression('/:(count|names|webhook|corporation|time|error|list|action)\b/', $finding[$part]);
            }
        }

        $embed = PluginHealth::message($findings)->toDiscord()['embeds'][0];
        $this->assertCount(10, $embed['fields']);
        $this->assertStringContainsString('And ' . (count($findings) - 10) . ' more.', $embed['description']);
        foreach ($embed['fields'] as $field) {
            $this->assertStringContainsString('**Where:**', $field['value']);
        }
    }

    public function test_the_all_clear_and_the_sample(): void
    {
        $this->assertSame('Ratting Manager: nothing outstanding', PluginHealth::message([])->title());

        $sample = PluginHealth::sample()->toDiscord()['embeds'][0];
        $this->assertSame('Ratting Manager health: 2 thing(s) to look at', $sample['title']);
        $this->assertStringContainsString('Wallet token lost', $sample['fields'][0]['value']);
        $this->assertStringContainsString('*Where:*', PluginHealth::sample()->toSlack()['text']);
    }
}
