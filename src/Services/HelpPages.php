<?php

namespace RattingManager\Services;

use RattingManager\Support\Access;

/**
 * Who each card in Help is for.
 *
 * What doesn't concern the reader is left out of the page, not hidden in it, so
 * the search can't find it and the source doesn't show it. A page leaves the
 * menu once none of its cards are left. This is for readability, not security:
 * the pages Help writes about check their own permissions.
 */
class HelpPages
{
    /**
     * The plugin's tiers, where each reads what the ones below it do, so an
     * admin can answer a member's question. Everyone is anyone who can open
     * Help, and a seat-admin is SeAT's own administrator.
     */
    public const AUDIENCES = ['everyone', 'member', 'director', 'admin', 'seat-admin'];

    /** Page => its cards and who each is for, in the order of the menu. */
    public const PAGES = [
        'overview' => [
            'about' => 'everyone',
            'partner' => 'everyone',
            'version' => 'admin',
            'welcome' => 'everyone',
            'whats-new' => 'everyone',
            'recent' => 'everyone',
            'what' => 'everyone',
            'features' => 'everyone',
            'links' => 'member',
        ],
        'getting-started' => [
            'setup' => 'admin',
            'ratting' => 'member',
        ],
        'plugins' => ['list' => 'admin'],
        'my-ratting' => ['guide' => 'member'],
        'corporation' => ['guide' => 'director'],
        'monthly-report' => ['guide' => 'director'],
        'leaderboard' => [
            'board' => 'member',
            'tags' => 'member',
            'leaving' => 'director',
            'csv' => 'director',
        ],
        'ratter-lookup' => ['guide' => 'director'],
        'figures' => ['guide' => 'member'],
        'wallet-tokens' => [
            'member' => 'member',
            'watching' => 'director',
        ],
        'notifications' => ['guide' => 'admin'],
        'settings' => ['guide' => 'admin'],
        'commands' => ['guide' => 'seat-admin'],
        'data-esi' => ['guide' => 'admin'],
        'permissions' => ['guide' => 'admin'],
        'custom-styling' => ['guide' => 'seat-admin'],
        'faq' => ['list' => 'everyone'],
        'troubleshooting' => ['guide' => 'admin'],
        'admin-diagnostics' => ['guide' => 'seat-admin'],
    ];

    /** Question => who asks it, in the order they are listed. */
    public const FAQ = [
        'worked-out' => 'member',
        'fleet' => 'member',
        'members-isk' => 'everyone',
        'ex-member' => 'member',
        'character-left' => 'member',
        'not-authed' => 'member',
        'left-after-tick' => 'director',
        'kept' => 'everyone',
        'isk-ratted' => 'director',
        'lost-token' => 'director',
        'other-corporation' => 'director',
        'outsiders-late' => 'admin',
        'first-import' => 'admin',
        'change-dash' => 'director',
        'other-npc' => 'member',
        'csv-excel' => 'director',
    ];

    /** @var array<string, bool> */
    private array $in = [];

    public function __construct(private $user)
    {
    }

    /** Whether the reader belongs to an audience. */
    public function isFor(string $audience): bool
    {
        return $this->in[$audience] ??= $this->belongs($audience);
    }

    /** Whether the reader gets a card, named "page.card". */
    public function shows(string $card): bool
    {
        [$page, $name] = explode('.', $card, 2);
        $audience = self::PAGES[$page][$name] ?? null;

        return $audience !== null && $this->isFor($audience);
    }

    /** Whether any card of a page is left for the reader. */
    public function hasPage(string $page): bool
    {
        foreach (self::PAGES[$page] ?? [] as $audience) {
            if ($this->isFor($audience)) {
                return true;
            }
        }

        return false;
    }

    /** @return string[] the questions the reader gets */
    public function questions(): array
    {
        return array_keys(array_filter(self::FAQ, fn (string $audience) => $this->isFor($audience)));
    }

    private function belongs(string $audience): bool
    {
        if ($audience === 'everyone') {
            return true;
        }

        // Access takes no user to mean the one signed in. Here it means nobody.
        if (!$this->user) {
            return false;
        }

        // A name that isn't a tier belongs to nobody, so a slip hides a card
        // instead of showing it to everyone.
        return $audience === 'seat-admin' ? Access::isServerAdmin($this->user) : Access::atLeast($audience, $this->user);
    }
}
