<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\ShortUrl\Cache;

use Doctrine\ORM\Event\PostRemoveEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;

readonly class ShortUrlCacheInvalidationListener
{
    public function __construct(private ShortUrlRedirectCache $cache) {}

    public function postUpdate(PostUpdateEventArgs $args): void
    {
        $this->forgetIfShortUrl($args->getObject());
    }

    public function postRemove(PostRemoveEventArgs $args): void
    {
        $this->forgetIfShortUrl($args->getObject());
    }

    private function forgetIfShortUrl(object $entity): void
    {
        if ($entity instanceof ShortUrl) {
            $this->cache->forget($entity);
        }
    }
}
