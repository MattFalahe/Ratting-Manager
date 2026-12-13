<?php

// The tests run without SeAT or a database, so only code that needs neither is
// loaded: the sums, the rules and the source files themselves.

require __DIR__ . '/vendor/autoload.php';

spl_autoload_register(function (string $class): void {
    foreach (['RattingManager\\Tests\\' => __DIR__ . '/', 'RattingManager\\' => dirname(__DIR__) . '/src/'] as $prefix => $root) {
        if (strncmp($class, $prefix, strlen($prefix)) === 0) {
            $file = $root . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

// A mention nobody can use is logged. There is nowhere to log to here.
if (!class_exists('Illuminate\Support\Facades\Log')) {
    class_alias(RattingManager\Tests\NoLog::class, 'Illuminate\Support\Facades\Log');
}

// Texts come from the language files the plugin ships, so a key that is not
// there shows up as itself, as it would on a page.
if (!function_exists('trans')) {
    function trans(string $key, array $replace = []): string
    {
        [$file, $line] = explode('.', substr($key, strlen('ratting-manager::')), 2);
        $text = (require dirname(__DIR__) . "/src/Resources/lang/en/$file.php")[$line] ?? $key;

        return strtr($text, array_combine(array_map(fn ($k) => ':' . $k, array_keys($replace)), array_values($replace)));
    }
}
