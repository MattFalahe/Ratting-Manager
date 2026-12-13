<?php

namespace RattingManager\Services\Notification;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RattingManager\Models\Webhook;
use RattingManager\Services\Configuration\Settings;
use RattingManager\Services\Universe\HomeSpace;

/**
 * What an admin still has to set up, and what looks set up but sends nothing,
 * in one short list: the Plugin Health post.
 *
 * Not the Diagnostics page over again. That is a full report somebody opens
 * on purpose; a finding belongs here only if an admin would want to be told
 * without asking.
 *
 * The list goes out when it changes, weekly while anything is left on it, and
 * once more when it empties. Nothing can be muted or waved away.
 */
class PluginHealth
{
    public const TYPE = 'plugin_health';

    /** Open while anything sent is still outstanding. */
    private const STATE_KEY = 'plugin_health';

    private const NUDGE_DAYS = 7;

    /** Waiting on a decision, rather than not working. */
    public const CONFIG = 'config';
    public const WARN = 'warn';

    /** Names in one finding before the rest are counted instead. */
    private const NAMED = 8;

    /** Findings in one post, so each fits whole inside Discord's limits. */
    private const SHOWN = 10;

    private const ERROR_LENGTH = 200;

    private Notifier $notifier;
    private AlertState $state;
    private Settings $settings;
    private WebhookDeliveryService $delivery;
    private HomeSpace $homeSpace;

    public function __construct(Notifier $notifier, AlertState $state, Settings $settings, WebhookDeliveryService $delivery, HomeSpace $homeSpace)
    {
        $this->notifier = $notifier;
        $this->state = $state;
        $this->settings = $settings;
        $this->delivery = $delivery;
        $this->homeSpace = $homeSpace;
    }

    /**
     * Sends the list when it is due.
     *
     * @return bool|null whether a webhook took it, or null when nothing was due or nothing is bound to hear it
     */
    public function run(bool $force = false): ?bool
    {
        // Asked first, so a server that never bound this pays two queries a day
        // for it, and the first webhook bound to it still gets the whole list.
        if (!$this->hasRecipients()) {
            return null;
        }

        $findings = $this->findings();
        $now = Carbon::now();
        $last = $this->state->open(self::STATE_KEY)[self::STATE_KEY] ?? null;

        if (!$force && !self::due($findings, $last, $now)) {
            return null;
        }

        if ($this->notifier->send(self::TYPE, null, self::message($findings))['delivered'] === 0) {
            return false;
        }

        $findings === []
            ? $this->state->close(self::STATE_KEY)
            : $this->state->opened(self::STATE_KEY, ['fingerprint' => self::fingerprint($findings), 'sent_at' => $now->toDateTimeString()]);

        return true;
    }

    public function hasRecipients(): bool
    {
        return $this->notifier->hasRecipients(self::TYPE, null);
    }

    /** @return array<int, array{key: string, severity: string, title: string, detail: string, action: string}> */
    public function findings(): array
    {
        $tracked = $this->settings->configuredCorporations();
        $names = DB::table('corporation_infos')->pluck('name', 'corporation_id');
        $health = $this->delivery->health(30);

        $webhooks = Webhook::orderBy('id')->get()->map(fn (Webhook $w) => [
            'id' => (int) $w->id,
            'name' => $w->description ?: '#' . $w->id,
            'enabled' => (bool) $w->enabled,
            'url_lost' => $w->urlLost(),
            'untracked' => $w->corporation_id && !in_array((int) $w->corporation_id, $tracked, true)
                ? ($names[$w->corporation_id] ?? 'Corporation #' . $w->corporation_id)
                : null,
            'last_success' => $health[$w->id]['last_success'] ?? null,
            'last_failure' => $health[$w->id]['last_failure'] ?? null,
            'last_error' => $health[$w->id]['last_error']['message'] ?? null,
        ])->all();

        $unreached = self::unreached();

        return self::describe(
            $tracked !== [],
            $webhooks,
            $unreached,
            $this->notifier->isEnabled('outsiders') && !isset($unreached['outsiders']) && !$this->homeSpace->isSet()
        );
    }

    /**
     * Types switched on with no switched-on webhook ticked for them.
     *
     * @return array<string, string> type key => name
     */
    public static function unreached(): array
    {
        return DB::table('ratting_manager_notification_types as t')
            ->where('t.enabled', true)
            ->whereNotExists(function ($q) {
                $q->from('ratting_manager_type_webhook as b')
                    ->join('ratting_manager_webhooks as w', 'w.id', '=', 'b.webhook_id')
                    ->whereColumn('b.type_id', 't.id')
                    ->where('b.enabled', true)
                    ->where('w.enabled', true);
            })
            ->pluck('t.type_key')
            ->mapWithKeys(fn ($key) => [$key => NotificationTypes::has($key) ? NotificationTypes::name($key) : $key])
            ->all();
    }

