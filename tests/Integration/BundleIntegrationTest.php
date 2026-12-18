<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Integration;

use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use FlexibleUx\RecaptchaBundle\Tests\Fixtures\TestKernel;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Boots a real kernel to prove the bundle loads: it is registered under its alias and its
 * service file is found from the package root.
 */
final class BundleIntegrationTest extends KernelTestCase
{
    public static function setUpBeforeClass(): void
    {
        // The kernel runs with debug off, so a container compiled by an earlier run would be
        // reused as is, whatever changed in the bundle since: start from an empty cache.
        (new Filesystem())->remove(TestKernel::tmpDir());
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    public function testTheBundleIsRegisteredUnderItsAlias(): void
    {
        $bundle = self::bootKernel()->getBundle('FlexibleUxRecaptchaBundle');

        self::assertInstanceOf(FlexibleUxRecaptchaBundle::class, $bundle);
        self::assertSame('flexible_ux_recaptcha', $bundle->getContainerExtension()?->getAlias());
    }

    public function testThePathIsThePackageRoot(): void
    {
        $path = self::bootKernel()->getBundle('FlexibleUxRecaptchaBundle')->getPath();

        self::assertSame(\dirname(__DIR__, 2), $path);
        self::assertFileExists($path.'/config/services.php');
    }
}
