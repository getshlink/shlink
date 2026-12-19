<?php

declare(strict_types=1);

namespace ShlinkioTest\Shlink\Core\ShortUrl\Cache;

use Cake\Chronos\Chronos;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Shlinkio\Shlink\Core\Config\Options\ShortUrlCacheOptions;
use Shlinkio\Shlink\Core\Config\Options\UrlShortenerOptions;
use Shlinkio\Shlink\Core\ShortUrl\Cache\ShortUrlRedirectCache;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlCreation;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlIdentifier;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlMode;

class ShortUrlRedirectCacheTest extends TestCase
{
    #[Test]
    public function disabledCacheDoesNotStoreOrReturnShortUrls(): void
    {
        $cache = $this->cache(enabled: false);
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('10');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode, 's.test');

        $cache->store($identifier, $shortUrl);

        self::assertNull($cache->get($identifier));
    }

    #[Test]
    public function storedShortUrlCanBeReadBack(): void
    {
        $cache = $this->cache(enabled: true);
        $shortUrl = ShortUrl::create(new ShortUrlCreation(
            longUrl: 'https://example.com/foo',
            validUntil: Chronos::now()->addDays(1),
            forwardQuery: false,
        ));
        $shortUrl->setId('42');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode, 's.test');

        $cache->store($identifier, $shortUrl);
        $cached = $cache->get($identifier);

        self::assertNotNull($cached);
        self::assertSame('42', $cached->id);
        self::assertSame('https://example.com/foo', $cached->longUrl);
        self::assertFalse($cached->forwardQuery);
        self::assertTrue($cached->isEnabled());
    }

    #[Test]
    public function shortUrlWithVisitLimitIsNotStored(): void
    {
        $cache = $this->cache(enabled: true);
        $shortUrl = ShortUrl::create(new ShortUrlCreation(
            longUrl: 'https://example.com',
            maxVisits: 3,
        ));
        $shortUrl->setId('7');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode);

        $cache->store($identifier, $shortUrl);

        self::assertNull($cache->get($identifier));
    }

    #[Test]
    public function looseModeTreatsShortCodesAsCaseInsensitive(): void
    {
        $cache = $this->cache(enabled: true, mode: ShortUrlMode::LOOSE);
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('3');
        $cache->store(ShortUrlIdentifier::fromShortCodeAndDomain('AbC', 's.test'), $shortUrl);

        $cached = $cache->get(ShortUrlIdentifier::fromShortCodeAndDomain('abc', 's.test'));

        self::assertNotNull($cached);
        self::assertSame('3', $cached->id);
    }

    #[Test]
    public function forgetRemovesCachedShortUrl(): void
    {
        $cache = $this->cache(enabled: true);
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('9');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode);
        $cache->store($identifier, $shortUrl);

        $cache->forget($shortUrl);

        self::assertNull($cache->get($identifier));
    }

    #[Test]
    public function forgetAllMakesPreviousEntriesUnreachable(): void
    {
        $cache = $this->cache(enabled: true);
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('9');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode, 's.test');
        $cache->store($identifier, $shortUrl);

        $cache->forgetAll();

        self::assertNull($cache->get($identifier));
    }

    #[Test]
    public function expiredCachedShortUrlIsNotEnabled(): void
    {
        $cache = $this->cache(enabled: true);
        $shortUrl = ShortUrl::create(new ShortUrlCreation(
            longUrl: 'https://example.com',
            validUntil: Chronos::now()->subMinutes(1),
        ));
        $shortUrl->setId('5');
        $identifier = ShortUrlIdentifier::fromShortCodeAndDomain($shortUrl->shortCode);
        $cache->store($identifier, $shortUrl);

        $cached = $cache->get($identifier);

        self::assertNotNull($cached);
        self::assertFalse($cached->isEnabled());
    }

    private function cache(bool $enabled, ShortUrlMode $mode = ShortUrlMode::STRICT): ShortUrlRedirectCache
    {
        return new ShortUrlRedirectCache(
            new InMemoryCache(),
            new ShortUrlCacheOptions(enabled: $enabled, ttl: 30),
            new UrlShortenerOptions(mode: $mode),
        );
    }
}
