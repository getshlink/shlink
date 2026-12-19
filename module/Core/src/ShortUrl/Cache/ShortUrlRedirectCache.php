<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\ShortUrl\Cache;

use Psr\SimpleCache\CacheInterface;
use Shlinkio\Shlink\Core\Config\Options\ShortUrlCacheOptions;
use Shlinkio\Shlink\Core\Config\Options\UrlShortenerOptions;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlIdentifier;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlMode;

use function hash;
use function is_int;
use function sprintf;
use function strtolower;

readonly class ShortUrlRedirectCache
{
    private const string GENERATION_KEY = 'shorturl.cache.generation';

    public function __construct(
        private CacheInterface $cache,
        private ShortUrlCacheOptions $options,
        private UrlShortenerOptions $urlShortenerOptions,
    ) {}

    public function enabled(): bool
    {
        return $this->options->enabled;
    }

    public function get(ShortUrlIdentifier $identifier): CachedShortUrl|null
    {
        if (!$this->options->enabled) {
            return null;
        }

        return CachedShortUrl::tryFromArray($this->cache->get($this->key($identifier)));
    }

    public function store(ShortUrlIdentifier $identifier, ShortUrl $shortUrl): void
    {
        if (!$this->options->enabled || $shortUrl->maxVisits !== null) {
            return;
        }

        $id = $shortUrl->getId();
        if ($id === '') {
            return;
        }

        $this->cache->set(
            $this->key($identifier),
            new CachedShortUrl(
                id: $id,
                longUrl: $shortUrl->longUrl,
                forwardQuery: $shortUrl->forwardQuery,
                validSince: $shortUrl->validSince?->toAtomString(),
                validUntil: $shortUrl->validUntil?->toAtomString(),
            )->toArray(),
            $this->options->ttl,
        );
    }

    public function forget(ShortUrl $shortUrl): void
    {
        if (!$this->options->enabled) {
            return;
        }

        $domain = $shortUrl->domain?->authority;
        $this->cache->delete($this->key(ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode, $domain)));
        if ($domain !== null) {
            $this->cache->delete($this->key(ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode, null)));
        }
        if ($this->urlShortenerOptions->defaultDomain !== '' && $domain !== $this->urlShortenerOptions->defaultDomain) {
            $this->cache->delete($this->key(ShortUrlIdentifier::fromShortCodeAndDomain(
                $shortUrl->shortCode,
                $this->urlShortenerOptions->defaultDomain,
            )));
        }
    }

    public function forgetAll(): void
    {
        if (!$this->options->enabled) {
            return;
        }

        $this->cache->set(self::GENERATION_KEY, $this->generation() + 1);
    }

    private function key(ShortUrlIdentifier $identifier): string
    {
        $shortCode = $this->urlShortenerOptions->mode === ShortUrlMode::LOOSE
            ? strtolower($identifier->shortCode)
            : $identifier->shortCode;

        return sprintf(
            'shorturl.cache.%s',
            hash('sha256', sprintf('%d|%s|%s', $this->generation(), $identifier->domain ?? '', $shortCode)),
        );
    }

    private function generation(): int
    {
        $generation = $this->cache->get(self::GENERATION_KEY, 1);
        if (!is_int($generation) || $generation < 1) {
            return 1;
        }

        return $generation;
    }
}
