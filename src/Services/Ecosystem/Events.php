<?php

namespace RattingManager\Services\Ecosystem;

use Carbon\Carbon;
use RattingManager\Services\Character\Players;
use RattingManager\Services\Configuration\Settings;
use RattingManager\Services\Notification\AlertState;
use RattingManager\Services\Ratting\RattingMetrics;

/**
 * Events other plugins can subscribe to through Manager Core: a player gone
 * quiet, and a ratter who left. Each is published once per change, whatever
 * the webhooks are set to, since a subscriber needs them either way.
 *
 * Only what happens after Ratting Manager could first publish is news. The
 * first run that can publish notes the players already quiet without
 * publishing them, and when it ran, so a departure from before then is not
 * published either.
 */
class Events
{
    public const GONE_QUIET = 'ratting.gone_quiet';
    public const DEPARTED = 'ratting.departed';

    /** Open state keys, one per player in a quiet spell that has been published. */
    private const QUIET_PREFIX = 'event:gone_quiet:';

    /** One per corporation: open once the players quiet at the first run are noted. */
    private const QUIET_SINCE = 'event:gone_quiet_since:';

    /** Open once a departure could first be published, with when. */
    private const DEPARTED_SINCE = 'event:departed_since';

    private Settings $settings;
    private AlertState $state;
    private RattingMetrics $metrics;
    private Players $players;

    public function __construct(Settings $settings, AlertState $state, RattingMetrics $metrics, Players $players)
    {
        $this->settings = $settings;
        $this->state = $state;
        $this->metrics = $metrics;
        $this->players = $players;
    }

    /**
     * Whether Manager Core is installed and knows the topic. One that does
     * not would log a warning for every event and drop it.
     */
    public static function knows(string $topic): bool
    {
        return class_exists(\ManagerCore\Topics::class)
            && method_exists(\ManagerCore\Topics::class, 'describe')
            && \ManagerCore\Topics::describe($topic) !== null;
    }

    /**
     * Publish the players new to each corporation's Gone quiet list. A player
     * who left is not, since ratting.departed says so. A player who rats again
     * comes off, and is published again if they go quiet another time.
     *
     * @return int events published
     */
    public function goneQuiet(): int
    {
        if (!self::knows(self::GONE_QUIET)) {
            return 0;
        }

        $published = 0;
        foreach ($this->settings->configuredCorporations() as $corporationId) {
            $prefix = self::QUIET_PREFIX . $corporationId . ':';
            $open = $this->state->open($prefix);
            $noted = $this->state->isOpen(self::QUIET_SINCE . $corporationId);

            $quiet = [];
            foreach ($this->metrics->goneQuiet([$corporationId]) as $player) {
                if (!($player['gone'] ?? false)) {
                    $quiet[$prefix . $player['main_id']] = $player;
                }
            }

            foreach (array_diff_key($open, $quiet) as $key => $unused) {
                $this->state->close($key);
            }

            foreach (array_diff_key($quiet, $open) as $key => $player) {
                if ($noted) {
                    $sent = \ManagerCore\Topics::publish(self::GONE_QUIET, [
                        'corporation_id' => (int) $corporationId,
                        'main_id' => (int) $player['main_id'],
                        'character_ids' => array_values(array_map('intval', $player['characters'])),
                        'last_tick' => $player['last_tick'],
                        'ticks' => (int) $player['ticks'],
                    ]);
                    // Not published, so tried again on the next run.
                    if ($sent === null) {
                        continue;
                    }
                    $published++;
                }
                $this->state->opened($key, ['last_tick' => $player['last_tick']]);
            }

            if (!$noted) {
                $this->state->opened(self::QUIET_SINCE . $corporationId, ['since' => Carbon::now()->toDateTimeString()]);
            }
        }

        return $published;
    }

    /**
     * Publish the moves just put on file, those from after the first run that
     * could.
     *
     * @param array<int, array{character_id: int, corporation_id: int, left_at: string, left_exact: bool, next_corporation_id: int}> $moves
     * @return int events published
     */
    public function departed(array $moves): int
    {
        if (!self::knows(self::DEPARTED)) {
            return 0;
        }

        $since = $this->state->open(self::DEPARTED_SINCE)[self::DEPARTED_SINCE]['since'] ?? null;
        if ($since === null) {
            $since = Carbon::now()->toDateTimeString();
            $this->state->opened(self::DEPARTED_SINCE, ['since' => $since]);
        }

        $published = 0;
        foreach ($moves as $move) {
            if ($move['left_at'] < $since) {
                continue;
            }

            $sent = \ManagerCore\Topics::publish(self::DEPARTED, $move + [
                'main_id' => $this->players->mainOf((int) $move['character_id']),
            ]);
            $published += $sent === null ? 0 : 1;
        }

        return $published;
    }
}
