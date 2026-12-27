<?php

namespace RattingManager\Services\Ecosystem;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RattingManager\Services\Character\CurrentCorporations;
use RattingManager\Services\Character\Players;
use RattingManager\Services\Configuration\Settings;
use RattingManager\Services\Ratting\ActiveTimeCounter;
use RattingManager\Services\Ratting\FigureCache;
use RattingManager\Services\Ratting\Period;
use RattingManager\Services\Ratting\RattingMetrics;
use RattingManager\Services\Ratting\RawTicks;
use RattingManager\Services\Ratting\Scope;
use RattingManager\Services\Ratting\Summaries;
use RattingManager\Services\Ratting\Ticks;

/**
 * What other plugins can ask Ratting Manager through Manager Core's bridge.
 *
 * Every answer is a published contract: a key may be added later, but none
 * may change meaning or go. Answers are plain arrays of ids and numbers, so a
 * caller can cache them as they are, and they carry no names, so asking never
 * queues a name lookup.
 *
 * The figures are the ones the pages show, worked out by the same code:
 *   received   what landed in the pilots' wallets from bounties and ESS, with
 *              the part worked out from the corporation's cut for a pilot
 *              SeAT holds no wallet token for
 *   estimated  that worked-out part of received
 *   corp_tax   the corporation's cut
 *   ratted     received + corp_tax, what the rats paid before tax
 *
 * Per character figures are that character's own. A player's alts ratting at
 * the same time are one stretch of time, so adding characters' minutes up
 * counts it twice: ask for the player instead.
 *
 * Only tracked corporations are answered for. A character is covered when it
 * ratted for one of them in the window or is in one now; a covered character
 * with nothing is a real zero, and one not covered is not Ratting Manager's to
 * answer for.
 */
class Capabilities
{
    /** Ratting Manager keeps a year of days, and the pages show a year at most. */
    public const MAX_MONTHS = 12;

    /** As many months as the monthly summaries are kept. */
    public const MAX_CALENDAR_MONTHS = RawTicks::KEEP_MONTHS;

    /** How many systems a calendar month names. */
    private const SYSTEMS_A_MONTH = 10;

    /** The most characters one call may ask about. */
    public const MAX_CHARACTERS = 1000;

    private Settings $settings;
    private Players $players;
    private CurrentCorporations $current;
    private RattingMetrics $metrics;

    public function __construct(Settings $settings, Players $players, CurrentCorporations $current, RattingMetrics $metrics)
    {
        $this->settings = $settings;
        $this->players = $players;
        $this->current = $current;
        $this->metrics = $metrics;
    }

    /**
     * ratting.getCharacterSummaries: each character's own figures, keyed by
     * character id, every id asked for answered.
     *
     * @param int[] $characterIds
     */
    public function characterSummaries(array $characterIds, ?int $corporationId = null, int $months = 6): array
    {
        $ids = self::characterIds($characterIds);
        [$from, $to] = self::window($months);
        $corporations = $this->corporations($corporationId);
        $answer = $this->about($corporations, $from, $to);

        $found = $ids === [] || $corporations === []
            ? []
            : FigureCache::remember(
                'ecosystem-characters:' . (new Scope($corporations, $ids))->cacheKey() . ':' . FigureCache::range($from, $to),
                fn () => $this->perCharacter(new Scope($corporations, $ids), $from, $to)
            );
        $here = $corporations === [] ? [] : $this->inCorporations($ids, $corporations);

        $answer['characters'] = [];
        foreach ($ids as $id) {
            $answer['characters'][$id] = ['covered' => isset($found[$id]) || isset($here[$id])] + ($found[$id] ?? self::nothing());
        }

        return $answer;
    }

    /**
     * ratting.getCharacterMonths: each character's own money by calendar
     * month, YYYY-MM, this month included, for a caller that keeps months of
     * its own. A month with no ratting is left out. It goes further back than
     * the other answers, which cover the last year at most. Each month has
     * the systems with the most of the money, by id.
     *
     * @param int[] $characterIds
     */
    public function characterMonths(array $characterIds, ?int $corporationId = null, int $months = 12): array
    {
        $ids = self::characterIds($characterIds);
        $from = self::firstMonth($months);
        $corporations = $this->corporations($corporationId);
        $answer = $this->about($corporations) + ['from' => $from, 'characters' => []];
        $scope = new Scope($corporations, $ids);

        $found = $ids === [] || $corporations === []
            ? []
            : FigureCache::remember(
                'ecosystem-months:' . $scope->cacheKey() . ':' . $from,
                function () use ($scope, $from) {
                    $rows = Summaries::months($scope, $from)
                        ->groupBy('character_id', 'month', 'solar_system_id')
                        ->selectRaw('character_id, month, solar_system_id, SUM(bounty_net) as bounty, SUM(ess_net) as ess, SUM(bounty_estimated + ess_estimated) as estimated, SUM(bounty_corp_tax + ess_corp_tax) as corp_tax')
                        ->orderBy('month')
                        ->get();

                    return self::byMonth($rows);
                }
            );
        $here = $corporations === [] ? [] : $this->inCorporations($ids, $corporations);

        foreach ($ids as $id) {
            $answer['characters'][$id] = ['covered' => isset($found[$id]) || isset($here[$id]), 'months' => $found[$id] ?? []];
        }

        return $answer;
    }

