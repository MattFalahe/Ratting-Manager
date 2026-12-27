<?php

namespace RattingManager\Tests\Structure;

use PHPUnit\Framework\TestCase;
use RattingManager\Services\Configuration\SettingsRegistry;
use RattingManager\Services\Diagnostic\Checks;
use RattingManager\Services\Diagnostic\JobRuns;
use RattingManager\Services\HelpPages;

/**
 * Things a mistake in the source would break on a live install that nothing
 * else catches before then, read from the files themselves.
 */
class SourceTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../';
    private const SRC = self::ROOT . 'src/';

    /** @return string[] paths of the files under src/ with this ending */
    private static function files(string $ending, string $under = ''): array
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SRC . $under, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getPathname(), $ending)) {
                $found[] = $file->getPathname();
            }
        }
        sort($found);

        return $found;
    }

    /**
     * Blade reads a directive with \B@\w+, so counting @if and @endif proves
     * nothing: {{ $h }}h@endif is not a directive, and leaves its @if open.
     */
    public function test_every_blade_directive_is_closed_the_way_blade_reads_it(): void
    {
        $opens = [
            'if' => 'endif', 'unless' => 'endunless', 'isset' => 'endisset', 'foreach' => 'endforeach',
            'forelse' => 'endforelse', 'for' => 'endfor', 'while' => 'endwhile', 'push' => 'endpush',
        ];
        $closes = array_flip($opens) + ['endsection' => 'section', 'stop' => 'section', 'endphp' => 'php'];

        foreach (self::files('.blade.php') as $path) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($path));
            $source = preg_replace('/\B@php\b(?!\s*\().*?\B@endphp\b/s', '', $source);
            // A section with its content in the call has nothing to close.
            $source = preg_replace("/\B@section\(\s*'[^']*'\s*,.*\)\s*$/m", '', $source);

            preg_match_all('/\B@(\w+)/', $source, $matches);
            $stack = [];
            foreach ($matches[1] as $directive) {
                if ($directive === 'section') {
                    $stack[] = 'section';
                } elseif (isset($opens[$directive])) {
                    $stack[] = $directive;
                } elseif (isset($closes[$directive])) {
                    $this->assertSame($closes[$directive], array_pop($stack), basename($path) . ": @$directive closes the wrong block");
                }
            }

            $this->assertSame([], $stack, basename($path) . ': left open');
        }
    }

    /** A script that is not there fails without a word: the page still loads, just with a 404 and half its look gone. */
    public function test_every_asset_a_view_links_ships_with_the_plugin(): void
    {
        $linked = [];
        foreach (self::files('.blade.php') as $path) {
            preg_match_all("/Asset::url\('([^']+)'\)/", file_get_contents($path), $matches);
            foreach ($matches[1] as $asset) {
                $linked[$asset] = basename($path);
            }
        }

        $this->assertNotEmpty($linked, 'No links found, so this pattern no longer matches how views link assets');

        foreach ($linked as $asset => $view) {
            $this->assertFileExists(self::SRC . 'Resources/assets/' . $asset, "$view links it");
        }

        foreach (self::files('.blade.php') as $path) {
            $this->assertStringNotContainsString("asset('vendor/ratting-manager", file_get_contents($path), basename($path) . ' links an asset without Asset::url, so nothing checks it ships');
        }
    }

    public function test_every_language_key_a_literal_call_names_exists(): void
    {
        $lang = [];
        foreach (self::files('.php', 'Resources/lang/en') as $path) {
            $lang[basename($path, '.php')] = require $path;
        }

        foreach (array_merge(self::files('.php')) as $path) {
            preg_match_all("/\b(?:trans|__)\(\s*'ratting-manager::([a-z_]+)\.([a-zA-Z0-9_.]+)'\s*[,)]/", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $file, $key]) {
                $value = $lang[$file] ?? null;
                foreach (explode('.', $key) as $part) {
                    $value = is_array($value) ? ($value[$part] ?? null) : null;
                }
                $this->assertNotNull($value, basename($path) . " names $file.$key, which is not there");
            }
        }
    }

    public function test_migrations_are_named_classes_matching_their_file(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $source = file_get_contents($path);
            $suffix = preg_replace('/^\d{4}_\d{2}_\d{2}_\d{6}_/', '', basename($path, '.php'));
            $class = str_replace(' ', '', ucwords(str_replace('_', ' ', $suffix)));

            $this->assertStringNotContainsString('return new class', $source, basename($path));
            $this->assertMatchesRegularExpression('/\bclass ' . $class . ' extends Migration\b/', $source, basename($path));
            $this->assertStringContainsString('ratting_manager', $suffix, basename($path) . ' has to name the plugin: migrations share one namespace');
        }
    }

    public function test_migration_numbers_run_in_order_with_none_repeated(): void
    {
        $numbers = array_map(fn ($path) => (int) substr(basename($path), 11, 6), self::files('.php', 'Database/migrations'));

        $this->assertSame(range(1, count($numbers)), $numbers);
    }

    public function test_index_names_fit_in_what_mysql_allows(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            preg_match_all("/'(rm_[a-z_]+)'/", file_get_contents($path), $matches);
            foreach ($matches[1] as $name) {
                $this->assertLessThanOrEqual(64, strlen($name), $name);
            }
        }
    }

    /** SeAT's tables are read, never written. Our data lives in our own tables. */
    public function test_nothing_writes_a_table_that_is_not_the_plugins(): void
    {
        foreach (self::files('.php') as $path) {
            preg_match_all("/DB::table\('([a-zA-Z_]+)(?: as \w+)?'\)((?:(?!DB::table|;).)*?)->(insert|insertOrIgnore|insertUsing|insertGetId|update|updateOrInsert|upsert|delete|truncate|increment|decrement)\(/s", file_get_contents($path), $matches, PREG_SET_ORDER);
            foreach ($matches as [, $table]) {
                $this->assertStringStartsWith('ratting_manager_', $table, basename($path) . " writes $table");
            }
        }
    }

    /** Not a column, not an index: SeAT's schema is SeAT's. What is slow there is read differently instead. */
    public function test_nothing_changes_a_table_that_is_not_the_plugins(): void
    {
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $source = file_get_contents($path);

            preg_match_all("/Schema::(?:create|table|drop|dropIfExists|rename)\(\s*'([a-zA-Z_]+)'/", $source, $named);
            preg_match_all("/const [A-Z_]*TABLE\w* = '([a-zA-Z_]+)'/", $source, $constants);
            preg_match_all('/\b(?:ALTER TABLE|CREATE (?:UNIQUE )?INDEX \S+ ON|DROP TABLE(?: IF EXISTS)?)\s+`?([a-zA-Z_]+)/i', $source, $statements);

            foreach (array_merge($named[1], $constants[1], $statements[1]) as $table) {
                $this->assertStringStartsWith('ratting_manager_', $table, basename($path));
            }

            // Lists of tables to go through are keyed by name, so a SeAT table
            // named anywhere in a migration is one it would change.
            foreach (Checks::SEAT_TABLES as $table) {
                $this->assertStringNotContainsString("'$table'", $source, basename($path) . " names SeAT's $table");
            }
        }

        foreach (self::files('.php') as $path) {
            if (!str_contains($path, 'Database' . DIRECTORY_SEPARATOR . 'migrations') && !str_contains($path, 'Database/migrations')) {
                $this->assertDoesNotMatchRegularExpression('/Schema::(create|table|drop|dropIfExists|rename)\(/', file_get_contents($path), basename($path) . ' changes a schema outside a migration');
            }
        }
    }

    public function test_every_command_is_registered(): void
    {
        $provider = file_get_contents(self::SRC . 'RattingManagerServiceProvider.php');

        foreach (glob(self::SRC . 'Console/Commands/*Command.php') as $path) {
            $class = basename($path, '.php');
            $this->assertStringContainsString("use RattingManager\\Console\\Commands\\$class;", $provider, $class);
            $this->assertStringContainsString("$class::class", $provider, $class);
        }
    }

    public function test_the_schedule_and_the_health_check_list_the_same_commands(): void
    {
        preg_match_all("/'command' => '([^']+)'/", file_get_contents(self::SRC . 'Database/Seeders/ScheduleSeeder.php'), $matches);

        $this->assertEqualsCanonicalizing($matches[1], array_keys(JobRuns::JOBS));
    }

    public function test_every_table_the_health_check_expects_has_a_migration(): void
    {
        $migrations = '';
        foreach (self::files('.php', 'Database/migrations') as $path) {
            $migrations .= file_get_contents($path);
        }

        foreach (Checks::PLUGIN_TABLES as $table) {
            $this->assertStringContainsString("'$table'", $migrations, $table);
        }
    }

    public function test_every_setting_the_code_names_is_registered(): void
    {
        foreach (self::files('.php') as $path) {
            preg_match_all("/(?:settings|Settings::class\))->(?:get|set)\('([a-z_.]+)'/", file_get_contents($path), $matches);
            foreach ($matches[1] as $key) {
                $this->assertTrue(SettingsRegistry::has($key), basename($path) . " names the setting $key");
            }
        }
    }

    public function test_the_docs_cover_every_command_and_option_and_name_none_that_is_gone(): void
    {
        $known = [];
        foreach (glob(self::SRC . 'Console/Commands/*Command.php') as $path) {
            $source = file_get_contents($path);
            $this->assertSame(1, preg_match("/signature = 'ratting-manager:([a-z-]+)(.*?)';/s", $source, $signature), basename($path));
            preg_match_all('/\{--([a-z-]+)/', $signature[2], $options);
            $known[$signature[1]] = $options[1];
        }

        foreach (['README.md', 'src/Resources/views/help/index.blade.php'] as $file) {
            $docs = file_get_contents(self::ROOT . $file);

            foreach ($known as $command => $options) {
                $this->assertStringContainsString("ratting-manager:$command", $docs, "$file leaves out $command");
                foreach ($options as $option) {
                    $this->assertStringContainsString("--$option", $docs, "$file leaves out $command --$option");
                }
            }

            preg_match_all('/ratting-manager:([a-z-]+)/', $docs, $named);
            foreach (array_unique($named[1]) as $command) {
                $this->assertArrayHasKey($command, $known, "$file names $command, which is not a command");
            }
        }
    }

    /** A package name with a branch in it stops working the day the branch goes, and people copy what the docs say. */
    public function test_the_docs_name_the_package_and_no_branch(): void
    {
        foreach (['README.md', 'CHANGELOG.md', 'src/Resources/views/help/index.blade.php'] as $file) {
            $source = file_get_contents(self::ROOT . $file);
            $this->assertDoesNotMatchRegularExpression('/ratting-manager:dev|dev-dev-|dev-1\.0/', $source, $file);
        }
    }

    /** The plugin's admin permission must not reach Diagnostics, or be handed a link it cannot open. */
    public function test_only_server_admins_reach_diagnostics_or_a_link_to_it(): void
    {
        $routes = file_get_contents(self::SRC . 'Http/routes.php');
        $gate = strpos($routes, "'can:global.superuser'");
        $this->assertNotFalse($gate, 'routes.php has no group for server admins');

        preg_match_all("/'as' => 'ratting-manager\.diagnostic[a-z.-]*'/", $routes, $names, PREG_OFFSET_CAPTURE);
        $this->assertNotEmpty($names[0]);
        foreach ($names[0] as [$name, $at]) {
            $this->assertGreaterThan($gate, $at, "$name sits before the group for server admins");
        }

        foreach (self::files('.blade.php') as $path) {
            if (str_contains(str_replace('\\', '/', $path), '/views/diagnostic/')) {
                continue;
            }
            // The Admin Diagnostics page in Help has a list in it but no other @if, so the first @endif is its own.
            $gate = '(?:\$isServerAdmin|\$help->isFor\(\'seat-admin\'\)|\$help->shows\(\'admin-diagnostics\.guide\'\))';
            $outside = preg_replace('/\B@if\(' . $gate . '\).*?\B@endif\b/s', '', file_get_contents($path));
            $this->assertStringNotContainsString("route('ratting-manager.diagnostic", $outside, basename($path));
            $this->assertStringNotContainsString('id="admin-diagnostics"', $outside, basename($path));
        }

        // In the menu for those who can open it, right above Settings.
        $entries = (require self::SRC . 'Config/Menu/package.sidebar.php')['ratting-manager']['entries'];
        $names = array_column($entries, 'name');
        $at = array_search('Diagnostics', $names, true);
        $this->assertNotFalse($at, 'Diagnostics is not in the menu');
        $this->assertSame('global.superuser', $entries[$at]['permission']);
        $this->assertSame('Settings', $names[$at + 1] ?? null, 'Diagnostics sits right above Settings');
    }

    /** Whoever cannot open Diagnostics is not told to look there: every line in Help naming it asks first. */
    public function test_help_names_diagnostics_to_server_admins_only(): void
    {
        foreach (self::files('.blade.php', 'Resources/views/help') as $path) {
            $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($path));
            // The whole pages and blocks only they get, then what a line adds for them.
            foreach (['commands', 'custom-styling', 'admin-diagnostics'] as $page) {
                $source = preg_replace('/<div id="' . $page . '" class="help-section">.*?\n            <\/div>\n/s', '', $source);
            }
            $source = preg_replace('/\B@if\(\$help->isFor\(\'seat-admin\'\)\).*?\B@endif\b/s', '', $source);
            $source = preg_replace('/\$help->isFor\(\'seat-admin\'\) \? \'(?:[^\'\\\\]|\\\\.)*\'/', '', $source);

            $this->assertDoesNotMatchRegularExpression('/(?<!admin-)(?<!admin_)Diagnostics|Data Integrity|Master Test|Tick Trace/', $source, basename($path));
        }
    }

    /** A card the list does not have shows to nobody, and one the page does not have is a line in the list that does nothing. */
    public function test_help_and_the_list_of_who_reads_what_name_the_same_cards(): void
    {
        $view = file_get_contents(self::SRC . 'Resources/views/help/index.blade.php');

        preg_match_all("/shows\('([a-z.-]+)'\)/", $view, $asked);
        $listed = [];
        foreach (HelpPages::PAGES as $page => $cards) {
            foreach ($cards as $card => $audience) {
                $listed[] = "$page.$card";
                $this->assertContains($audience, HelpPages::AUDIENCES, "$page.$card");
            }
        }
        $this->assertEqualsCanonicalizing($listed, array_values(array_unique($asked[1])));

        preg_match_all("/isFor\('([a-z-]+)'\)/", $view, $named);
        $this->assertSame([], array_diff(array_merge($named[1], HelpPages::FAQ), HelpPages::AUDIENCES));

        preg_match_all("/^ +'([a-z-]+)' => \['fa-/m", $view, $menu);
        $this->assertSame(array_keys(HelpPages::PAGES), $menu[1]);
        preg_match_all('/<div id="([a-z-]+)" class="help-section/', $view, $pages);
        $this->assertSame(array_keys(HelpPages::PAGES), $pages[1]);

        $from = strpos($view, '$questions = [');
        preg_match_all("/^ {28}'([a-z-]+)' => \['/m", substr($view, $from, strpos($view, '@endphp', $from) - $from), $questions);
        $this->assertSame(array_keys(HelpPages::FAQ), $questions[1]);
    }

    /** Diagnostics can only notice a job that stopped if the job says each time that it finished. */
    public function test_every_scheduled_job_says_when_it_has_finished(): void
    {
        foreach (JobRuns::JOBS as $job => $key) {
            $this->assertTrue(SettingsRegistry::has($key), $key);
            $command = str_replace(' ', '', ucwords(str_replace('-', ' ', substr(explode(' ', $job)[0], strlen('ratting-manager:'))))) . 'Command.php';
            $source = file_get_contents(self::SRC . 'Console/Commands/' . $command);
            $this->assertStringContainsString("'$job'", $source, "$command does not name $job");
            $this->assertStringContainsString('app(JobRuns::class)->finished(', $source, $command);
        }
        $this->assertSame(JobRuns::JOBS, array_unique(JobRuns::JOBS), 'two jobs share a setting');
    }

    /** PHP 8.4 warns on every line written without it, and its default is going to change. */
    public function test_every_csv_line_names_its_escape_character(): void
    {
        foreach (self::files('.php') as $path) {
            preg_match_all('/\bfputcsv\(.*/', file_get_contents($path), $calls);
            foreach ($calls[0] as $call) {
                $this->assertStringContainsString('escape:', $call, basename($path));
            }
        }
    }

    /**
     * Every figure on a page is for what its picker holds. A scope built straight
     * from everything tracked or readable adds corporations together without
     * anybody having picked All.
     */
    public function test_no_controller_builds_a_scope_from_every_corporation(): void
    {
        foreach (self::files('.php', 'Http/Controllers') as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '/new Scope\(\s*(\$configured|\$readable|\$(this->)?settings->configuredCorporations)/',
                file_get_contents($path),
                basename($path)
            );
        }
    }

    /** An address made by hand can send a list, and casting one to text is a 500. */
    public function test_no_query_value_is_cast_to_text_directly(): void
    {
        foreach (self::files('.php') as $path) {
            $this->assertStringNotContainsString('(string) $request->query(', file_get_contents($path), basename($path));
        }
    }

    public function test_user_facing_text_has_no_em_dashes(): void
    {
        $paths = array_merge([self::ROOT . 'README.md', self::ROOT . 'CHANGELOG.md'], self::files('.php', 'Resources/lang/en'), self::files('.blade.php'));

        foreach ($paths as $path) {
            $this->assertStringNotContainsString('—', file_get_contents($path), basename($path));
        }
    }

    /**
     * tests/composer.json lets Carbon 2 install past four advisories: these
     * calls take quadratic time in the length of the string they are given.
     * That is only safe while Ratting Manager never makes them, since a
     * format or duration typed by a user could then stall a request.
     */
    public function test_nothing_calls_the_carbon_parsers_its_tests_install_past(): void
    {
        foreach (self::files('.php') as $path) {
            $this->assertDoesNotMatchRegularExpression(
                '/(?:isoFormat|translatedFormat|fromString|parseFromLocale|translateTimeString(?:To)?|createFromLocale\w*|createFromIsoFormat)\s*\(|CarbonInterval::(?:make|createFromFormat)\s*\(/',
                file_get_contents($path),
                substr($path, strlen(self::SRC)) . ' calls a Carbon parser that is slow on a long string'
            );
        }
    }
}
