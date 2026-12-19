<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\ShortUrl\Cache;

use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;

final readonly class RedirectTarget
{
    public function __construct(
        public ShortUrl $shortUrl,
        public string|null $cachedLongUrl = null,
        public bool|null $cachedForwardQuery = null,
    ) {}

    public function fromCache(): bool
    {
        return $this->cachedLongUrl !== null;
    }
}