    /**
     * ratting.getPlayerSummary: one player's figures, as the leaderboard has
     * them. The player is every character on the same SeAT user, tokens since
     * removed included, or the character alone when SeAT has no user for it.
     */
    public function playerSummary(int $characterId, ?int $corporationId = null, int $months = 6): array
    {
        [$from, $to] = self::window($months);
        $corporations = $this->corporations($corporationId);
        $answer = $this->about($corporations, $from, $to);

        $characters = array_values(array_unique(array_map('intval', $this->players->charactersOfPlayer($characterId))));
        $main = $this->players->mainOf($characterId);

        // Every character in the scope is this player's, so there is one row
        // at most. It is taken whatever main it is under, since the cached
        // figures may predate a change of main.
        $row = null;
        if ($corporations !== [] && $characters !== []) {
            $rows = $this->metrics->figures(new Scope($corporations, $characters), $from, $to)['players'];
            $row = $rows === [] ? null : reset($rows);
        }
        $rattedBy = $row ? array_values(array_map('intval', $row['characters'])) : [];
        sort($rattedBy);

        $answer += [
            'main_id' => $main,
            'character_ids' => $characters,
            'ratted_by' => $rattedBy,
            'covered' => $rattedBy !== [] || ($corporations !== [] && $this->inCorporations($characters, $corporations) !== []),
            'wallet_token' => (bool) array_filter($characters, fn (int $id) => $this->players->hasWalletToken($id)),
        ];

        if ($row === null) {
            return $answer + self::nothing();
        }

        return $answer + [
            'received' => round((float) $row['income'], 2),
            'bounty' => round((float) $row['bounty'], 2),
            'ess' => round((float) $row['ess'], 2),
            'estimated' => round((float) $row['estimated'], 2),
            'corp_tax' => round((float) $row['corp_tax'], 2),
            'ratted' => round((float) $row['ratted'], 2),
            'ticks' => (int) $row['ticks'],
            'minutes' => (int) $row['minutes'],
            'active_days' => (int) $row['active_days'],
            'isk_per_hour' => round((float) $row['isk_per_hour'], 2),
            'last_tick' => $row['last_tick'],
        ];
    }

    /**
     * ratting.getCorpRatters: everyone who ratted for a corporation in the
     * window, most ratted first. Ratting counts for the corporation the
     * character was in at the time, so a recruit's ratting elsewhere is not
     * here, and someone who left keeps what they ratted while they were in.
     */
    public function corpRatters(int $corporationId, int $months = 6): array
    {
        [$from, $to] = self::window($months);
        $corporations = $this->corporations($corporationId);
        $answer = $this->about($corporations, $from, $to) + ['tracked' => $corporations !== [], 'characters' => []];

        if ($corporations === []) {
            return $answer;
        }

        $answer['characters'] = FigureCache::remember(
            'ecosystem-ratters:' . $corporationId . ':' . FigureCache::range($from, $to),
            function () use ($corporations, $from, $to) {
                $scope = new Scope($corporations);
                $money = Summaries::between($scope, $from, $to)
                    ->groupBy('character_id')
                    ->selectRaw('character_id, SUM(bounty_net) as bounty, SUM(ess_net) as ess, SUM(bounty_estimated + ess_estimated) as estimated, SUM(bounty_corp_tax + ess_corp_tax) as corp_tax, SUM(ticks) as ticks')
                    ->get();
                $lastDays = $scope->apply(DB::table(Summaries::DAILY))
                    ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                    ->groupBy('character_id')
                    ->selectRaw('character_id, MAX(date) as last_day')
                    ->pluck('last_day', 'character_id')
                    ->all();

                $rows = [];
                foreach ($money as $m) {
                    $id = (int) $m->character_id;
                    $received = (float) $m->bounty + (float) $m->ess;
                    $rows[$id] = [
                        'received' => round($received, 2),
                        'bounty' => round((float) $m->bounty, 2),
                        'ess' => round((float) $m->ess, 2),
                        'estimated' => round((float) $m->estimated, 2),
                        'corp_tax' => round((float) $m->corp_tax, 2),
                        'ratted' => round($received + (float) $m->corp_tax, 2),
                        'ticks' => (int) $m->ticks,
                        'last_day' => isset($lastDays[$id]) ? substr((string) $lastDays[$id], 0, 10) : null,
                    ];
                }
                uksort($rows, fn ($a, $b) => [$rows[$b]['ratted'], $a] <=> [$rows[$a]['ratted'], $b]);

                return $rows;
            }
        );

        return $answer;
    }

