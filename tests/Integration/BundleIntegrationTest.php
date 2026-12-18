<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Integration;

use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use FlexibleUx\RecaptchaBundle\IpResolver\RequestIpResolver;
use FlexibleUx\RecaptchaBundle\Tests\Fixtures\TestKernel;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use FlexibleUx\RecaptchaBundle\Verifier\SiteVerifyVerifier;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Boots a real kernel to prove the whole bundle is wired: the configuration reaches the
 * services, and a token is validated through the application's own validator, down to the
 * request Google would receive.
 */
final class BundleIntegrationTest extends KernelTestCase
{
    private const array CONFIG = [
        'site_key' => 'the-site-key',
        'secret_key' => 'the-secret',
        'score_threshold' => 0.6,
        'http_client' => 'test.http_client',
    ];

    /**
     * What Google received, one entry per request.
     *
     * @var list<array{url: string, fields: array<string, string>}>
     */
    private array $requests = [];

    public static function setUpBeforeClass(): void
    {
        // The kernel runs with debug off, so a container compiled by an earlier run would be
        // reused as is, whatever changed in the bundle since: start from an empty cache.
        (new Filesystem())->remove(TestKernel::tmpDir());
    }

    /**
     * @param array{bundle_config?: array<string, mixed>} $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return new TestKernel('test', false, $options['bundle_config'] ?? []);
    }

    public function testTheBundleIsRegisteredUnderItsAlias(): void
    {
        $bundle = self::bootKernel(['bundle_config' => self::CONFIG])->getBundle('FlexibleUxRecaptchaBundle');

        self::assertInstanceOf(FlexibleUxRecaptchaBundle::class, $bundle);
        self::assertSame('flexible_ux_recaptcha', $bundle->getContainerExtension()?->getAlias());
    }

    public function testThePathIsThePackageRoot(): void
    {
        $path = self::bootKernel(['bundle_config' => self::CONFIG])->getBundle('FlexibleUxRecaptchaBundle')->getPath();

        self::assertSame(\dirname(__DIR__, 2), $path);
        self::assertFileExists($path.'/config/services.php');
    }

    public function testTheConfigurationIsExposedAsParameters(): void
    {
        self::bootKernel(['bundle_config' => self::CONFIG]);
        $container = self::getContainer();

        self::assertSame('the-site-key', $container->getParameter('flexible_ux_recaptcha.site_key'));
        self::assertSame('the-secret', $container->getParameter('flexible_ux_recaptcha.secret_key'));
        self::assertSame(0.6, $container->getParameter('flexible_ux_recaptcha.score_threshold'));
        self::assertTrue($container->getParameter('flexible_ux_recaptcha.enabled'));
        self::assertSame('www.google.com', $container->getParameter('flexible_ux_recaptcha.host'));
        self::assertSame(5.0, $container->getParameter('flexible_ux_recaptcha.timeout'));
    }

    public function testTheVerifierAndTheIpResolverAreExposedByTheirInterface(): void
    {
        self::bootKernel(['bundle_config' => self::CONFIG]);

        self::assertInstanceOf(SiteVerifyVerifier::class, self::getContainer()->get('test.recaptcha_verifier'));
        self::assertInstanceOf(RequestIpResolver::class, self::getContainer()->get('test.recaptcha_ip_resolver'));
    }

    public function testATokenIsValidatedThroughTheValidatorOfTheApplication(): void
    {
        self::bootKernel(['bundle_config' => self::CONFIG]);
        $this->googleAnswers(['success' => true, 'score' => 0.9, 'action' => 'contact']);
        self::getContainer()->get('request_stack')->push(Request::create('/contact', 'POST', server: ['REMOTE_ADDR' => '203.0.113.7']));
        $events = [];
        self::getContainer()->get('event_dispatcher')->addListener(
            RecaptchaVerifiedEvent::class,
            static function (RecaptchaVerifiedEvent $event) use (&$events): void {
                $events[] = $event;
            },
        );

        $violations = $this->validator()->validate('the-token', new Recaptcha3(action: 'contact'));

        self::assertCount(0, $violations);
        self::assertSame(
            [[
                'url' => 'https://www.google.com/recaptcha/api/siteverify',
                'fields' => ['secret' => 'the-secret', 'response' => 'the-token', 'remoteip' => '203.0.113.7'],
            ]],
            $this->requests,
        );
        // The verifier got the dispatcher of the application and the configured threshold.
        self::assertCount(1, $events);
        self::assertTrue($events[0]->result->success);
        self::assertSame(0.9, $events[0]->result->score);
        self::assertSame('contact', $events[0]->expectedAction);
        self::assertSame(0.6, $events[0]->scoreThreshold);
    }

    public function testAScoreUnderTheConfiguredThresholdRaisesTheViolation(): void
    {
        self::bootKernel(['bundle_config' => self::CONFIG]);
        $this->googleAnswers(['success' => true, 'score' => 0.5, 'action' => 'contact']);

        $violations = $this->validator()->validate('the-token', new Recaptcha3());

        self::assertCount(1, $violations);
        self::assertSame(Recaptcha3::INVALID_ERROR, $violations[0]->getCode());
        self::assertSame('The anti-spam verification failed. Please try again.', $violations[0]->getMessage());
        self::assertSame(['{{ errorCodes }}' => RecaptchaResult::ERROR_SCORE_THRESHOLD_NOT_MET], $violations[0]->getParameters());
    }

    public function testNothingIsVerifiedWhenTheBundleIsDisabled(): void
    {
        self::bootKernel(['bundle_config' => ['enabled' => false] + self::CONFIG]);
        $this->googleAnswers(['success' => false, 'error-codes' => ['invalid-input-response']]);

        self::assertCount(0, $this->validator()->validate(null, new Recaptcha3()));
        self::assertCount(0, $this->validator()->validate('the-token', new Recaptcha3()));
        self::assertSame([], $this->requests);
    }

    public function testTheConfiguredHostIsAsked(): void
    {
        self::bootKernel(['bundle_config' => ['host' => 'www.recaptcha.net'] + self::CONFIG]);
        $this->googleAnswers(['success' => true, 'score' => 0.9]);

        self::assertTrue($this->verifier()->verify('the-token')->success);
        self::assertSame('https://www.recaptcha.net/recaptcha/api/siteverify', $this->requests[0]['url']);
    }

    public function testTheKeysDefaultToTheEnvironment(): void
    {
        $_ENV['RECAPTCHA3_KEY'] = 'the-site-key-of-the-environment';
        $_ENV['RECAPTCHA3_SECRET'] = 'the-secret-of-the-environment';

        try {
            self::bootKernel(['bundle_config' => ['http_client' => 'test.http_client']]);
            $this->googleAnswers(['success' => true, 'score' => 0.9]);

            self::assertSame('the-site-key-of-the-environment', self::getContainer()->getParameter('flexible_ux_recaptcha.site_key'));
            self::assertTrue($this->verifier()->verify('the-token')->success);
            self::assertSame('the-secret-of-the-environment', $this->requests[0]['fields']['secret']);
        } finally {
            unset($_ENV['RECAPTCHA3_KEY'], $_ENV['RECAPTCHA3_SECRET']);
        }
    }

    public function testTheBundleLoadsWithoutAnyConfiguration(): void
    {
        // Not even the two environment variables: they are read when a token is verified,
        // so installing the bundle does not break an application that has not set them yet.
        self::bootKernel();

        self::assertTrue(self::getContainer()->has('test.recaptcha_verifier'));
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    #[DataProvider('provideInvalidConfigurations')]
    public function testAnInvalidConfigurationIsRefused(array $bundleConfig, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);

        self::bootKernel(['bundle_config' => $bundleConfig + self::CONFIG]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function provideInvalidConfigurations(): iterable
    {
        yield 'a threshold above one' => [['score_threshold' => 1.5], 'flexible_ux_recaptcha.score_threshold'];
        yield 'a negative threshold' => [['score_threshold' => -0.1], 'flexible_ux_recaptcha.score_threshold'];
        yield 'a URL as host' => [['host' => 'https://www.recaptcha.net'], 'without a scheme or a path'];
        yield 'no timeout' => [['timeout' => 0], 'The timeout must be greater than zero'];
        yield 'an empty site key' => [['site_key' => ''], 'flexible_ux_recaptcha.site_key'];
        yield 'an empty secret key' => [['secret_key' => ''], 'flexible_ux_recaptcha.secret_key'];
        yield 'an unknown key' => [['secret' => 'the-secret'], 'Unrecognized option "secret"'];
    }

    /**
     * Scripts what the mock client playing Google answers, and records what it is sent.
     *
     * @param array<string, mixed> $answer
     */
    private function googleAnswers(array $answer): void
    {
        /** @var MockHttpClient $client */
        $client = self::getContainer()->get('test.http_client');
        $client->setResponseFactory(function (string $method, string $url, array $options) use ($answer): JsonMockResponse {
            parse_str($options['body'], $fields);
            $this->requests[] = ['url' => $url, 'fields' => $fields];

            return new JsonMockResponse($answer);
        });
    }

    private function validator(): ValidatorInterface
    {
        return self::getContainer()->get('test.validator');
    }

    private function verifier(): RecaptchaVerifierInterface
    {
        return self::getContainer()->get('test.recaptcha_verifier');
    }
}
