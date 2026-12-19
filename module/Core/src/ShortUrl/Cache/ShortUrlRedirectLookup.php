<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\ShortUrl\Cache;

use Doctrine\ORM\EntityManagerInterface;
use Shlinkio\Shlink\Core\Exception\ShortUrlNotFoundException;
use Shlinkio\Shlink\Core\RedirectRule\ShortUrlRedirectRuleServiceInterface;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlIdentifier;
use Shlinkio\Shlink\Core\ShortUrl\ShortUrlResolverInterface;

readonly class ShortUrlRedirectLookup
{
    public function __construct(
        private ShortUrlResolverInterface $resolver,
        private ShortUrlRedirectCache $cache,
        private ShortUrlRedirectRuleServiceInterface $ruleService,
        private EntityManagerInterface $em,
    ) {}

    /**
     * @throws ShortUrlNotFoundException
     */
    public function resolveRedirect(ShortUrlIdentifier $identifier): RedirectTarget
    {
        if (!$this->cache->enabled()) {
            return new RedirectTarget($this->resolver->resolveEnabledShortUrl($identifier));
        }

        $cached = $this->cache->get($identifier);
        if ($cached !== null) {
            if (!$cached->isEnabled()) {
                throw ShortUrlNotFoundException::fromNotFound($identifier);
            }

            $shortUrl = $this->em->getReference(ShortUrl::class, $cached->id);
            if (!$shortUrl instanceof ShortUrl) {
                throw ShortUrlNotFoundException::fromNotFound($identifier);
            }

            return new RedirectTarget(
                shortUrl: $shortUrl,
                cachedLongUrl: $cached->longUrl,
                cachedForwardQuery: $cached->forwardQuery,
            );
        }

        $shortUrl = $this->resolver->resolveEnabledShortUrl($identifier);
        if ($this->ruleService->rulesForShortUrl($shortUrl) === []) {
            $this->cache->store($identifier, $shortUrl);
        }

        return new RedirectTarget($shortUrl);
    }
}
