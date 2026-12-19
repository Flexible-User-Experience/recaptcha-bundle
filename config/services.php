<?php

declare(strict_types=1);

use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;
use FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface;
use FlexibleUx\RecaptchaBundle\IpResolver\RequestIpResolver;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3Validator;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use FlexibleUx\RecaptchaBundle\Verifier\SiteVerifyVerifier;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

/*
 * Reusable bundles register their own services explicitly (no autowiring or
 * autoconfiguration) and prefix service ids with the bundle alias, `flexible_ux_recaptcha.`.
 *
 * The parameters and the `flexible_ux_recaptcha.http_client` alias come from
 * `config/packages/flexible_ux_recaptcha.yaml` (see FlexibleUxRecaptchaBundle).
 *
 * The verifier and the IP resolver are also exposed for autowiring by their interface: the
 * first for application code that verifies a token outside a form, the second so that a
 * decorator of `flexible_ux_recaptcha.ip_resolver` can be type-hinted with it.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set('flexible_ux_recaptcha.ip_resolver', RequestIpResolver::class)
        ->args([
            service('request_stack'),
        ]);
    $services->alias(IpResolverInterface::class, 'flexible_ux_recaptcha.ip_resolver');

    $services->set('flexible_ux_recaptcha.verifier', SiteVerifyVerifier::class)
        ->args([
            service('flexible_ux_recaptcha.http_client'),
            param('flexible_ux_recaptcha.secret_key'),
            param('flexible_ux_recaptcha.score_threshold'),
            param('flexible_ux_recaptcha.host'),
            param('flexible_ux_recaptcha.timeout'),
            service('event_dispatcher')->nullOnInvalid(),
        ]);
    $services->alias(RecaptchaVerifierInterface::class, 'flexible_ux_recaptcha.verifier');

    // The `form.type` tag maps the type by its class, so
    // `->add('recaptcha', Recaptcha3Type::class)` resolves to this definition.
    $services->set('flexible_ux_recaptcha.form.type.recaptcha3', Recaptcha3Type::class)
        ->args([
            param('flexible_ux_recaptcha.site_key'),
            param('flexible_ux_recaptcha.host'),
            param('flexible_ux_recaptcha.enabled'),
        ])
        ->tag('form.type');

    // The tag maps the validator by its class, which is what the Recaptcha3 constraint
    // names as its validator.
    $services->set('flexible_ux_recaptcha.validator', Recaptcha3Validator::class)
        ->args([
            service('flexible_ux_recaptcha.verifier'),
            service('flexible_ux_recaptcha.ip_resolver'),
            param('flexible_ux_recaptcha.enabled'),
        ])
        ->tag('validator.constraint_validator');
};
