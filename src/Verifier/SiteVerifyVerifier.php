<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Verifier;

use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\HttpClient\Exception\DecodingExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Verifies tokens against the `siteverify` endpoint of reCAPTCHA, the one a v3 key pair
 * (site key and secret key) works with.
 *
 * Google only says whether the token is genuine and how it scores. Comparing the action
 * and the score with what the caller expects is done here, on a token Google recognised.
 */
final class SiteVerifyVerifier implements RecaptchaVerifierInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        #[\SensitiveParameter] private readonly string $secretKey,
        private readonly float $scoreThreshold = 0.5,
        private readonly string $host = FlexibleUxRecaptchaBundle::DEFAULT_HOST,
        private readonly float $timeout = 5.0,
        private readonly ?EventDispatcherInterface $eventDispatcher = null,
    ) {
    }

    #[\NoDiscard('it says whether the visitor passed the verification')]
    public function verify(string $token, ?string $expectedAction = null, ?float $scoreThreshold = null, ?string $remoteIp = null): RecaptchaResult
    {
        $scoreThreshold ??= $this->scoreThreshold;
        $result = $this->applyExpectations($this->assess($token, $remoteIp), $expectedAction, $scoreThreshold);

        $this->eventDispatcher?->dispatch(new RecaptchaVerifiedEvent($result, $expectedAction, $scoreThreshold));

        return $result;
    }

    /**
     * Asks Google about the token. Whatever goes wrong on the way is a failed result, never
     * an exception: a form must refuse the submission, not answer with an error page.
     */
    private function assess(string $token, ?string $remoteIp): RecaptchaResult
    {
        if ('' === $token) {
            return RecaptchaResult::failure(RecaptchaResult::ERROR_MISSING_INPUT_RESPONSE);
        }

        $body = ['secret' => $this->secretKey, 'response' => $token];
        if (null !== $remoteIp) {
            $body['remoteip'] = $remoteIp;
        }

        try {
            $response = $this->httpClient->request('POST', \sprintf('https://%s/recaptcha/api/siteverify', $this->host), [
                'body' => $body,
                // Neither a silent connection nor a slow answer may hold the request longer.
                'timeout' => $this->timeout,
                'max_duration' => $this->timeout,
            ]);

            if (200 !== $response->getStatusCode()) {
                return RecaptchaResult::failure(RecaptchaResult::ERROR_BAD_RESPONSE);
            }

            $data = $response->toArray(false);
        } catch (DecodingExceptionInterface) {
            return RecaptchaResult::failure(RecaptchaResult::ERROR_INVALID_JSON);
        } catch (TransportExceptionInterface) {
            return RecaptchaResult::failure(RecaptchaResult::ERROR_CONNECTION_FAILED);
        }

        $success = true === ($data['success'] ?? null);
        $errorCodes = [];
        if (!$success) {
            $errorCodes = array_values(array_filter((array) ($data['error-codes'] ?? []), \is_string(...)));
            $errorCodes = $errorCodes ?: [RecaptchaResult::ERROR_UNKNOWN];
        }

        return new RecaptchaResult(
            $success,
            is_numeric($data['score'] ?? null) ? (float) $data['score'] : null,
            \is_string($data['action'] ?? null) ? $data['action'] : null,
            \is_string($data['hostname'] ?? null) ? $data['hostname'] : null,
            self::parseTimestamp($data['challenge_ts'] ?? null),
            $errorCodes,
        );
    }

    private function applyExpectations(RecaptchaResult $result, ?string $expectedAction, float $scoreThreshold): RecaptchaResult
    {
        if (!$result->success) {
            return $result;
        }

        $errorCodes = [];
        if (null !== $expectedAction && $expectedAction !== $result->action) {
            $errorCodes[] = RecaptchaResult::ERROR_ACTION_MISMATCH;
        }
        // A token Google recognised without scoring it does not come from a v3 key: it
        // counts as the lowest score.
        if (($result->score ?? 0.0) < $scoreThreshold) {
            $errorCodes[] = RecaptchaResult::ERROR_SCORE_THRESHOLD_NOT_MET;
        }

        return $errorCodes ? $result->rejectedFor(...$errorCodes) : $result;
    }

    private static function parseTimestamp(mixed $timestamp): ?\DateTimeImmutable
    {
        if (!\is_string($timestamp) || '' === $timestamp) {
            return null;
        }

        try {
            return new \DateTimeImmutable($timestamp);
        } catch (\DateMalformedStringException) {
            return null;
        }
    }
}
