<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\IpResolver;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Takes the address from the current request, so the trusted proxies of the application
 * are honoured. There is none outside a request (a console command, a message handler).
 */
final class RequestIpResolver implements IpResolverInterface
{
    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function resolveIp(): ?string
    {
        return $this->requestStack->getCurrentRequest()?->getClientIp();
    }
}
