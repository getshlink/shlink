<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\Config\Options;

use Shlinkio\Shlink\Core\Config\EnvVars;

use const Shlinkio\Shlink\DEFAULT_SHORT_URL_CACHE_TTL;

final readonly class ShortUrlCacheOptions
{
    public int $ttl;

    public function __construct(
        public bool $enabled = false,
        int $ttl = DEFAULT_SHORT_URL_CACHE_TTL,
    ) {
        $this->ttl = $ttl > 0 ? $ttl : DEFAULT_SHORT_URL_CACHE_TTL;
    }

    public static function fromEnv(): self
    {
        return new self(
            enabled: (bool) EnvVars::SHORT_URL_CACHE_ENABLED->loadFromEnv(),
            ttl: (int) EnvVars::SHORT_URL_CACHE_TTL->loadFromEnv(),
        );
    }
}
