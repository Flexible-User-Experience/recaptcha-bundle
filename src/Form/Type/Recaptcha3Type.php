<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Form\Type;

use FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A hidden field that the `recaptcha3` Stimulus controller fills with a reCAPTCHA v3 token
 * when the form is submitted, and that validates that token by itself.
 *
 * Nothing is shown to the visitor but Google's badge, or the notice that may replace it
 * (the `notice` option). With the bundle disabled the field is a plain hidden input: no
 * controller, no request to Google, and any submission is accepted.
 */
final class Recaptcha3Type extends AbstractType
{
    public const string DEFAULT_ACTION = 'homepage';

    public function __construct(
        private readonly string $siteKey,
        private readonly string $host = FlexibleUxRecaptchaBundle::DEFAULT_HOST,
        private readonly bool $enabled = true,
    ) {
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            // The token is no data of the application.
            'mapped' => false,
            // A hidden field hands its errors to the form by default. They stay here, where
            // the row of the field renders them.
            'error_bubbling' => false,
            'action_name' => self::DEFAULT_ACTION,
            'locale' => null,
            'script_nonce_csp' => null,
            'notice' => false,
            'notice_attr' => ['class' => 'recaptcha-notice'],
        ]);

        $resolver->setAllowedTypes('action_name', 'string');
        $resolver->setAllowedValues('action_name', static fn (string $action): bool => 1 === preg_match(Recaptcha3::ACTION_PATTERN, $action));
        $resolver->setInfo('action_name', 'What the visitor is doing, as reCAPTCHA reports it: letters, digits, underscores and slashes. The token is issued for it and must come back with it.');
        $resolver->setAllowedTypes('locale', ['null', 'string']);
        $resolver->setInfo('locale', 'Language of the reCAPTCHA badge. Google picks the one of the browser when null.');
        $resolver->setAllowedTypes('script_nonce_csp', ['null', 'string']);
        $resolver->setInfo('script_nonce_csp', 'Nonce of the Content Security Policy of the page, set on the script element that loads reCAPTCHA.');
        $resolver->setAllowedTypes('notice', 'bool');
        $resolver->setInfo('notice', 'Render the sentence Google asks for where its badge is hidden.');
        $resolver->setAllowedTypes('notice_attr', 'array');
        $resolver->setInfo('notice_attr', 'HTML attributes of the paragraph of the notice.');

        // The validator extension of the Form component defines the option; without it
        // there is nothing to validate the token with.
        if ($resolver->isDefined('constraints')) {
            $resolver->addNormalizer('constraints', self::expectTheActionOfTheField(...));
        }
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $query = ['render' => $this->siteKey];
        if (null !== $options['locale'] && '' !== $options['locale']) {
            // Google writes regions with a hyphen (pt-BR), Symfony with an underscore.
            $query['hl'] = str_replace('_', '-', $options['locale']);
        }

        $view->vars['site_key'] = $this->siteKey;
        $view->vars['host'] = $this->host;
        $view->vars['enabled'] = $this->enabled;
        $view->vars['action_name'] = $options['action_name'];
        $view->vars['locale'] = $options['locale'];
        $view->vars['script_nonce_csp'] = $options['script_nonce_csp'];
        $view->vars['notice'] = $options['notice'];
        $view->vars['notice_attr'] = $options['notice_attr'];
        $view->vars['api_url'] = \sprintf('https://%s/recaptcha/api.js?%s', $this->host, http_build_query($query));
        // A token is good for one verification. The one of a refused submission is not sent
        // back to the page: the controller asks for another when the form is submitted again.
        $view->vars['value'] = '';
    }

    public function getParent(): string
    {
        return HiddenType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'flexible_ux_recaptcha3';
    }

    /**
     * Makes the field validate itself: a Recaptcha3 constraint is added unless one is given,
     * and one that names no action expects the action of the field, the one the token is
     * issued for.
     *
     * @param list<object> $constraints
     *
     * @return list<object>
     */
    private static function expectTheActionOfTheField(Options $options, array $constraints): array
    {
        $given = false;

        foreach ($constraints as $key => $constraint) {
            if (!$constraint instanceof Recaptcha3) {
                continue;
            }

            $given = true;

            if (null === $constraint->action) {
                // A copy: the constraint may be shared with another field.
                $constraints[$key] = clone $constraint;
                $constraints[$key]->action = $options['action_name'];
            }
        }

        if (!$given) {
            $constraints[] = new Recaptcha3(action: $options['action_name']);
        }

        return $constraints;
    }
}
