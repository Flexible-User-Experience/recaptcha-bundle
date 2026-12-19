<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Verifier;

/**
 * What came out of verifying one token: whether it is accepted, and what Google said about it.
 *
 * `$success` is the verdict. It is true only when Google recognised the token and the token
 * also met what the caller asked for (the expected action, the score threshold); otherwise
 * `$errorCodes` says why, with Google's own codes or the `ERROR_*` ones below.
 */
final readonly class RecaptchaResult
{
    /** No token was given, so there was nothing to send to Google. */
    public const string ERROR_MISSING_INPUT_RESPONSE = 'missing-input-response';
    /** Google could not be reached, or did not answer in time. */
    public const string ERROR_CONNECTION_FAILED = 'connection-failed';
    /** Google answered with something else than a 200. */
    public const string ERROR_BAD_RESPONSE = 'bad-response';
    /** The answer was not the JSON document expected. */
    public const string ERROR_INVALID_JSON = 'invalid-json';
    /** Google refused the token without saying why. */
    public const string ERROR_UNKNOWN = 'unknown-error';
    /** The token was issued for another action than the expected one. */
    public const string ERROR_ACTION_MISMATCH = 'action-mismatch';
    /** The score is under the threshold. */
    public const string ERROR_SCORE_THRESHOLD_NOT_MET = 'score-threshold-not-met';

    /**
     * @param float|null              $score              from 0.0 (very likely a bot) to 1.0 (very likely a person)
     * @param string|null             $action             the action the token was issued for
     * @param string|null             $hostname           the site the token was issued on
     * @param \DateTimeImmutable|null $challengeTimestamp when the token was issued
     * @param list<string>            $errorCodes         empty when `$success` is true
     */
    public function __construct(
        public bool $success,
        public ?float $score = null,
        public ?string $action = null,
        public ?string $hostname = null,
        public ?\DateTimeImmutable $challengeTimestamp = null,
        public array $errorCodes = [],
    ) {
    }

    /**
     * A token that could not be verified at all.
     */
    public static function failure(string ...$errorCodes): self
    {
        return new self(false, errorCodes: array_values($errorCodes));
    }

    /**
     * The same assessment, turned down for the given reasons.
     */
    public function rejectedFor(string ...$errorCodes): self
    {
        return clone($this, ['success' => false, 'errorCodes' => array_values($errorCodes)]);
    }
}
