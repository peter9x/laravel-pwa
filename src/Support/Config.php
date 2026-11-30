<?php

namespace Peter9x\LaravelPwa\Support;

/**
 * Helpers around config/pwa.php: deep merging with the package defaults and
 * comparing a published file against them.
 */
class Config
{
    /**
     * Keys that are not part of an app (everything else can be set per app).
     */
    public const GLOBAL_KEYS = ['enabled', 'debug', 'default', 'apps'];

    /**
     * Sections whose keys are free-form (any web app manifest member is valid).
     */
    public const FREE_FORM = ['manifest'];

    /**
     * Options that were replaced: [dotted key => what to use instead].
     */
    public const DEPRECATED = [
        'service_worker.runtime_max_entries' => 'set "max_entries" on the rules of service_worker.runtime',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return require __DIR__.'/../../config/pwa.php';
    }

    /**
     * Recursively merge $override into $base. Maps are merged key by key;
     * lists (and scalars) are replaced as a whole.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    public static function merge(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            $base[$key] = is_array($value) && is_array($base[$key] ?? null) && self::isMap($value) && self::isMap($base[$key])
                ? self::merge($base[$key], $value)
                : $value;
        }

        return $base;
    }

    /**
     * Dotted keys of the defaults that a published config does not have.
     *
     * @param  array<array-key, mixed>  $published
     * @param  array<array-key, mixed>|null  $defaults
     * @return list<string>
     */
    public static function missingKeys(array $published, ?array $defaults = null, string $prefix = ''): array
    {
        $missing = [];

        foreach ($defaults ?? self::defaults() as $key => $default) {
            $path = $prefix.$key;

            if (! array_key_exists($key, $published)) {
                $missing[] = $path;
            } elseif (is_array($default) && self::isMap($default) && is_array($published[$key]) && ! in_array($path, self::FREE_FORM, true)) {
                $missing = [...$missing, ...self::missingKeys($published[$key], $default, $path.'.')];
            }
        }

        return $missing;
    }

    /**
     * Dotted keys of a published config that the package does not know
     * (usually typos), including the ones inside "apps".
     *
     * @param  array<array-key, mixed>  $published
     * @return list<string>
     */
    public static function unknownKeys(array $published): array
    {
        $defaults = self::defaults();
        $appDefaults = array_diff_key($defaults, array_flip(self::GLOBAL_KEYS));

        $unknown = self::unknownIn(array_diff_key($published, ['apps' => true]), $defaults, '');

        foreach ((array) ($published['apps'] ?? []) as $name => $app) {
            if (is_array($app)) {
                $unknown = [...$unknown, ...self::unknownIn($app, $appDefaults, "apps.{$name}.", '')];
            }
        }

        return $unknown;
    }

    /**
     * @param  array<array-key, mixed>  $published
     * @param  array<array-key, mixed>  $defaults
     * @return list<string>
     */
    protected static function unknownIn(array $published, array $defaults, string $prefix, ?string $schemaPrefix = null): array
    {
        $schemaPrefix ??= $prefix;
        $unknown = [];

        foreach ($published as $key => $value) {
            $schemaPath = $schemaPrefix.$key;

            if (isset(self::DEPRECATED[$schemaPath])) {
                continue;
            }

            if (! array_key_exists($key, $defaults)) {
                $unknown[] = $prefix.$key;
            } elseif (is_array($value) && self::isMap($value) && is_array($defaults[$key]) && self::isMap($defaults[$key]) && ! in_array($schemaPath, self::FREE_FORM, true)) {
                $unknown = [...$unknown, ...self::unknownIn($value, $defaults[$key], $prefix.$key.'.', $schemaPath.'.')];
            }
        }

        return $unknown;
    }

    /**
     * Deprecated options found in a published config: [dotted key => hint].
     *
     * @param  array<array-key, mixed>  $published
     * @return array<string, string>
     */
    public static function deprecatedKeys(array $published): array
    {
        $found = [];
        $scopes = ['' => $published];

        foreach ((array) ($published['apps'] ?? []) as $name => $app) {
            if (is_array($app)) {
                $scopes["apps.{$name}."] = $app;
            }
        }

        foreach ($scopes as $prefix => $config) {
            foreach (self::DEPRECATED as $key => $hint) {
                if (data_get($config, $key) !== null) {
                    $found[$prefix.$key] = $hint;
                }
            }
        }

        return $found;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    protected static function isMap(array $value): bool
    {
        return $value !== [] && ! array_is_list($value);
    }
}
