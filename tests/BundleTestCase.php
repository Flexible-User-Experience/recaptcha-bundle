<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests;

use FlexibleUx\RecaptchaBundle\Tests\Fixtures\TestKernel;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Base of the tests that boot the bundle inside {@see TestKernel}: it passes them the bundle
 * configuration of each test and plays Google.
 */
abstract class BundleTestCase extends KernelTestCase
{
    protected const array CONFIG = [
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
    protected array $requests = [];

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

    /**
     * Scripts what the mock client playing Google answers, and records what it is sent.
     *
     * @param array<string, mixed> $answer
     */
    protected function googleAnswers(array $answer): void
    {
        /** @var MockHttpClient $client */
        $client = self::getContainer()->get('test.http_client');
        $client->setResponseFactory(function (string $method, string $url, array $options) use ($answer): JsonMockResponse {
            parse_str($options['body'], $fields);
            $this->requests[] = ['url' => $url, 'fields' => $fields];

            return new JsonMockResponse($answer);
        });
    }

    protected function validator(): ValidatorInterface
    {
        return self::getContainer()->get('test.validator');
    }

    protected function verifier(): RecaptchaVerifierInterface
    {
        return self::getContainer()->get('test.recaptcha_verifier');
    }

    /**
     * @param array<string, mixed> $context
     */
    protected function render(string $template, array $context = []): \Dom\HTMLDocument
    {
        $html = self::getContainer()->get('test.twig')->createTemplate($template)->render($context);

        return \Dom\HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>');
    }
}
