# FlexibleUxRecaptchaBundle

A Symfony bundle for [Google reCAPTCHA v3](https://developers.google.com/recaptcha/docs/v3): a hidden
form field, a validation constraint and a Stimulus controller wired with AssetMapper.

> **Work in progress.** There is no release yet. The configuration, the token verifier, the
> `Recaptcha3` constraint, the form field and its Stimulus controller are in place; the Flex recipe
> and the documentation are still to come. See [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.5+
- Symfony 8.1+, with AssetMapper and [StimulusBundle](https://symfony.com/bundles/StimulusBundle/current/index.html) 3

## Usage

Set the two keys of your site, `RECAPTCHA3_KEY` and `RECAPTCHA3_SECRET`, in the environment, and add
the field to a form. It is not mapped and validates itself:

```php
use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;

$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
]);
```

```twig
{{ form_row(form.recaptcha) }}
```

The field renders a hidden input bound to the `recaptcha3` Stimulus controller. The controller loads
reCAPTCHA, asks for a token when the form is submitted and lets the submission go on once the token
is in. On the server the token is verified with Google and must come back for the `contact` action
with a score of at least `score_threshold`; otherwise the field carries the error, which its row
renders.

Until the recipe exists, enable the controller in `assets/controllers.json` yourself if Flex has not
done it:

```json
{
    "controllers": {
        "@flexible-ux/recaptcha-bundle": {
            "recaptcha3": { "enabled": true, "fetch": "lazy" }
        }
    }
}
```

Every setting has a default:

```yaml
# config/packages/flexible_ux_recaptcha.yaml
flexible_ux_recaptcha:
    site_key: '%env(RECAPTCHA3_KEY)%'
    secret_key: '%env(RECAPTCHA3_SECRET)%'
    score_threshold: 0.5
    enabled: true            # when false the field accepts anything and Google is not asked
    host: www.google.com     # www.recaptcha.net where Google is not reachable
    timeout: 5.0

when@test:
    flexible_ux_recaptcha:
        enabled: false
```

Google lets you hide its badge (`.grecaptcha-badge { visibility: hidden; }`) as long as the form says
that reCAPTCHA protects it. The `notice` option renders that sentence, translated, after the input:

```php
$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'notice' => true,
    'notice_attr' => ['class' => 'text-xs text-gray-500'],
]);
```

## Development

```console
composer install
vendor/bin/phpunit                        # unit and integration tests
vendor/bin/bdi detect drivers             # once: a chromedriver matching your Chrome, into drivers/
php tests/Browser/Harness/build.php       # once: Stimulus into the harness importmap (needs network)
vendor/bin/phpunit --testsuite browser    # the field in a headless Chrome, through Symfony Panther
```

The browser suite drives a form with the field in Chrome through [Symfony Panther](https://github.com/symfony/panther)
against the harness application in `tests/Browser/Harness`, a consumer of the bundle wired the way
`composer require` wires one (AssetMapper, importmap, StimulusBundle's loader). It covers what
PHPUnit alone cannot: the token asked for at the click, the one submission the rest of the page
sees, the button that was clicked, a token of its own for every submission, the errors on the field,
and a form that is never held for good when reCAPTCHA cannot be loaded, does not answer or refuses.
Google is never contacted: the harness plays both the script the page loads and the endpoint the
tokens are verified with. See [tests/Browser/README.md](tests/Browser/README.md).

## License

[MIT](LICENSE)
