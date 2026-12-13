<?php

namespace RattingManager\Services\Ecosystem;

use RattingManager\Services\Notification\DiscordRoleResolver;

/**
 * Which of the plugins Ratting Manager works with are on this server, and what
 * that leaves the features that need them. Help shows it, so an operator sees
 * what is missing before wondering why a feature is.
 *
 * Each plugin is found the way the feature that needs it finds it, so Help
 * never says a feature works when it does not.
 */
final class PluginStatus
{
    public const CRUCIAL = 'crucial';
    public const OPTIONAL = 'optional';

    /** The plugin that links the others. */
    public const HUB = 'manager-core';

    /**
     * Whether the hub knows Ratting Manager's events. An older Manager Core
     * still answers for the figures, but drops every event it does not know.
     */
    public const HUB_EVENTS = 'manager-core-events';

    /** The first Manager Core that knows them. */
    public const HUB_EVENTS_FROM = '1.2.1';

    /**
     * The plugins Help lists. Crucial: full functionality needs it. Optional:
     * a feature needs it. ready is false while Ratting Manager does not connect
     * to it yet. via names the plugin it is reached through, which then has to
     * be there too.
     */
    public const PLUGINS = [
        'manager-core' => ['name' => 'Manager Core', 'role' => self::CRUCIAL, 'ready' => true, 'via' => null],
        'hr-manager' => ['name' => 'HR Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
        'corp-wallet-manager' => ['name' => 'Corp Wallet Manager', 'role' => self::OPTIONAL, 'ready' => true, 'via' => 'manager-core'],
        'seat-broadcast' => ['name' => 'SeAT Broadcast', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
        'seat-connector' => ['name' => 'SeAT Connector', 'role' => self::OPTIONAL, 'ready' => true, 'via' => null],
    ];

    /**
     * Features that need another plugin. A group is met by any one plugin in
     * it. Only HR Manager and Corp Wallet Manager releases that read the
     * ratting figures count for their features, so those go by that rather
     * than by the plugin being installed. Warlof's older Discord connector also
     * feeds the role picker, so it counts without being listed.
     */
    public const FEATURES = [
        'hr-ratting' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['hr-manager-ratting']],
        ],
        'cwm-ratting' => [
            ['role' => self::CRUCIAL, 'any' => ['manager-core']],
            ['role' => self::OPTIONAL, 'any' => ['corp-wallet-manager-ratting']],
        ],
        'role-names' => [['role' => self::OPTIONAL, 'any' => ['seat-broadcast', 'seat-connector', 'warlof-discord']]],
    ];

    private const UNLISTED_NAMES = [
        'hr-manager-ratting' => 'HR Manager 1.0.2 or newer',
        'corp-wallet-manager-ratting' => 'Corp Wallet Manager 3.0.3 or newer',
        'warlof-discord' => 'Warlof Discord',
    ];

    public static function forHelp(): array
    {
        return self::resolve(self::detect());
    }

    /** @return array<string, bool> by plugin */
    public static function detect(): array
    {
        // The role picker finds its sources by their tables, so these do too.
        $providers = DiscordRoleResolver::providers();

        return [
            'manager-core' => class_exists(\ManagerCore\ManagerCore::class),
            // The same check the events make before each publish.
            'manager-core-events' => Events::knows(Events::GONE_QUIET) && Events::knows(Events::DEPARTED),
            'hr-manager' => class_exists('HrManager\HrManagerServiceProvider'),
            // HR and Corp Wallet Manager read the figures through Manager Core,
            // where Ratting Manager cannot see who asks, so these go by the
            // class that reads them.
            'hr-manager-ratting' => class_exists('HrManager\Services\RattingManagerService'),
            'corp-wallet-manager' => class_exists('CorpWalletManager\CorpWalletManagerServiceProvider'),
            'corp-wallet-manager-ratting' => class_exists('CorpWalletManager\Services\RattingManagerService'),
            'seat-broadcast' => in_array(DiscordRoleResolver::PROVIDER_DISCORD_ROLES_TABLE, $providers, true),
            'seat-connector' => in_array(DiscordRoleResolver::PROVIDER_SEAT_CONNECTOR, $providers, true),
            'warlof-discord' => in_array(DiscordRoleResolver::PROVIDER_WARLOF_DISCORD, $providers, true),
        ];
    }

    /**
     * What Help shows for what is installed.
     *
     * @param array<string, bool> $installed by plugin
     */
    public static function resolve(array $installed, array $plugins = self::PLUGINS, array $features = self::FEATURES): array
    {
        $rows = [];
        foreach ($plugins as $key => $plugin) {
            $rows[$key] = $plugin + [
                'installed' => $installed[$key] ?? false,
                'badges' => self::badges($key, $plugins, $features, $installed),
            ];
        }

        $states = [];
        foreach ($features as $key => $needs) {
            $states[$key] = self::feature($needs, $plugins, $installed);
        }

        return [
            'hub' => isset($plugins[self::HUB]) ? self::hub($plugins[self::HUB], $installed[self::HUB] ?? false, self::hubEvents($installed)) : null,
            'plugins' => $rows,
            'features' => $states,
        ];
    }

