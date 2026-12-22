<?php

declare(strict_types=1);

namespace NineRadius\Laravel;

use Illuminate\Contracts\Container\Container;

/**
 * Typed reader of config('nineradius').
 *
 * @internal
 */
final class Config
{
    /** @var array<array-key, mixed> */
    private array $c;

    /** @param array<array-key, mixed> $c */
    public function __construct(array $c)
    {
        $this->c = $c;
    }

    public static function of(Container $app): self
    {
        $c = $app->make('config')->get(NineRadiusServiceProvider::CONFIG);

        return new self(is_array($c) ? $c : []);
    }

    /** The PDO of a connection (null = default). */
    public static function pdo(Container $app, ?string $connection): \PDO
    {
        $pdo = $app->make('db')->connection($connection)->getPdo();
        if (!$pdo instanceof \PDO) {
            throw new \RuntimeException('9radius: the database connection has no PDO');
        }

        return $pdo;
    }

    /** @return mixed */
    public function get(string $path)
    {
        $v = $this->c;
        foreach (explode('.', $path) as $k) {
            if (!is_array($v) || !array_key_exists($k, $v)) {
                return null;
            }
            $v = $v[$k];
        }

        return $v;
    }

    public function string(string $path, string $default = ''): string
    {
        $v = $this->get($path);

        return is_scalar($v) && (string) $v !== '' ? (string) $v : $default;
    }

    public function nullableString(string $path): ?string
    {
        $v = $this->string($path);

        return $v !== '' ? $v : null;
    }

    public function int(string $path, int $default): int
    {
        $v = $this->get($path);

        return is_numeric($v) ? (int) $v : $default;
    }

    public function float(string $path, float $default): float
    {
        $v = $this->get($path);

        return is_numeric($v) ? (float) $v : $default;
    }

    public function bool(string $path, bool $default): bool
    {
        $v = $this->get($path);
        if ($v === null) {
            return $default;
        }

        return filter_var($v, FILTER_VALIDATE_BOOLEAN);
    }

    /** @return list<string> a list, or a comma-separated string */
    public function stringList(string $path): array
    {
        $v = $this->get($path);
        if (is_string($v)) {
            $v = explode(',', $v);
        }
        if (!is_array($v)) {
            return [];
        }
        $out = [];
        foreach ($v as $s) {
            if (is_string($s) && trim($s) !== '') {
                $out[] = trim($s);
            }
        }

        return $out;
    }

    /** @return array<array-key, mixed> */
    public function array(string $path): array
    {
        $v = $this->get($path);

        return is_array($v) ? $v : [];
    }
}
