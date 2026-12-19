<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Event;

use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;

/**
 * Dispatched once per verified token, accepted or not: where an application reads the score,
 * to log it or to act on it beyond accepting or refusing the submission.
 */
final readonly class RecaptchaVerifiedEvent
{
    /**
     * @param string|null $expectedAction the action the token had to be issued for, if any
     * @param float       $scoreThreshold the threshold the score was compared with
     */
    public function __construct(
        public RecaptchaResult $result,
        public ?string $expectedAction,
        public float $scoreThreshold,
    ) {
    }
}
