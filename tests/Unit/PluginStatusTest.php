<?php

namespace RattingManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RattingManager\Services\Ecosystem\PluginStatus;

class PluginStatusTest extends TestCase
{
    private const NONE = [
        'manager-core' => false,
        'manager-core-events' => false,
        'hr-manager' => false,
        'hr-manager-ratting' => false,
        'corp-wallet-manager' => false,
        'corp-wallet-manager-ratting' => false,
        'seat-broadcast' => false,
        'seat-connector' => false,
        'warlof-discord' => false,
    ];

    /** The rules as another plugin would use them: Manager Core connected, one partner reached through it. */
    private const LINKED = [
        'manager-core' => ['name' => 'Manager Core', 'role' => PluginStatus::CRUCIAL, 'ready' => true, 'via' => null],
        'corp-wallet-manager' => ['name' => 'Corp Wallet Manager', 'role' => PluginStatus::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
    ];

    private const LINKED_FEATURES = [
        'wallet-signals' => [
            ['role' => PluginStatus::CRUCIAL, 'any' => ['manager-core']],
            ['role' => PluginStatus::OPTIONAL, 'any' => ['corp-wallet-manager']],
        ],
    ];

    private static function labels(array $badges): array
    {
        return array_map(fn (array $b) => $b['label'] . '/' . $b['tone'] . ($b['pulse'] ? '/pulse' : ''), $badges);
    }

    public function test_manager_core_is_connected_and_recommended_when_missing(): void
    {
        $there = PluginStatus::resolve(['manager-core' => true, 'manager-core-events' => true] + self::NONE);
        $this->assertSame(['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true, 'events' => true], $there['hub']);
        $this->assertSame(['Installed/success'], self::labels($there['plugins']['manager-core']['badges']));

        $missing = PluginStatus::resolve(self::NONE);
        $this->assertSame(['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false, 'events' => false], $missing['hub']);
        $this->assertSame(['Not installed/danger/pulse', 'Recommended/info'], self::labels($missing['plugins']['manager-core']['badges']));
    }

    public function test_a_manager_core_that_drops_the_events_asks_for_the_update(): void
    {
        $older = PluginStatus::resolve(['manager-core' => true] + self::NONE);
        $this->assertSame(['state' => 'yellow', 'banner' => 'Update to 1.2.1', 'coming_soon' => false, 'installed' => true, 'events' => false], $older['hub']);
        $this->assertSame(['Installed/success', 'Update to 1.2.1/warning'], self::labels($older['plugins']['manager-core']['badges']));

        // The figures still flow, so HR's feature does not wait on it.
        $hr = PluginStatus::resolve(['manager-core' => true, 'hr-manager' => true, 'hr-manager-ratting' => true] + self::NONE);
        $this->assertSame('on', $hr['features']['hr-ratting']['state']);
        $this->assertSame(['Installed/success'], self::labels($hr['plugins']['hr-manager']['badges']));
    }

    public function test_hr_needs_manager_core_and_a_release_that_reads_the_figures(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('red', $none['features']['hr-ratting']['state']);
        $this->assertSame('Manager Core and HR Manager 1.0.2 or newer', $none['features']['hr-ratting']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($none['plugins']['hr-manager']['badges']));

        // An older HR Manager is installed but does not read them yet.
        $older = PluginStatus::resolve(['manager-core' => true, 'hr-manager' => true] + self::NONE);
        $this->assertSame('yellow', $older['features']['hr-ratting']['state']);
        $this->assertSame('Plugin not installed', $older['features']['hr-ratting']['banner']);
        $this->assertSame('HR Manager 1.0.2 or newer', $older['features']['hr-ratting']['needs']);
        $this->assertSame(['Installed/success'], self::labels($older['plugins']['hr-manager']['badges']));

        $reads = PluginStatus::resolve(['manager-core' => true, 'hr-manager' => true, 'hr-manager-ratting' => true] + self::NONE);
        $this->assertSame('on', $reads['features']['hr-ratting']['state']);
        $this->assertNull($reads['features']['hr-ratting']['banner']);

        $cutOff = PluginStatus::resolve(['hr-manager' => true, 'hr-manager-ratting' => true] + self::NONE);
        $this->assertSame('red', $cutOff['features']['hr-ratting']['state']);
        $this->assertSame('Manager Core', $cutOff['features']['hr-ratting']['needs']);
        $this->assertSame(['Installed/success', 'Needs Manager Core/danger'], self::labels($cutOff['plugins']['hr-manager']['badges']));
    }

    public function test_corp_wallet_manager_needs_manager_core_and_a_release_that_reads_the_figures(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('red', $none['features']['cwm-ratting']['state']);
        $this->assertSame('Manager Core and Corp Wallet Manager 3.0.3 or newer', $none['features']['cwm-ratting']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($none['plugins']['corp-wallet-manager']['badges']));

        // An older Corp Wallet Manager is installed but does not read them.
        $older = PluginStatus::resolve(['manager-core' => true, 'corp-wallet-manager' => true] + self::NONE);
        $this->assertSame('yellow', $older['features']['cwm-ratting']['state']);
        $this->assertSame('Plugin not installed', $older['features']['cwm-ratting']['banner']);
        $this->assertSame('Corp Wallet Manager 3.0.3 or newer', $older['features']['cwm-ratting']['needs']);
        $this->assertSame(['Installed/success'], self::labels($older['plugins']['corp-wallet-manager']['badges']));

        $reads = PluginStatus::resolve(['manager-core' => true, 'corp-wallet-manager' => true, 'corp-wallet-manager-ratting' => true] + self::NONE);
        $this->assertSame('on', $reads['features']['cwm-ratting']['state']);
        $this->assertNull($reads['features']['cwm-ratting']['banner']);

        $cutOff = PluginStatus::resolve(['corp-wallet-manager' => true, 'corp-wallet-manager-ratting' => true] + self::NONE);
        $this->assertSame('red', $cutOff['features']['cwm-ratting']['state']);
        $this->assertSame('Manager Core', $cutOff['features']['cwm-ratting']['needs']);
        $this->assertSame(['Installed/success', 'Needs Manager Core/danger'], self::labels($cutOff['plugins']['corp-wallet-manager']['badges']));
    }

    public function test_role_names_need_one_discord_plugin_and_say_which(): void
    {
        $none = PluginStatus::resolve(self::NONE);
        $this->assertSame('yellow', $none['features']['role-names']['state']);
        $this->assertSame('Plugin not installed', $none['features']['role-names']['banner']);
        $this->assertSame('SeAT Broadcast or SeAT Connector', $none['features']['role-names']['needs']);
        $this->assertSame(['Not installed/warning'], self::labels($none['plugins']['seat-broadcast']['badges']));

        foreach (['seat-broadcast' => 'SeAT Broadcast', 'seat-connector' => 'SeAT Connector', 'warlof-discord' => 'Warlof Discord'] as $key => $name) {
            $status = PluginStatus::resolve([$key => true] + self::NONE);
            $this->assertSame('on', $status['features']['role-names']['state'], $key);
            $this->assertNull($status['features']['role-names']['banner'], $key);
            $this->assertSame($name, $status['features']['role-names']['using'], $key);
        }
    }

    public function test_a_missing_plugin_whose_job_another_already_does_is_grey(): void
    {
        foreach (['seat-broadcast', 'warlof-discord'] as $key) {
            $status = PluginStatus::resolve([$key => true] + self::NONE);
            $this->assertSame(['Not installed/secondary'], self::labels($status['plugins']['seat-connector']['badges']), $key);
        }

        $connector = PluginStatus::resolve(['seat-connector' => true] + self::NONE);
        $this->assertSame(['Not installed/secondary'], self::labels($connector['plugins']['seat-broadcast']['badges']));
        $this->assertSame(['Installed/success'], self::labels($connector['plugins']['seat-connector']['badges']));
    }

    public function test_only_the_plugins_themselves_are_listed(): void
    {
        $this->assertSame(
            ['manager-core', 'hr-manager', 'corp-wallet-manager', 'seat-broadcast', 'seat-connector'],
            array_keys(PluginStatus::resolve(self::NONE)['plugins'])
        );
    }

    public function test_every_key_a_feature_needs_is_detected(): void
    {
        $needed = [];
        foreach (PluginStatus::FEATURES as $needs) {
            foreach ($needs as $group) {
                $needed = array_merge($needed, $group['any']);
            }
        }

        // detect() asks the database for the Discord sources, so read it
        // rather than run it.
        $method = new \ReflectionMethod(PluginStatus::class, 'detect');
        $lines = file($method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        foreach (array_unique(array_merge($needed, array_keys(PluginStatus::PLUGINS))) as $key) {
            $this->assertStringContainsString("'$key' =>", $body, $key);
            $this->assertArrayHasKey($key, self::NONE, $key);
        }
    }

    public function test_a_partner_without_manager_core_is_cut_off_and_manager_core_is_recommended(): void
    {
        $status = PluginStatus::resolve(['manager-core' => false, 'corp-wallet-manager' => true], self::LINKED, self::LINKED_FEATURES);

        $this->assertSame(['Not installed/danger/pulse', 'Recommended/info'], self::labels($status['plugins']['manager-core']['badges']));
        $this->assertSame(['Installed/success', 'Needs Manager Core/danger'], self::labels($status['plugins']['corp-wallet-manager']['badges']));
        $this->assertSame('red', $status['features']['wallet-signals']['state']);
        $this->assertSame('Manager Core', $status['features']['wallet-signals']['needs']);
        $this->assertSame(['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false, 'events' => false], $status['hub']);
    }

    public function test_manager_core_without_the_partner_only_loses_that_feature(): void
    {
        $status = PluginStatus::resolve(['manager-core' => true, 'corp-wallet-manager' => false], self::LINKED, self::LINKED_FEATURES);

        $this->assertSame('on', $status['hub']['state']);
        $this->assertSame(['Installed/success'], self::labels($status['plugins']['manager-core']['badges']));
        $this->assertSame(['Not installed/warning'], self::labels($status['plugins']['corp-wallet-manager']['badges']));
        $this->assertSame('yellow', $status['features']['wallet-signals']['state']);
        $this->assertSame('Corp Wallet Manager', $status['features']['wallet-signals']['needs']);
    }

    public function test_everything_there_turns_the_feature_on(): void
    {
        $status = PluginStatus::resolve(['manager-core' => true, 'corp-wallet-manager' => true], self::LINKED, self::LINKED_FEATURES);

        $this->assertSame('on', $status['features']['wallet-signals']['state']);
        $this->assertSame('Manager Core and Corp Wallet Manager', $status['features']['wallet-signals']['using']);
        $this->assertSame(['Installed/success'], self::labels($status['plugins']['corp-wallet-manager']['badges']));
    }
}