    /**
     * ratting.getCorpGoneQuiet: the Corporation tab's Gone quiet list, players
     * who ratted regularly and have stopped, newest stop first. gone says the
     * player left, or every character of theirs that ratted here did.
     */
    public function corpGoneQuiet(int $corporationId): array
    {
        $corporations = $this->corporations($corporationId);
        $answer = $this->about($corporations) + [
            'tracked' => $corporations !== [],
            'regular_days' => (int) $this->settings->get('data.regular_ratter_days'),
            'quiet_days' => (int) $this->settings->get('data.gone_quiet_days'),
            'players' => [],
        ];

        if ($corporations === []) {
            return $answer;
        }

        foreach ($this->metrics->goneQuiet($corporations) as $row) {
            $answer['players'][] = [
                'main_id' => (int) $row['main_id'],
                'character_ids' => array_values(array_map('intval', $row['characters'])),
                'last_tick' => $row['last_tick'],
                'ticks' => (int) $row['ticks'],
                'gone' => (bool) ($row['gone'] ?? false),
                'gone_at' => $row['gone_at'] ?? null,
                'alts_left' => array_map(fn (array $alt) => [
                    'character_id' => (int) $alt['character_id'],
                    'left_at' => $alt['left_at'],
                    'left_exact' => (bool) $alt['left_exact'],
                ], $row['alts_left'] ?? []),
            ];
        }

        return $answer;
    }

    /**
     * The stretch a call covers: from the start of the EVE day the given
     * months back, never before the first day Ratting Manager keeps, up to
     * now. It stays the same all day, so repeat calls are answered from the
     * figure cache until the next import.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function window(int $months, ?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now('UTC'))->copy();
        $months = max(1, min(self::MAX_MONTHS, $months));

        return [$now->copy()->subMonthsNoOverflow($months)->startOfDay()->max(Period::earliest($now)), $now];
    }

    /** The first of that many calendar months, this one being the last. */
    public static function firstMonth(int $months, ?Carbon $now = null): string
    {
        $months = max(1, min(self::MAX_CALENDAR_MONTHS, $months));

        return ($now ?? Carbon::now('UTC'))->copy()->startOfMonth()->subMonths($months - 1)->format('Y-m');
    }

