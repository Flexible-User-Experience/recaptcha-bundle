<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

/*
 * Reusable bundles register their own services explicitly (no autowiring or
 * autoconfiguration) and prefix service ids with the bundle alias, `flexible_ux_recaptcha.`.
 *
 * No service is declared yet.
 */
return static function (ContainerConfigurator $container): void {
};
