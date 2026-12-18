<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Fixtures;

use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Minimal application kernel used by the integration tests to boot the bundle inside a
 * real container (FrameworkBundle + this bundle).
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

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
        yield new FlexibleUxRecaptchaBundle();
    }

    public function getProjectDir(): string
    {
        return self::tmpDir();
    }

    public function getCacheDir(): string
    {
        return self::tmpDir().'/cache/'.$this->environment;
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
            'router' => ['utf8' => true],
        ]);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
    }
}
