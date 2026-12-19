<?php

declare(strict_types=1);

namespace ShlinkioTest\Shlink\Core\ShortUrl\Cache;

use Cake\Chronos\Chronos;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Shlinkio\Shlink\Core\Config\Options\ShortUrlCacheOptions;
use Shlinkio\Shlink\Core\Config\Options\UrlShortenerOptions;
use Shlinkio\Shlink\Core\Exception\ShortUrlNotFoundException;
use Shlinkio\Shlink\Core\RedirectRule\Entity\ShortUrlRedirectRule;
use Shlinkio\Shlink\Core\RedirectRule\ShortUrlRedirectRuleServiceInterface;
use Shlinkio\Shlink\Core\ShortUrl\Cache\ShortUrlRedirectCache;
use Shlinkio\Shlink\Core\ShortUrl\Cache\ShortUrlRedirectLookup;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlCreation;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlIdentifier;
use Shlinkio\Shlink\Core\ShortUrl\ShortUrlResolverInterface;

#[AllowMockObjectsWithoutExpectations]
class ShortUrlRedirectLookupTest extends TestCase
{
    private MockObject&ShortUrlResolverInterface $resolver;
    private MockObject&ShortUrlRedirectRuleServiceInterface $ruleService;
    private MockObject&EntityManagerInterface $em;
    private InMemoryCache $memory;
    private ShortUrlIdentifier $identifier;

    #[Override]
    protected function setUp(): void
    {
        $this->resolver = $this->createMock(ShortUrlResolverInterface::class);
        $this->ruleService = $this->createMock(ShortUrlRedirectRuleServiceInterface::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->memory = new InMemoryCache();
        $this->identifier = ShortUrlIdentifier::fromShortCodeAndDomain('abc123', 's.test');
    }

    #[Test]
    public function disabledCacheUsesResolverAndDoesNotQueryRules(): void
    {
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('1');
        $this->resolver->expects($this->once())->method('resolveEnabledShortUrl')->willReturn($shortUrl);
        $this->ruleService->expects($this->never())->method('rulesForShortUrl');
        $this->em->expects($this->never())->method('getReference');

        $target = $this->lookup(enabled: false)->resolveRedirect($this->identifier);

        self::assertSame($shortUrl, $target->shortUrl);
        self::assertFalse($target->fromCache());
    }

    #[Test]
    public function cacheMissStoresShortUrlWithoutRules(): void
    {
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('1');
        $this->resolver->expects($this->once())->method('resolveEnabledShortUrl')->willReturn($shortUrl);
        $this->ruleService->expects($this->once())->method('rulesForShortUrl')->willReturn([]);

        $lookup = $this->lookup(enabled: true);
        $target = $lookup->resolveRedirect($this->identifier);

        self::assertSame($shortUrl, $target->shortUrl);
        self::assertFalse($target->fromCache());

        $this->resolver->expects($this->never())->method('resolveEnabledShortUrl');
        $reference = ShortUrl::withLongUrl('https://example.com');
        $reference->setId('1');
        $this->em->expects($this->once())->method('getReference')->with(ShortUrl::class, '1')->willReturn($reference);

        $cached = $lookup->resolveRedirect($this->identifier);

        self::assertTrue($cached->fromCache());
        self::assertSame('https://example.com', $cached->cachedLongUrl);
        self::assertSame($reference, $cached->shortUrl);
    }

    #[Test]
    public function shortUrlWithRulesIsNotCached(): void
    {
        $shortUrl = ShortUrl::withLongUrl('https://example.com');
        $shortUrl->setId('1');
        $this->resolver->expects($this->exactly(2))->method('resolveEnabledShortUrl')->willReturn($shortUrl);
        $this->ruleService
            ->expects($this->exactly(2))
            ->method('rulesForShortUrl')
            ->willReturn([
                $this->createStub(ShortUrlRedirectRule::class),
            ]);

        $lookup = $this->lookup(enabled: true);
        $lookup->resolveRedirect($this->identifier);
        $second = $lookup->resolveRedirect($this->identifier);

        self::assertFalse($second->fromCache());
    }

    #[Test]
    public function expiredCachedShortUrlIsTreatedAsMissing(): void
    {
        $shortUrl = ShortUrl::create(new ShortUrlCreation(
            longUrl: 'https://example.com',
            validUntil: Chronos::now()->subMinutes(1),
        ));
        $shortUrl->setId('1');
        $cache = new ShortUrlRedirectCache(
            $this->memory,
            new ShortUrlCacheOptions(enabled: true),
            new UrlShortenerOptions(),
        );
        $cache->store($this->identifier, $shortUrl);
        $this->resolver->expects($this->never())->method('resolveEnabledShortUrl');

        $this->expectException(ShortUrlNotFoundException::class);
        $this->lookup(enabled: true)->resolveRedirect($this->identifier);
    }

    private function lookup(bool $enabled): ShortUrlRedirectLookup
    {
        return new ShortUrlRedirectLookup(
            $this->resolver,
            new ShortUrlRedirectCache(
                $this->memory,
                new ShortUrlCacheOptions(enabled: $enabled),
                new UrlShortenerOptions(),
            ),
            $this->ruleService,
            $this->em,
        );
    }
}
