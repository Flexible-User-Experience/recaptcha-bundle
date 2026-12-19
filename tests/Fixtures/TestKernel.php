<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Fixtures;

use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

/**
 * Minimal application kernel used by the integration tests to boot the bundle inside a
 * real container (FrameworkBundle + TwigBundle + StimulusBundle + this bundle), render the
 * field and validate a token end to end.
 *
 * `$bundleConfig` stands in for `config/packages/flexible_ux_recaptcha.yaml`. Google is
 * played by the `test.http_client` service, a mock client the tests script: a configuration
 * that sets `http_client` to it never leaves the process.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig
     */
    public function __construct(
        string $environment = 'test',
        bool $debug = false,
        private readonly array $bundleConfig = [],
    ) {
        parent::__construct($environment, $debug);
    }

    /**
     * Where the kernel keeps its cache and logs. The project dir points here too, so nothing
     * (e.g. FrameworkBundle's debug-mode `config/reference.php` dump) is ever written into
     * the bundle tree.
     */
    public static function tmpDir(): string
    {
        return sys_get_temp_dir().'/flexible-ux-recaptcha-bundle';
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        // Provides the stimulus_controller Twig helper the form theme uses.
        yield new StimulusBundle();
        yield new FlexibleUxRecaptchaBundle();
    }

    public function getProjectDir(): string
    {
        return self::tmpDir();
    }

    public function getCacheDir(): string
    {
        // Vary by configuration, otherwise kernels booted with different bundle config
        // would reuse each other's compiled container.
        return \sprintf(
            '%s/cache/%s-%s',
            self::tmpDir(),
            $this->environment,
            substr(md5(serialize($this->bundleConfig)), 0, 8),
        );
    }

    public function getLogDir(): string
    {
        return self::tmpDir().'/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'php_errors' => ['log' => true],
            'form' => true,
            'csrf_protection' => false,
            'router' => ['utf8' => true],
            'assets' => false,
            'default_locale' => 'en',
        ]);

        $container->extension('twig', [
            'strict_variables' => true,
        ]);

        $container->extension('flexible_ux_recaptcha', $this->bundleConfig);

        $services = $container->services();
        $services->set('test.http_client', MockHttpClient::class)->public();

        // Expose what the tests use; otherwise the compiler inlines these private services,
        // or drops the unused autowiring aliases the bundle declares.
        $services
            ->alias('test.validator', 'validator')->public()
            ->alias('test.form.factory', 'form.factory')->public()
            ->alias('test.twig', 'twig')->public()
            ->alias('test.translator', 'translator')->public()
            ->alias('test.asset_mapper', 'asset_mapper')->public()
            ->alias('test.recaptcha_verifier', RecaptchaVerifierInterface::class)->public()
            ->alias('test.recaptcha_ip_resolver', IpResolverInterface::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}
