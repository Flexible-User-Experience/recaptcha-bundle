<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Registers the reCAPTCHA services under the `flexible_ux_recaptcha` alias, the one
 * {@see AbstractBundle} derives from the class name.
 *
 * The bundle class lives in `src/`, so {@see AbstractBundle::getPath()} (which returns
 * two directories up from this file) resolves to the package root — no override needed.
 */
final class FlexibleUxRecaptchaBundle extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $configurator->import('../config/services.php');
    }
}
