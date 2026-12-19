<?php

declare(strict_types=1);

namespace Shlinkio\Shlink\Core\Action;

use Override;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface;
use Shlinkio\Shlink\Core\ShortUrl\Cache\RedirectTarget;
use Shlinkio\Shlink\Core\ShortUrl\Cache\ShortUrlRedirectLookup;
use Shlinkio\Shlink\Core\ShortUrl\Helper\ShortUrlRedirectionBuilderInterface;
use Shlinkio\Shlink\Core\Util\RedirectResponseHelperInterface;
use Shlinkio\Shlink\Core\Visit\RequestTrackerInterface;

class RedirectAction extends AbstractTrackingAction
{
    public function __construct(
        ShortUrlRedirectLookup $redirectLookup,
        RequestTrackerInterface $requestTracker,
        private readonly ShortUrlRedirectionBuilderInterface $redirectionBuilder,
        private readonly RedirectResponseHelperInterface $redirectResponseHelper,
    ) {
        parent::__construct($redirectLookup, $requestTracker);
    }

    #[Override]
    protected function createSuccessResp(RedirectTarget $target, ServerRequestInterface $request): Response
    {
        $cachedLongUrl = $target->cachedLongUrl;
        $longUrl = $cachedLongUrl !== null
            ? $this->redirectionBuilder->buildCachedShortUrlRedirect(
                $cachedLongUrl,
                $target->cachedForwardQuery ?? true,
                $request,
            )
            : $this->redirectionBuilder->buildShortUrlRedirect($target->shortUrl, $request);

        return $this->redirectResponseHelper->buildRedirectResponse($longUrl);
    }
}
