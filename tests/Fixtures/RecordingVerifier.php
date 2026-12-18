<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Fixtures;

use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;

/**
 * A verifier that answers what the test tells it to and remembers what it was asked.
 */
final class RecordingVerifier implements RecaptchaVerifierInterface
{
    public RecaptchaResult $result;

    /**
     * @var list<array{token: string, expectedAction: string|null, scoreThreshold: float|null, remoteIp: string|null}>
     */
    public array $calls = [];

    public function __construct()
    {
        $this->result = new RecaptchaResult(true, 0.9);
    }

    #[\NoDiscard]
    public function verify(string $token, ?string $expectedAction = null, ?float $scoreThreshold = null, ?string $remoteIp = null): RecaptchaResult
    {
        $this->calls[] = ['token' => $token, 'expectedAction' => $expectedAction, 'scoreThreshold' => $scoreThreshold, 'remoteIp' => $remoteIp];

        return $this->result;
    }
}