    /**
     * The findings for what is set up, decisions first.
     *
     * @param array<int, array> $webhooks every webhook, as findings() reads them
     * @param array<string, string> $unreached type key => name
     * @param bool $outsidersBlind the Outsiders alert has a webhook and no home space
     */
    public static function describe(bool $tracking, array $webhooks, array $unreached, bool $outsidersBlind): array
    {
        $findings = [];

        // With nothing tracked no alert has anything to say, so what each one
        // is bound to does not matter yet.
        if (!$tracking) {
            $findings[] = self::finding('no_corporations', self::CONFIG);
        }

        $live = array_filter($webhooks, fn (array $w) => $w['enabled']);
        if ($live === []) {
            $findings[] = self::finding($webhooks === [] ? 'no_webhooks' : 'webhooks_off', self::WARN);

            // Every type goes nowhere then, and saying it once is enough.
            return $findings;
        }

        // This post going nowhere is not news it can carry.
        unset($unreached[self::TYPE]);

        if ($tracking && $unreached !== []) {
            ksort($unreached);
            $findings[] = self::finding('types_unreached', self::WARN, implode(',', array_keys($unreached)), [
                'count' => count($unreached),
                'names' => self::names(array_values($unreached)),
            ]);
        }
        if ($tracking && $outsidersBlind) {
            $findings[] = self::finding('outsiders_no_home', self::WARN);
        }

        foreach ($live as $w) {
            if ($w['url_lost']) {
                $findings[] = self::finding('webhook_url_lost', self::WARN, (string) $w['id'], ['webhook' => $w['name']]);
            } elseif ($w['last_failure'] !== null && ($w['last_success'] === null || $w['last_failure'] > $w['last_success'])) {
                $findings[] = self::finding('webhook_failing', self::WARN, (string) $w['id'], [
                    'webhook' => $w['name'],
                    'time' => Carbon::parse($w['last_failure'])->format('Y-m-d H:i'),
                    'error' => self::error($w['last_error']),
                ]);
            }
            if ($tracking && $w['untracked'] !== null) {
                $findings[] = self::finding('webhook_untracked', self::WARN, (string) $w['id'], ['webhook' => $w['name'], 'corporation' => $w['untracked']]);
            }
        }

        return $findings;
    }

    /** Made from the keys alone, so better wording never reads as a new problem. */
    public static function fingerprint(array $findings): string
    {
        $keys = array_column($findings, 'key');
        sort($keys);

        return md5(implode('|', $keys));
    }

    /**
     * Whether the list is worth sending now.
     *
     * @param array|null $last what was stored with the last one sent, or null when nothing sent is outstanding
     */
    public static function due(array $findings, ?array $last, Carbon $now): bool
    {
        // A server with nothing wrong is not sent an all-clear it never asked for.
        if ($last === null) {
            return $findings !== [];
        }
        if ($findings === [] || ($last['fingerprint'] ?? null) !== self::fingerprint($findings)) {
            return true;
        }

        // An hour short of the week: a run seconds earlier in the day than the
        // last would otherwise wait a day more each time.
        return empty($last['sent_at']) || Carbon::parse($last['sent_at'])->addDays(self::NUDGE_DAYS)->subHour()->lte($now);
    }

    public static function message(array $findings): Message
    {
        if ($findings === []) {
            return Message::make(trans('ratting-manager::notifications.health_clear_title'), 0x199E70)
                ->description(trans('ratting-manager::notifications.health_clear_body'));
        }

        $waiting = in_array(self::CONFIG, array_column($findings, 'severity'), true);
        $body = trans('ratting-manager::notifications.' . ($waiting ? 'health_body_config' : 'health_body_warn'));
        if (count($findings) > self::SHOWN) {
            $body .= ' ' . trans('ratting-manager::notifications.more_lines', ['count' => count($findings) - self::SHOWN]);
        }

        $title = trans('ratting-manager::notifications.health_title', ['count' => count($findings)]);
        $message = ($waiting ? Message::make($title, 0xC98500) : Message::forType(self::TYPE, $title))->description($body);

        foreach (array_slice($findings, 0, self::SHOWN) as $finding) {
            $message->field($finding['title'], $finding['detail'] . "\n" . trans('ratting-manager::notifications.health_where', ['action' => $finding['action']]), false);
        }

        return $message;
    }

    public static function sample(): Message
    {
        return self::message(self::describe(true, [
            ['id' => 1, 'name' => 'Directors channel', 'enabled' => true, 'url_lost' => false, 'untracked' => null, 'last_success' => null,
                'last_failure' => Carbon::now()->subHours(5)->toDateTimeString(), 'last_error' => 'HTTP 404: {"message": "Unknown Webhook", "code": 10015}'],
        ], ['wallet_lost' => NotificationTypes::name('wallet_lost'), 'gone_quiet' => NotificationTypes::name('gone_quiet')], false));
    }

    /** @param string $about what it is about, so the same trouble with something else is news */
    private static function finding(string $name, string $severity, string $about = '', array $values = []): array
    {
        $text = fn (string $part) => trans('ratting-manager::notifications.health_' . $name . '_' . $part, $values);

        return [
            'key' => $about === '' ? $name : $name . ':' . $about,
            'severity' => $severity,
            'title' => $text('title'),
            'detail' => $text('detail'),
            'action' => $text('action'),
        ];
    }

    private static function names(array $names): string
    {
        $shown = implode(', ', array_slice($names, 0, self::NAMED));

        return count($names) > self::NAMED
            ? trans('ratting-manager::notifications.and_more', ['list' => $shown, 'count' => count($names) - self::NAMED])
            : $shown;
    }

    /** On one line, and without the webhook's URL: anyone holding that can post to the channel. */
    private static function error(?string $error): string
    {
        $error = preg_replace('~https?://\S+~i', '[URL]', (string) $error) ?? '';
        $error = trim(preg_replace('/\s+/', ' ', $error) ?? '');

        return $error === '' ? '-' : mb_substr($error, 0, self::ERROR_LENGTH);
    }
}