    /**
     * The Manager Core box stays red until this plugin connects and Manager
     * Core is there, and is yellow while that Manager Core drops the events.
     */
    private static function hub(array $plugin, bool $installed, bool $events): array
    {
        if (!$plugin['ready']) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'coming_soon' => true, 'installed' => $installed, 'events' => false];
        }
        if (!$installed) {
            return ['state' => 'red', 'banner' => 'Not installed', 'coming_soon' => false, 'installed' => false, 'events' => false];
        }

        return $events
            ? ['state' => 'on', 'banner' => null, 'coming_soon' => false, 'installed' => true, 'events' => true]
            : ['state' => 'yellow', 'banner' => self::updateLabel(), 'coming_soon' => false, 'installed' => true, 'events' => false];
    }

    /**
     * A plugin that publishes nothing never looks, so a missing answer means
     * the events are not what decides the box.
     */
    private static function hubEvents(array $installed): bool
    {
        return ($installed[self::HUB] ?? false) && ($installed[self::HUB_EVENTS] ?? true);
    }

    private static function updateLabel(): string
    {
        return 'Update to ' . self::HUB_EVENTS_FROM;
    }

    /**
     * Red while a crucial plugin the feature needs is missing or not connected
     * yet, yellow while only an optional one is missing.
     */
    private static function feature(array $needs, array $plugins, array $installed): array
    {
        $missing = [self::CRUCIAL => [], self::OPTIONAL => []];
        $using = [];
        $comingSoon = false;

        foreach ($needs as $group) {
            $ready = array_filter($group['any'], fn (string $key) => $plugins[$key]['ready'] ?? true);
            if ($ready === []) {
                $comingSoon = true;
                continue;
            }

            $found = array_values(array_filter($ready, fn (string $key) => $installed[$key] ?? false));
            if ($found !== []) {
                $using[] = self::name($found[0], $plugins);
                continue;
            }

            $listed = array_filter($ready, fn (string $key) => isset($plugins[$key]));
            $missing[$group['role']][] = implode(' or ', array_map(fn (string $key) => self::name($key, $plugins), $listed ?: $ready));
        }

        $needed = implode(' and ', array_merge($missing[self::CRUCIAL], $missing[self::OPTIONAL]));
        $using = implode(' and ', $using);

        if ($comingSoon) {
            return ['state' => 'red', 'banner' => 'Coming soon', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::CRUCIAL] !== []) {
            return ['state' => 'red', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }
        if ($missing[self::OPTIONAL] !== []) {
            return ['state' => 'yellow', 'banner' => 'Plugin not installed', 'needs' => $needed, 'using' => $using];
        }

        return ['state' => 'on', 'banner' => null, 'needs' => '', 'using' => $using];
    }

    /**
     * The badges on a plugin's row. A missing crucial plugin pulses and is
     * recommended. A missing optional one is yellow, or grey when another
     * plugin already does its job, since nothing is lost without it. One
     * installed but cut off from the plugin it is reached through says which,
     * and a Manager Core too old for the events says what to update to.
     */
    private static function badges(string $key, array $plugins, array $features, array $installed): array
    {
        $plugin = $plugins[$key];
        $has = $installed[$key] ?? false;

        if (!$plugin['ready']) {
            return [
                self::badge('Coming soon', 'danger', true),
                $has ? self::badge('Installed', 'success') : self::badge('Not installed', 'secondary'),
            ];
        }

        if (!$has) {
            if ($plugin['role'] === self::CRUCIAL) {
                return [self::badge('Not installed', 'danger', true), self::badge('Recommended', 'info')];
            }

            return [self::badge('Not installed', self::covered($key, $plugins, $features, $installed) ? 'secondary' : 'warning')];
        }

        $via = $plugin['via'];
        if ($via !== null && !($installed[$via] ?? false)) {
            return [self::badge('Installed', 'success'), self::badge('Needs ' . self::name($via, $plugins), 'danger')];
        }

        if ($key === self::HUB && !self::hubEvents($installed)) {
            return [self::badge('Installed', 'success'), self::badge(self::updateLabel(), 'warning')];
        }

        return [self::badge('Installed', 'success')];
    }

    /** Whether every feature this plugin could serve is already served by another one. */
    private static function covered(string $key, array $plugins, array $features, array $installed): bool
    {
        $serves = false;
        foreach ($features as $needs) {
            foreach ($needs as $group) {
                if (!in_array($key, $group['any'], true)) {
                    continue;
                }
                $serves = true;
                $others = array_filter(
                    $group['any'],
                    fn (string $other) => $other !== $key && ($plugins[$other]['ready'] ?? true) && ($installed[$other] ?? false)
                );
                if ($others === []) {
                    return false;
                }
            }
        }

        return $serves;
    }

    private static function badge(string $label, string $tone, bool $pulse = false): array
    {
        return ['label' => $label, 'tone' => $tone, 'pulse' => $pulse];
    }

    private static function name(string $key, array $plugins): string
    {
        return $plugins[$key]['name'] ?? self::UNLISTED_NAMES[$key] ?? $key;
    }
}
