<?php

declare(strict_types=1);

final class Recipes
{
    private const array CATALOG = [
        'http' => [1 => ['/v1/Quote'], 2 => ['/v1/Quote', '/v1/Price']],
        'console' => [1 => ['Quote'], 2 => ['Quote', 'Price']],
        'auth' => [1 => ['buyer', 'manager'], 2 => ['manager']],
    ];

    private static function content(string $name, int $version): string
    {
        $values = self::CATALOG[$name][$version] ?? throw new StarterIssue('Unknown recipe or version.');
        return json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
    }

    private static function entry(string $name, int $version): array
    {
        return ['version'=>$version, 'file'=>"recipe-$name-v$version.json",
            'sha256'=>hash('sha256', self::content($name, $version))];
    }

    public static function read(): array
    {
        $path = __DIR__ . '/recipes.lock';
        if (!is_file($path) || is_link($path)) {
            throw new StarterIssue('Restore recipes.lock from version control.');
        }
        $lock = json_decode(file_get_contents($path), false, flags: JSON_THROW_ON_ERROR);
        if (!$lock instanceof stdClass) {
            throw new StarterIssue('Invalid recipes.lock');
        }
        $active = [];
        foreach ($lock as $name => $history) {
            if (!is_array($history) || !$history || !array_is_list($history)) {
                throw new StarterIssue('Invalid recipe history.');
            }
            foreach ($history as $entry) {
                $expected = self::entry($name, $entry->version ?? 0);
                if ((array) $entry !== $expected) {
                    throw new StarterIssue('Invalid recipe hash or path.');
                }
                $active[$name][] = $expected;
            }
        }
        return $active;
    }

    public static function settings(array $lock, bool $planning = false): array
    {
        $settings = $conflicts = [];
        foreach ($lock as $name => $history) {
            $entry = end($history);
            $path = __DIR__ . '/' . $entry['file'];
            $exists = file_exists($path) || is_link($path);
            $bytes = $planning && !$exists ? self::content($name, $entry['version'])
                : (!is_link($path) && is_file($path) ? file_get_contents($path) : false);
            if ($bytes === false || hash('sha256', $bytes) !== $entry['sha256']) {
                $conflicts[] = $entry['file'];
                continue;
            }
            $settings[$name] = json_decode($bytes, true, flags: JSON_THROW_ON_ERROR);
        }
        if ($conflicts) {
            throw new StarterIssue('Conflict: ' . implode(', ', $conflicts));
        }
        return $settings;
    }

    public static function change(string $command, string $spec, bool $apply, ?Closure $beforePublish = null): array
    {
        $guard = fopen(__FILE__, 'r');
        if (!$guard || !flock($guard, LOCK_EX)) {
            throw new StarterIssue('Cannot lock installer.');
        }
        $old = self::read();
        $before = self::settings($old);
        $next = $old;
        if (!preg_match('/^(http|console|auth)(?:@([12]))?$/D', $spec, $match)) {
            throw new StarterIssue('Choose http, console or auth with optional @1 or @2.');
        }
        $name = $match[1];
        $history = $old[$name] ?? [];
        $from = end($history) ?: null;
        if ($command === 'add') {
            $target = self::entry($name, (int) ($match[2] ?? $from['version'] ?? 1));
            if ($from !== $target) {
                $next[$name][] = $target;
            }
        } elseif ($command === 'rollback' && !isset($match[2])) {
            array_pop($history);
            unset($next[$name]);
            if ($history) {
                $next[$name] = $history;
            }
        } else {
            throw new StarterIssue('Use add NAME[@VERSION] or rollback NAME.');
        }
        $settings = self::settings($next, $command === 'add');
        Starter::discover($settings);
        $entry = isset($next[$name]) ? end($next[$name]) : null;
        $deps = ['kariricode/framework', 'kariricode/dependency-injection', 'kariricode/http'];
        foreach ($deps as $package) {
            if (!Composer\InstalledVersions::isInstalled($package)) {
                throw new StarterIssue("Install $package with Composer first.");
            }
        }
        $plan = ['recipe'=>$name, 'from'=>$from, 'to'=>$entry, 'changed'=>$old !== $next,
            'diff'=>['before'=>$before[$name] ?? [], 'after'=>$settings[$name] ?? []],
            'dependencies'=>$deps, 'providers'=>[OrdersProvider::class], 'tests'=>['php app.php doctor', 'composer test'],
            'requires'=>isset($settings['auth']) ? ['ORDERS_ACCESS_DIR/identities.json'] : [],
            'lock'=>'recipes.lock', 'applied'=>false];
        if (!$plan['changed'] || !$apply) {
            return $plan;
        }
        if (isset($settings['auth'])) {
            OrderAccess::configured(new \KaririCode\Http\Core\Factory\HttpFactory(), $settings['auth']);
        }
        if ($entry !== null && !file_exists(__DIR__ . '/' . $entry['file'])) {
            self::publish($entry['file'], self::content($name, $entry['version']), false);
        }
        $beforePublish?->__invoke();
        self::settings($old);
        self::settings($next);
        if (self::read() !== $old) {
            throw new StarterIssue('Conflict: recipes.lock');
        }
        self::publish('recipes.lock', json_encode((object) $next, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n", true);
        $plan['applied'] = true;
        return $plan;
    }

    private static function publish(string $file, string $bytes, bool $replace): void
    {
        $temp = tempnam(__DIR__, '.recipe-');
        if (!$temp) {
            throw new StarterIssue('Cannot stage recipe.');
        }
        try {
            $path = __DIR__ . '/' . $file;
            if (file_put_contents($temp, $bytes) !== strlen($bytes)
                || !($replace ? rename($temp, $path) : link($temp, $path))) {
                throw new StarterIssue("Cannot publish $file");
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }
}
