<?php

namespace RattingManager\Services\Notification\Reports;

use RattingManager\Services\Configuration\Settings;

/**
 * What a Rankings post ranks players by: one or more of hours ratted, ISK
 * and ISK per hour, each with its figures beside the names or the names
 * alone. The weekly and the monthly post have their own choices.
 *
 * It starts on hours alone, and the two in ISK start with their figures
 * hidden, since the post is made for a members' channel.
 */
final class RankingChoices
{
    /** The order they are posted in. */
    public const BY = ['hours', 'isk', 'rate'];

    public const TYPES = ['rankings_weekly', 'rankings_monthly'];

    public const DEFAULT = [
        'hours' => ['on' => true, 'figures' => true],
        'isk' => ['on' => false, 'figures' => false],
        'rate' => ['on' => false, 'figures' => false],
    ];

    /** @return array<string, array{on: bool, figures: bool}> every ranking, ticked or not */
    public static function all(Settings $settings, string $type): array
    {
        return self::clean($settings->get(self::key($type)));
    }

    /** @return array<string, bool> the ticked ones => whether their figures show */
    public static function chosen(Settings $settings, string $type): array
    {
        return array_map(
            fn ($c) => $c['figures'],
            array_filter(self::all($settings, $type), fn ($c) => $c['on'])
        );
    }

    /** Saves the choices, unless none is ticked: then the last ones stay and it returns false. */
    public static function save(Settings $settings, string $type, array $choices): bool
    {
        $choices = array_replace(self::DEFAULT, array_intersect_key($choices, self::DEFAULT));
        if (!array_filter(array_column($choices, 'on'))) {
            return false;
        }

        $settings->set(self::key($type), $choices);

        return true;
    }

    /** A post with nothing to rank by would be empty, so nothing ticked counts as the default. */
    private static function clean($stored): array
    {
        $choices = [];
        foreach (self::DEFAULT as $by => $default) {
            $choices[$by] = [
                'on' => (bool) ($stored[$by]['on'] ?? $default['on']),
                'figures' => (bool) ($stored[$by]['figures'] ?? $default['figures']),
            ];
        }

        return array_filter(array_column($choices, 'on')) ? $choices : self::DEFAULT;
    }

    private static function key(string $type): string
    {
        return 'notifications.' . $type;
    }
}
