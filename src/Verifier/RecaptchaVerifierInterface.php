<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Verifier;

/**
 * Verifies the token a browser obtained from reCAPTCHA v3.
 */
interface RecaptchaVerifierInterface
{
    /**
     * Never throws for a token that cannot be verified, whatever the reason (a forged or
     * expired token, Google out of reach): the result says so.
     *
     * Implementations repeat the #[\NoDiscard] attribute, which PHP does not inherit.
     *
     * @param string      $token          what `grecaptcha.execute()` resolved to in the browser
     * @param string|null $expectedAction the action the token must have been issued for; null accepts any
     * @param float|null  $scoreThreshold lowest score accepted; null applies the configured one
     * @param string|null $remoteIp       address of the visitor, passed on to Google when given
     */
    #[\NoDiscard('it says whether the visitor passed the verification')]
    public function verify(string $token, ?string $expectedAction = null, ?float $scoreThreshold = null, ?string $remoteIp = null): RecaptchaResult;
}
