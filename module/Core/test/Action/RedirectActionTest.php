<?php

declare(strict_types=1);

namespace ShlinkioTest\Shlink\Core\Action;

use Laminas\Diactoros\Response;
use Laminas\Diactoros\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Http\Server\RequestHandlerInterface;
use Shlinkio\Shlink\Core\Action\RedirectAction;
use Shlinkio\Shlink\Core\Exception\ShortUrlNotFoundException;
use Shlinkio\Shlink\Core\ShortUrl\Cache\RedirectTarget;
use Shlinkio\Shlink\Core\ShortUrl\Cache\ShortUrlRedirectLookup;
use Shlinkio\Shlink\Core\ShortUrl\Entity\ShortUrl;
use Shlinkio\Shlink\Core\ShortUrl\Helper\ShortUrlRedirectionBuilderInterface;
use Shlinkio\Shlink\Core\ShortUrl\Model\ShortUrlIdentifier;
use Shlinkio\Shlink\Core\Util\RedirectResponseHelperInterface;
use Shlinkio\Shlink\Core\Visit\RequestTrackerInterface;

use const Shlinkio\Shlink\REDIRECT_URL_REQUEST_ATTRIBUTE;

class RedirectActionTest extends TestCase
{
    private const string LONG_URL = 'https://domain.com/foo/bar?some=thing';

    private RedirectAction $action;
    private MockObject&ShortUrlRedirectLookup $redirectLookup;
    private MockObject&RequestTrackerInterface $requestTracker;
    private ShortUrlRedirectionBuilderInterface&MockObject $redirectBuilder;
    private MockObject&RedirectResponseHelperInterface $redirectRespHelper;

    #[Override]
    protected function setUp(): void
    {
        $this->redirectLookup = $this->createMock(ShortUrlRedirectLookup::class);
        $this->requestTracker = $this->createMock(RequestTrackerInterface::class);
        $this->redirectBuilder = $this->createMock(ShortUrlRedirectionBuilderInterface::class);
        $this->redirectBuilder->method('buildShortUrlRedirect')->willReturn(self::LONG_URL);
        $this->redirectRespHelper = $this->createMock(RedirectResponseHelperInterface::class);

        $this->action = new RedirectAction(
            $this->redirectLookup,
            $this->requestTracker,
            $this->redirectBuilder,
            $this->redirectRespHelper,
        );
    }

    #[Test]
    public function redirectionIsPerformedToLongUrl(): void
    {
        $shortCode = 'abc123';
        $shortUrl = ShortUrl::withLongUrl(self::LONG_URL);
        $expectedResp = new Response\RedirectResponse(self::LONG_URL);
        $request = new ServerRequest()->withAttribute('shortCode', $shortCode);

        $this->redirectLookup
            ->expects($this->once())
            ->method('resolveRedirect')
            ->with(
                ShortUrlIdentifier::fromShortCodeAndDomain($shortCode, ''),
            )
            ->willReturn(new RedirectTarget($shortUrl));
        $this->redirectBuilder
            ->expects($this->once())
            ->method('buildShortUrlRedirect')
            ->with($shortUrl, $request)
            ->willReturn(self::LONG_URL);
        $this->requestTracker
            ->expects($this->once())
            ->method('trackIfApplicable')
            ->with(
                $shortUrl,
                $request->withAttribute(REDIRECT_URL_REQUEST_ATTRIBUTE, self::LONG_URL),
            );
        $this->redirectRespHelper
            ->expects($this->once())
            ->method('buildRedirectResponse')
            ->with(
                self::LONG_URL,
            )
            ->willReturn($expectedResp);

        $response = $this->action->process($request, $this->createStub(RequestHandlerInterface::class));

        self::assertSame($expectedResp, $response);
    }

    #[Test]
    public function cachedRedirectDoesNotResolveRules(): void
    {
        $shortCode = 'abc123';
        $shortUrl = ShortUrl::withLongUrl(self::LONG_URL);
        $expectedResp = new Response\RedirectResponse(self::LONG_URL);
        $request = new ServerRequest()->withAttribute('shortCode', $shortCode);

        $this->redirectLookup
            ->expects($this->once())
            ->method('resolveRedirect')
            ->willReturn(new RedirectTarget($shortUrl, self::LONG_URL, true));
        $this->redirectBuilder->expects($this->never())->method('buildShortUrlRedirect');
        $this->redirectBuilder
            ->expects($this->once())
            ->method('buildCachedShortUrlRedirect')
            ->with(self::LONG_URL, true, $request)
            ->willReturn(self::LONG_URL);
        $this->requestTracker->expects($this->once())->method('trackIfApplicable');
        $this->redirectRespHelper
            ->expects($this->once())
            ->method('buildRedirectResponse')
            ->with(self::LONG_URL)
            ->willReturn($expectedResp);

        $response = $this->action->process($request, $this->createStub(RequestHandlerInterface::class));

        self::assertSame($expectedResp, $response);
    }

    #[Test]
    public function nextMiddlewareIsInvokedIfLongUrlIsNotFound(): void
    {
        $shortCode = 'abc123';
        $this->redirectLookup
            ->expects($this->once())
            ->method('resolveRedirect')
            ->with(
                ShortUrlIdentifier::fromShortCodeAndDomain($shortCode, ''),
            )
            ->willThrowException(ShortUrlNotFoundException::fromNotFound(ShortUrlIdentifier::fromShortCodeAndDomain(
                '',
            )));
        $this->redirectBuilder->expects($this->never())->method('buildShortUrlRedirect');
        $this->requestTracker->expects($this->never())->method('trackIfApplicable');
        $this->redirectRespHelper->expects($this->never())->method('buildRedirectResponse');

        $handler = $this->createMock(RequestHandlerInterface::class);
        $handler->expects($this->once())->method('handle')->withAnyParameters()->willReturn(new Response());

        $request = new ServerRequest()->withAttribute('shortCode', $shortCode);
        $this->action->process($request, $handler);
    }
}
