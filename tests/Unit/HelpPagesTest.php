<?php

namespace RattingManager\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RattingManager\Services\HelpPages;

class HelpPagesTest extends TestCase
{
    private const MEMBER = ['overview', 'getting-started', 'my-ratting', 'leaderboard', 'figures', 'wallet-tokens', 'faq'];
    private const DIRECTOR = ['overview', 'getting-started', 'my-ratting', 'corporation', 'monthly-report', 'leaderboard', 'ratter-lookup', 'figures', 'wallet-tokens', 'faq'];

    /** A signed-in user holding these permissions. */
    private static function reader(string ...$permissions): HelpPages
    {
        return new HelpPages(new class($permissions) {
            public function __construct(private array $permissions)
            {
            }

            public function can(string $permission): bool
            {
                return in_array($permission, $this->permissions, true);
            }
        });
    }

    private static function menu(HelpPages $help): array
    {
        return array_values(array_filter(array_keys(HelpPages::PAGES), fn (string $page) => $help->hasPage($page)));
    }

    public function test_each_tier_gets_the_pages_for_what_it_can_open(): void
    {
        $admin = array_values(array_diff(array_keys(HelpPages::PAGES), ['commands', 'custom-styling', 'admin-diagnostics']));

        $this->assertSame(['overview', 'faq'], self::menu(self::reader('ratting-manager.view')));
        $this->assertSame(self::MEMBER, self::menu(self::reader('ratting-manager.member')));
        $this->assertSame(self::DIRECTOR, self::menu(self::reader('ratting-manager.director')));
        $this->assertSame($admin, self::menu(self::reader('ratting-manager.admin')));
    }

    public function test_only_seats_own_administrator_gets_what_needs_the_server(): void
    {
        // SeAT says yes to every permission for one.
        $all = ['ratting-manager.view', 'ratting-manager.member', 'ratting-manager.director', 'ratting-manager.admin'];

        $this->assertSame(array_keys(HelpPages::PAGES), self::menu(self::reader('global.superuser', ...$all)));
        foreach (['commands.guide', 'custom-styling.guide', 'admin-diagnostics.guide'] as $card) {
            $this->assertFalse(self::reader(...$all)->shows($card), $card);
        }
    }

    public function test_a_page_shows_only_the_cards_that_are_for_the_reader(): void
    {
        $member = self::reader('ratting-manager.member');
        $director = self::reader('ratting-manager.director');

        $this->assertTrue($member->shows('leaderboard.tags'));
        $this->assertFalse($member->shows('leaderboard.csv'));
        $this->assertTrue($director->shows('leaderboard.tags'));
        $this->assertTrue($director->shows('leaderboard.csv'));
        $this->assertFalse($member->shows('getting-started.setup'));
        $this->assertTrue($member->shows('getting-started.ratting'));
    }

    public function test_questions_go_to_whoever_asks_them(): void
    {
        $this->assertSame(['members-isk', 'kept'], self::reader('ratting-manager.view')->questions());
        $this->assertNotContains('outsiders-late', self::reader('ratting-manager.director')->questions());
        $this->assertSame(array_keys(HelpPages::FAQ), self::reader('ratting-manager.admin')->questions());
    }

    public function test_a_name_that_is_not_there_shows_to_nobody(): void
    {
        $help = self::reader('global.superuser', 'ratting-manager.admin');

        $this->assertFalse($help->shows('settings.nope'));
        $this->assertFalse($help->shows('nope.guide'));
        $this->assertFalse($help->hasPage('nope'));
        $this->assertFalse($help->isFor('nope'));
    }

    public function test_nobody_signed_in_reads_what_is_for_everyone(): void
    {
        $this->assertSame(['overview', 'faq'], self::menu(new HelpPages(null)));
    }
}