    /**
     * @param array $characterIds
     * @return int[] the ids asked about, each once, in the order given
     */
    public static function characterIds(array $characterIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $characterIds), fn (int $id) => $id > 0)));

        if (count($ids) > self::MAX_CHARACTERS) {
            throw new InvalidArgumentException('Ratting Manager answers for at most ' . self::MAX_CHARACTERS . ' characters a call; ' . count($ids) . ' were asked for.');
        }

        return $ids;
    }

    /**
     * One row for each character, month and system, added up by month.
     *
     * @param iterable<object> $rows
     * @return array<int, array<string, array>> by character, then month
     */
    public static function byMonth(iterable $rows): array
    {
        $months = [];
        foreach ($rows as $row) {
            $month = &$months[(int) $row->character_id][(string) $row->month];
            $month ??= ['received' => 0.0, 'bounty' => 0.0, 'ess' => 0.0, 'estimated' => 0.0, 'corp_tax' => 0.0, 'ratted' => 0.0, 'systems' => []];

            $received = (float) $row->bounty + (float) $row->ess;
            $month['received'] += $received;
            $month['ratted'] += $received + (float) $row->corp_tax;
            foreach (['bounty', 'ess', 'estimated', 'corp_tax'] as $figure) {
                $month[$figure] += (float) $row->{$figure};
            }
            if ((int) $row->solar_system_id > 0 && $received > 0) {
                $month['systems'][(int) $row->solar_system_id] = round($received, 2);
            }
            unset($month);
        }

        foreach ($months as $id => $own) {
            foreach ($own as $key => $month) {
                arsort($month['systems']);
                $systems = array_slice($month['systems'], 0, self::SYSTEMS_A_MONTH, true);
                unset($month['systems']);
                $months[$id][$key] = array_map(fn (float $figure) => round($figure, 2), $month) + ['systems' => $systems];
            }
        }

        return $months;
    }

    /** Every figure at nothing, for a character or player with no ratting in the window. */
    public static function nothing(): array
    {
        return [
            'received' => 0.0, 'bounty' => 0.0, 'ess' => 0.0, 'estimated' => 0.0, 'corp_tax' => 0.0, 'ratted' => 0.0,
            'ticks' => 0, 'minutes' => 0, 'active_days' => 0, 'isk_per_hour' => 0.0, 'last_tick' => null,
        ];
    }

    /**
     * Each character's own figures, for the characters with any.
     *
     * @return array<int, array>
     */
    private function perCharacter(Scope $scope, Carbon $from, Carbon $to): array
    {
        $money = Summaries::between($scope, $from, $to)
            ->groupBy('character_id')
            ->selectRaw('character_id, SUM(bounty_net) as bounty, SUM(ess_net) as ess, SUM(bounty_estimated + ess_estimated) as estimated, SUM(bounty_corp_tax + ess_corp_tax) as corp_tax')
            ->get()
            ->keyBy('character_id');

        // Oldest first, so each character's time is counted as its ticks
        // arrive, as the pages count it.
        $times = [];
        $ticks = [];
        $days = [];
        $last = [];
        foreach (Ticks::stream($scope, $from, $to, ['character_id'], true) as $t) {
            $id = (int) $t->character_id;
            $time = (int) $t->ts;
            ($times[$id] ??= new ActiveTimeCounter())->add($time);
            $ticks[$id] = ($ticks[$id] ?? 0) + 1;
            $days[$id][intdiv($time, 86400)] = true;
            $last[$id] = max($last[$id] ?? 0, $time);
        }

        $rows = [];
        foreach (array_unique(array_merge($money->keys()->map(fn ($id) => (int) $id)->all(), array_keys($times))) as $id) {
            $m = $money->get($id);
            $received = (float) ($m->bounty ?? 0) + (float) ($m->ess ?? 0);
            $corpTax = (float) ($m->corp_tax ?? 0);
            $minutes = isset($times[$id]) ? $times[$id]->minutes() : 0;

            $rows[$id] = [
                'received' => round($received, 2),
                'bounty' => round((float) ($m->bounty ?? 0), 2),
                'ess' => round((float) ($m->ess ?? 0), 2),
                'estimated' => round((float) ($m->estimated ?? 0), 2),
                'corp_tax' => round($corpTax, 2),
                'ratted' => round($received + $corpTax, 2),
                'ticks' => $ticks[$id] ?? 0,
                'minutes' => $minutes,
                'active_days' => count($days[$id] ?? []),
                'isk_per_hour' => $minutes > 0 ? round($received / ($minutes / 60), 2) : 0.0,
                'last_tick' => isset($last[$id]) ? gmdate('Y-m-d H:i:s', $last[$id]) : null,
            ];
        }

        return $rows;
    }

    /**
     * The tracked corporations a call covers: all of them, or the one asked
     * for when it is tracked.
     *
     * @return int[]
     */
    private function corporations(?int $corporationId): array
    {
        $tracked = $this->settings->configuredCorporations();

        if ($corporationId === null) {
            return $tracked;
        }

        return in_array($corporationId, $tracked, true) ? [$corporationId] : [];
    }

    /**
     * @param int[] $characterIds
     * @param int[] $corporations
     * @return array<int, true> the characters in one of the corporations now
     */
    private function inCorporations(array $characterIds, array $corporations): array
    {
        $here = [];
        foreach ($this->current->of($characterIds) as $id => $now) {
            if (in_array((int) $now['corporation_id'], $corporations, true)) {
                $here[(int) $id] = true;
            }
        }

        return $here;
    }

    /**
     * What every answer starts with: whether the first import is done, when
     * the last import ran, the corporations covered, and the window.
     */
    private function about(array $corporations, ?Carbon $from = null, ?Carbon $to = null): array
    {
        $about = [
            'ready' => $this->settings->get('state.initialized_at') !== null,
            'as_of' => $this->settings->get('state.last_process_at'),
            'corporations' => array_values(array_map('intval', $corporations)),
        ];

        if ($from !== null && $to !== null) {
            $about['from'] = $from->toDateTimeString();
            $about['to'] = $to->toDateTimeString();
        }

        return $about;
    }
}
