<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Verifier;

use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;
use FlexibleUx\RecaptchaBundle\Verifier\SiteVerifyVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SiteVerifyVerifierTest extends TestCase
{
    private const array HUMAN = [
        'success' => true,
        'score' => 0.9,
        'action' => 'contact',
        'challenge_ts' => '2026-12-18T10:00:00Z',
        'hostname' => 'example.com',
    ];

    /**
     * What the verifier sent, one entry per request.
     *
     * @var list<array{method: string, url: string, fields: array<string, string>, timeout: mixed, max_duration: mixed}>
     */
    private array $requests = [];

    public function testATokenGoogleScoresHighIsAccepted(): void
    {
        $result = $this->createVerifier(self::HUMAN)->verify('the-token', 'contact', remoteIp: '203.0.113.7');

        self::assertTrue($result->success);
        self::assertSame([], $result->errorCodes);
        self::assertSame(0.9, $result->score);
        self::assertSame('contact', $result->action);
        self::assertSame('example.com', $result->hostname);
        self::assertEquals(new \DateTimeImmutable('2026-12-18T10:00:00Z'), $result->challengeTimestamp);
    }

    public function testTheSecretTheTokenAndTheAddressArePostedToGoogle(): void
    {
        (void) $this->createVerifier(self::HUMAN)->verify('the-token', remoteIp: '203.0.113.7');

        self::assertCount(1, $this->requests);
        self::assertSame('POST', $this->requests[0]['method']);
        self::assertSame('https://www.google.com/recaptcha/api/siteverify', $this->requests[0]['url']);
        self::assertSame(
            ['secret' => 'the-secret', 'response' => 'the-token', 'remoteip' => '203.0.113.7'],
            $this->requests[0]['fields'],
        );
    }

    public function testTheAddressIsLeftOutWhenUnknown(): void
    {
        (void) $this->createVerifier(self::HUMAN)->verify('the-token');

        self::assertSame(['secret' => 'the-secret', 'response' => 'the-token'], $this->requests[0]['fields']);
    }

    public function testTheRequestIsBoundByTheTimeout(): void
    {
        (void) $this->createVerifier(self::HUMAN, timeout: 2.5)->verify('the-token');

        self::assertSame(2.5, $this->requests[0]['timeout']);
        self::assertSame(2.5, $this->requests[0]['max_duration']);
    }

    public function testAnotherHostCanBeAsked(): void
    {
        (void) $this->createVerifier(self::HUMAN, host: 'www.recaptcha.net')->verify('the-token');

        self::assertSame('https://www.recaptcha.net/recaptcha/api/siteverify', $this->requests[0]['url']);
    }

    public function testAScoreUnderTheThresholdIsRefusedAndKept(): void
    {
        $result = $this->createVerifier(['score' => 0.3] + self::HUMAN)->verify('the-token');

        self::assertFalse($result->success);
        self::assertSame([RecaptchaResult::ERROR_SCORE_THRESHOLD_NOT_MET], $result->errorCodes);
        // What Google said stays readable on a result turned down here.
        self::assertSame(0.3, $result->score);
        self::assertSame('contact', $result->action);
        self::assertSame('example.com', $result->hostname);
    }

    public function testAScoreEqualToTheThresholdIsAccepted(): void
    {
        self::assertTrue($this->createVerifier(['score' => 0.5] + self::HUMAN)->verify('the-token')->success);
    }

    public function testTheThresholdOfACallOverridesTheConfiguredOne(): void
    {
        $verifier = $this->createVerifier(['score' => 0.6] + self::HUMAN, scoreThreshold: 0.5);

        self::assertTrue($verifier->verify('the-token')->success);
        self::assertFalse($verifier->verify('the-token', scoreThreshold: 0.7)->success);
        self::assertTrue($verifier->verify('the-token', scoreThreshold: 0.0)->success);
    }

    public function testATokenWithoutAScoreCountsAsTheLowestOne(): void
    {
        $answer = self::HUMAN;
        unset($answer['score']);

        $result = $this->createVerifier($answer)->verify('the-token');

        self::assertFalse($result->success);
        self::assertSame([RecaptchaResult::ERROR_SCORE_THRESHOLD_NOT_MET], $result->errorCodes);
        self::assertNull($result->score);
    }

    public function testATokenIssuedForAnotherActionIsRefused(): void
    {
        $result = $this->createVerifier(self::HUMAN)->verify('the-token', 'login');

        self::assertFalse($result->success);
        self::assertSame([RecaptchaResult::ERROR_ACTION_MISMATCH], $result->errorCodes);
        self::assertSame('contact', $result->action);
    }

    public function testAnyActionIsAcceptedWhenNoneIsExpected(): void
    {
        self::assertTrue($this->createVerifier(self::HUMAN)->verify('the-token')->success);
    }

    public function testEveryUnmetExpectationIsReported(): void
    {
        $result = $this->createVerifier(['score' => 0.1] + self::HUMAN)->verify('the-token', 'login');

        self::assertSame(
            [RecaptchaResult::ERROR_ACTION_MISMATCH, RecaptchaResult::ERROR_SCORE_THRESHOLD_NOT_MET],
            $result->errorCodes,
        );
    }

    public function testTheReasonsGoogleGivesAreKept(): void
    {
        $result = $this->createVerifier(['success' => false, 'error-codes' => ['timeout-or-duplicate']])->verify('the-token', 'contact');

        self::assertFalse($result->success);
        // Nothing else is compared on a token Google did not recognise.
        self::assertSame(['timeout-or-duplicate'], $result->errorCodes);
        self::assertNull($result->score);
    }

    public function testARefusalWithoutAReasonIsAnUnknownError(): void
    {
        $result = $this->createVerifier(['success' => false])->verify('the-token');

        self::assertFalse($result->success);
        self::assertSame([RecaptchaResult::ERROR_UNKNOWN], $result->errorCodes);
    }

    public function testAnEmptyTokenNeverReachesGoogle(): void
    {
        $result = $this->createVerifier(self::HUMAN)->verify('');

        self::assertFalse($result->success);
        self::assertSame([RecaptchaResult::ERROR_MISSING_INPUT_RESPONSE], $result->errorCodes);
        self::assertSame([], $this->requests);
    }

    /**
     * @param list<string> $errorCodes
     */
    #[DataProvider('provideBrokenAnswers')]
    public function testABrokenAnswerIsAFailedResultNotAnException(MockResponse $answer, array $errorCodes): void
    {
        $result = $this->createVerifier($answer)->verify('the-token');

        self::assertFalse($result->success);
        self::assertSame($errorCodes, $result->errorCodes);
    }

    /**
     * @return iterable<string, array{MockResponse, list<string>}>
     */
    public static function provideBrokenAnswers(): iterable
    {
        yield 'Google out of reach' => [
            new MockResponse('', ['error' => 'Could not resolve host: www.google.com']),
            [RecaptchaResult::ERROR_CONNECTION_FAILED],
        ];
        yield 'a server error' => [
            new MockResponse('{"success": true, "score": 0.9}', ['http_code' => 503, 'response_headers' => ['content-type' => 'application/json']]),
            [RecaptchaResult::ERROR_BAD_RESPONSE],
        ];
        yield 'an HTML page' => [
            new MockResponse('<html><body>Sorry</body></html>', ['response_headers' => ['content-type' => 'text/html']]),
            [RecaptchaResult::ERROR_INVALID_JSON],
        ];
        yield 'truncated JSON' => [
            new MockResponse('{"success": tr', ['response_headers' => ['content-type' => 'application/json']]),
            [RecaptchaResult::ERROR_INVALID_JSON],
        ];
        yield 'JSON that is no document' => [
            new MockResponse('true', ['response_headers' => ['content-type' => 'application/json']]),
            [RecaptchaResult::ERROR_INVALID_JSON],
        ];
    }

    public function testAnUnreadableTimestampIsLeftOut(): void
    {
        $result = $this->createVerifier(['challenge_ts' => 'not a date'] + self::HUMAN)->verify('the-token');

        self::assertTrue($result->success);
        self::assertNull($result->challengeTimestamp);
    }

    public function testEveryVerificationIsDispatched(): void
    {
        $dispatcher = new class implements EventDispatcherInterface {
            /** @var list<object> */
            public array $events = [];

            public function dispatch(object $event): object
            {
                $this->events[] = $event;

                return $event;
            }
        };
        $verifier = $this->createVerifier(['score' => 0.3] + self::HUMAN, scoreThreshold: 0.5, eventDispatcher: $dispatcher);

        $accepted = $verifier->verify('the-token', 'contact', 0.2);
        $refused = $verifier->verify('the-token');
        $empty = $verifier->verify('');

        self::assertEquals(
            [
                new RecaptchaVerifiedEvent($accepted, 'contact', 0.2),
                new RecaptchaVerifiedEvent($refused, null, 0.5),
                new RecaptchaVerifiedEvent($empty, null, 0.5),
            ],
            $dispatcher->events,
        );
        self::assertTrue($accepted->success);
        self::assertFalse($refused->success);
    }

    public function testDiscardingTheResultIsReported(): void
    {
        $verifier = $this->createVerifier(self::HUMAN);
        $warnings = [];
        set_error_handler(static function (int $type, string $message) use (&$warnings): bool {
            $warnings[] = $message;

            return true;
        }, \E_USER_WARNING);

        try {
            // On purpose: a verification nobody looks at lets everything through.
            $verifier->verify('the-token');
        } finally {
            restore_error_handler();
        }

        self::assertCount(1, $warnings);
        self::assertStringContainsString('SiteVerifyVerifier::verify() should either be used or intentionally ignored', $warnings[0]);
    }

    /**
     * @param array<string, mixed>|MockResponse $answer what Google answers to every request
     */
    private function createVerifier(
        array|MockResponse $answer,
        float $scoreThreshold = 0.5,
        string $host = 'www.google.com',
        float $timeout = 5.0,
        ?EventDispatcherInterface $eventDispatcher = null,
    ): SiteVerifyVerifier {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($answer): MockResponse {
            parse_str($options['body'], $fields);
            $this->requests[] = [
                'method' => $method,
                'url' => $url,
                'fields' => $fields,
                'timeout' => $options['timeout'],
                'max_duration' => $options['max_duration'],
            ];

            return \is_array($answer) ? new JsonMockResponse($answer) : $answer;
        });

        return new SiteVerifyVerifier($client, 'the-secret', $scoreThreshold, $host, $timeout, $eventDispatcher);
    }
}
