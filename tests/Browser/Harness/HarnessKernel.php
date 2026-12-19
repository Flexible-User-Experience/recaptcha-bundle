<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser\Harness;

use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/**
 * The application the browser tests run against: a consumer of the bundle the way a real
 * Symfony application is one, with AssetMapper, its importmap and StimulusBundle's loader
 * wired as `composer require` would wire them. Its project dir is `project/` next to this
 * file; `build.php` fills it (Stimulus in `importmap.php` and `assets/vendor/`), `router.php`
 * serves it from PHP's built-in web server for Panther, and `ContactController` renders the
 * one form the tests submit.
 *
 * Google is never asked anything. {@see FakeGoogle} plays both of its ends: the `api.js` the
 * page loads, served by this kernel, and the `siteverify` endpoint the bundle posts the
 * token to, behind a mock HTTP client.
 */
final class HarnessKernel extends Kernel
{
    use MicroKernelTrait;

    public const string SITE_KEY = 'the-site-key';
    public const string SECRET_KEY = 'the-secret';

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new StimulusBundle();
        yield new FlexibleUxRecaptchaBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__.'/project';
    }

    public function getCacheDir(): string
    {
        return $this->getProjectDir().'/var/cache/'.$this->environment;
    }

    public function getLogDir(): string
    {
        return $this->getProjectDir().'/var/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'browser-harness',
            'http_method_override' => false,
            'php_errors' => ['log' => true],
            'form' => true,
            'csrf_protection' => false,
            'router' => ['utf8' => true],
            'assets' => false,
            'asset_mapper' => [
                'paths' => ['assets/'],
                // Serve `/assets/*` from the kernel: the pages are rendered on the fly and the
                // mapped files read straight from the bundle's working tree.
                'server' => true,
                'missing_import_mode' => 'strict',
            ],
        ]);

        $container->extension('twig', [
            'strict_variables' => true,
        ]);

        $container->extension('flexible_ux_recaptcha', [
            'site_key' => self::SITE_KEY,
            'secret_key' => self::SECRET_KEY,
            'score_threshold' => 0.5,
            'http_client' => 'harness.fake_google.http_client',
        ]);

        $container->services()
            ->set(FakeGoogle::class)
                ->args([self::SECRET_KEY, '%kernel.project_dir%/var/fake-google-spent-tokens'])
                ->public()
            ->set('harness.fake_google.http_client', MockHttpClient::class)
                ->args([service(FakeGoogle::class)])
            ->set(ContactController::class)
                ->args([service('twig'), service('form.factory')])
                ->tag('kernel.event_listener', ['event' => RecaptchaVerifiedEvent::class, 'method' => 'onVerified'])
                ->public()
            // For build.php, which drives `importmap:require` without symfony/console.
            ->alias('harness.importmap.manager', 'asset_mapper.importmap.manager')->public()
            ->alias('harness.importmap.config_reader', 'asset_mapper.importmap.config_reader')->public()
            ->alias('harness.importmap.downloader', 'asset_mapper.importmap.remote_package_downloader')->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('contact', '/')
            ->controller(ContactController::class)
            ->methods(['GET', 'POST']);

        // Where the page finds "Google": the path and the query string are the ones the field
        // builds, only the origin is swapped (see templates/contact.html.twig).
        $routes->add('fake_google_api', '/fake-google/recaptcha/api.js')
            ->controller([FakeGoogle::class, 'api'])
            ->methods(['GET']);
    }
}
