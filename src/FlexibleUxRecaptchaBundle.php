<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle;

use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Registers the reCAPTCHA services under the `flexible_ux_recaptcha` alias, the one
 * {@see AbstractBundle} derives from the class name, together with what the form field
 * needs in the browser: its form theme and the `assets/` directory of its Stimulus controller.
 *
 * The bundle class lives in `src/`, so {@see AbstractBundle::getPath()} (which returns
 * two directories up from this file) resolves to the package root — no override needed.
 */
final class FlexibleUxRecaptchaBundle extends AbstractBundle
{
    public const string DEFAULT_HOST = 'www.google.com';
    public const string ALTERNATIVE_HOST = 'www.recaptcha.net';

    /**
     * Set in `config/packages/flexible_ux_recaptcha.yaml`. Nothing is required: the two keys
     * default to the `RECAPTCHA3_KEY` and `RECAPTCHA3_SECRET` environment variables, which are
     * only read once a token is verified, so the bundle loads before they are defined.
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('site_key')
                    ->info('The site key of a reCAPTCHA v3 key pair. It is public: the browser asks Google for tokens with it.')
                    ->cannotBeEmpty()
                    ->defaultValue('%env(RECAPTCHA3_KEY)%')
                ->end()
                ->scalarNode('secret_key')
                    ->info('The secret key of the pair. It stays on the server, which sends it to Google with each token to verify.')
                    ->cannotBeEmpty()
                    ->defaultValue('%env(RECAPTCHA3_SECRET)%')
                ->end()
                ->floatNode('score_threshold')
                    ->info('Lowest score accepted, from 0.0 (very likely a bot) to 1.0 (very likely a person). Overridable per constraint with its "scoreThreshold" option.')
                    ->min(0.0)
                    ->max(1.0)
                    ->defaultValue(0.5)
                ->end()
                ->booleanNode('enabled')
                    ->info('Set to false where no token can be obtained (development, tests): the constraint then accepts any value and Google is never asked.')
                    ->defaultTrue()
                ->end()
                ->scalarNode('host')
                    ->info(\sprintf('Host of the reCAPTCHA service. Use "%s" where "%s" is not reachable.', self::ALTERNATIVE_HOST, self::DEFAULT_HOST))
                    ->cannotBeEmpty()
                    ->defaultValue(self::DEFAULT_HOST)
                    ->validate()
                        ->ifTrue(static fn (mixed $host): bool => !\is_string($host) || str_contains($host, '/'))
                        ->thenInvalid(\sprintf('The host must be a host name such as "%s", without a scheme or a path, %%s given.', self::ALTERNATIVE_HOST))
                    ->end()
                ->end()
                ->floatNode('timeout')
                    ->info('Seconds the verification request may take; past them the token counts as not verified.')
                    ->defaultValue(5.0)
                    ->validate()
                        // A float node takes an integer as it comes, without casting it.
                        ->ifTrue(static fn (mixed $timeout): bool => (\is_int($timeout) || \is_float($timeout)) && $timeout <= 0)
                        ->thenInvalid('The timeout must be greater than zero, %s given.')
                    ->end()
                ->end()
                ->scalarNode('http_client')
                    ->info('Id of the HTTP client service the verification request is sent with.')
                    ->cannotBeEmpty()
                    ->defaultValue('http_client')
                ->end()
            ->end();
    }

    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $container->setParameter('flexible_ux_recaptcha.site_key', $config['site_key']);
        $container->setParameter('flexible_ux_recaptcha.secret_key', $config['secret_key']);
        $container->setParameter('flexible_ux_recaptcha.score_threshold', $config['score_threshold']);
        $container->setParameter('flexible_ux_recaptcha.enabled', $config['enabled']);
        $container->setParameter('flexible_ux_recaptcha.host', $config['host']);
        $container->setParameter('flexible_ux_recaptcha.timeout', $config['timeout']);

        // The services reach the configured client through this alias, whatever its id.
        $container->setAlias('flexible_ux_recaptcha.http_client', $config['http_client']);

        $configurator->import('../config/services.php');
    }

    /**
     * Makes the field work with no manual wiring. Both prepends are guarded by
     * {@see ContainerBuilder::hasExtension()} so the bundle stays loadable without them.
     */
    public function prependExtension(ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        if ($container->hasExtension('framework')) {
            // Expose the bundle's `assets/` dir to AssetMapper under the name the Stimulus
            // controller is referenced by. Without this, vendored bundle assets are NOT
            // auto-discovered and the `recaptcha3` controller cannot be resolved.
            $container->prependExtensionConfig('framework', [
                'asset_mapper' => [
                    'paths' => [
                        $this->getPath().'/assets' => '@flexible-ux/recaptcha-bundle',
                    ],
                ],
            ]);
        }

        if ($container->hasExtension('twig')) {
            $container->prependExtensionConfig('twig', [
                'form_themes' => ['@FlexibleUxRecaptcha/form/recaptcha3_widget.html.twig'],
            ]);
        }
    }
}
