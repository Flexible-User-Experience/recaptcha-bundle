<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\IpResolver;

/**
 * Tells which address the visitor being verified comes from.
 *
 * Decorate the `flexible_ux_recaptcha.ip_resolver` service to read it from elsewhere, such
 * as the header a CDN sets, or to return null and keep it from Google.
 */
interface IpResolverInterface
{
    /**
     * @return string|null null leaves the address out of the verification request
     */
    public function resolveIp(): ?string;
}
