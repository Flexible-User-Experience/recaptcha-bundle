<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser\Harness;

use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Both ends of Google, so that the browser tests never reach the real one.
 *
 * In the browser, {@see api()} serves `fake-google-api.js` in place of `api.js`: a
 * `grecaptcha` whose tokens are a JSON document naming the action they were issued for and
 * the score they are worth. On the server, this object is the response factory of the mock
 * HTTP client the bundle posts those tokens to: it answers as `siteverify` does, and like
 * `siteverify` it accepts a token once.
 */
final class FakeGoogle
{
    /**
     * @param string $ledger file the identifiers of the tokens already verified are kept in
     */
    public function __construct(
        private readonly string $secret,
        private readonly string $ledger,
    ) {
    }

    public function api(): Response
    {
        return new Response(
            (string) file_get_contents(__DIR__.'/fake-google-api.js'),
            Response::HTTP_OK,
            ['Content-Type' => 'text/javascript; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    public function __invoke(string $method, string $url, array $options): ResponseInterface
    {
        parse_str((string) ($options['body'] ?? ''), $fields);

        return new JsonMockResponse($this->verify($fields));
    }

    /**
     * @param array<array-key, mixed> $fields
     *
     * @return array<string, mixed>
     */
    private function verify(array $fields): array
    {
        if ($this->secret !== ($fields['secret'] ?? null)) {
            return ['success' => false, 'error-codes' => ['invalid-input-secret']];
        }

        $token = \is_string($fields['response'] ?? null) ? json_decode($fields['response'], true) : null;
        if (!\is_array($token) || !\is_string($token['id'] ?? null) || !\is_string($token['action'] ?? null) || !is_numeric($token['score'] ?? null)) {
            return ['success' => false, 'error-codes' => ['invalid-input-response']];
        }

        if ($this->isSpent($token['id'])) {
            return ['success' => false, 'error-codes' => ['timeout-or-duplicate']];
        }

        return [
            'success' => true,
            'score' => (float) $token['score'],
            'action' => $token['action'],
            'challenge_ts' => gmdate('Y-m-d\TH:i:s\Z'),
            'hostname' => '127.0.0.1',
        ];
    }

    /**
     * Tells whether the token was verified before, and records that it now has been.
     */
    private function isSpent(string $id): bool
    {
        $spent = is_file($this->ledger) ? file($this->ledger, \FILE_IGNORE_NEW_LINES) : [];
        if (\in_array($id, $spent, true)) {
            return true;
        }

        if (!is_dir(\dirname($this->ledger))) {
            mkdir(\dirname($this->ledger), 0o777, true);
        }
        file_put_contents($this->ledger, $id."\n", \FILE_APPEND | \LOCK_EX);

        return false;
    }
}
