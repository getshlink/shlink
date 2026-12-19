<?php

declare(strict_types=1);

namespace ShlinkioTest\Shlink\Core\ShortUrl\Cache;

use DateInterval;
use Override;
use Psr\SimpleCache\CacheInterface;

use function is_string;

final class InMemoryCache implements CacheInterface
{
    /** @var array<string, mixed> */
    private array $values = [];

    #[Override]
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->values[$key] ?? $default;
    }

    #[Override]
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->values[$key] = $value;
        return true;
    }

    #[Override]
    public function delete(string $key): bool
    {
        unset($this->values[$key]);
        return true;
    }

    #[Override]
    public function clear(): bool
    {
        $this->values = [];
        return true;
    }

    #[Override]
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    #[Override]
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            if (!is_string($key)) {
                return false;
            }
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    #[Override]
    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete($key);
        }

        return true;
    }

    #[Override]
    public function has(string $key): bool
    {
        return isset($this->values[$key]);
    }
}
