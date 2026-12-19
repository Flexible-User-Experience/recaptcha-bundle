# FlexibleUxRecaptchaBundle

A Symfony bundle for [Google reCAPTCHA v3](https://developers.google.com/recaptcha/docs/v3):
**`Recaptcha3Type`**, a hidden form field that validates itself, the `Recaptcha3` constraint behind
it and a [Stimulus](https://symfony.com/bundles/StimulusBundle/current/index.html) controller served
by [AssetMapper](https://symfony.com/doc/current/frontend/asset_mapper.html). No build step and no
inline script.

```php
$builder->add('recaptcha', Recaptcha3Type::class, ['action_name' => 'contact']);
```

That line is all a form needs:

- **A token for every submission.** The controller asks reCAPTCHA for the token when the form is
  submitted, not when the page loads. A token lives two minutes and is good for one verification,
  so it is never stale and never sent twice.
- **A form is never held for good.** If reCAPTCHA cannot be loaded or does not answer within five
  seconds, the form is sent without a token and the server answers with a message saying so.
- **The action is checked, not only the score.** A token issued for another form of the site is
  refused.
- **Errors where the visitor sees them.** They stay on the field and its row renders them, in
  Catalan, English, French, German, Italian, Portuguese or Spanish.
- **No inline script.** The field is an `<input type="hidden">` with `data-*` attributes; nothing in
  the page needs a nonce.
- **The score is yours.** Every verification is published as an event, and the verifier is a service
  you can call outside a form.
- **Off where no token can be had.** One setting turns the field into a plain hidden input that
  accepts anything, for development and tests.

Coming from `karser/karser-recaptcha3-bundle`? The environment variables, the configuration keys and
the names of the classes are the same on purpose: see [Migrating from
karser/karser-recaptcha3-bundle](docs/migrating-from-karser.md).

## Requirements

- PHP 8.5+
- Symfony 8.1+, with AssetMapper and [StimulusBundle](https://symfony.com/bundles/StimulusBundle/current/index.html) 3
- The site key and the secret of a reCAPTCHA v3 key, from the [reCAPTCHA admin console](https://www.google.com/recaptcha/admin)

## Installation

Make sure [Composer is installed](https://getcomposer.org/doc/00-intro.md) globally.

### With Symfony Flex

```console
composer require flexible-ux/recaptcha-bundle
```

Flex registers the bundle in `config/bundles.php` and enables the `recaptcha3` Stimulus controller in
`assets/controllers.json` (from the bundle's `assets/package.json`). The controller imports nothing
but `@hotwired/stimulus`, which StimulusBundle has already put in your `importmap.php`. The bundle
registers its assets with AssetMapper and its form theme with Twig by itself.

The bundle's recipe, kept in [`recipe/`](recipe/) in the layout
[symfony/recipes-contrib](https://github.com/symfony/recipes-contrib) expects, additionally creates
`config/packages/flexible_ux_recaptcha.yaml`, with reCAPTCHA turned off in the `dev` and `test`
environments, and adds the two variables to `.env`. Until it is part of recipes-contrib, Flex falls
back to its auto-generated recipe, which does neither: add them yourself, as shown under
[Configuration](#configuration).

### Without Flex

#### Step 1: Download the bundle

```console
composer require flexible-ux/recaptcha-bundle
```

#### Step 2: Enable the bundle

```php
// config/bundles.php
return [
    // ...
    FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle::class => ['all' => true],
];
```

#### Step 3: Enable the controller

```json
{
    "controllers": {
        "@flexible-ux/recaptcha-bundle": {
            "recaptcha3": {
                "enabled": true,
                "fetch": "lazy"
            }
        }
    },
    "entrypoints": []
}
```

That is `assets/controllers.json`. With `"fetch": "lazy"` the controller is downloaded only by the
pages that have the field.

## Configuration

Set the two keys of your site in the environment. Commit them empty and put the real ones in
`.env.local`, in the [secrets vault](https://symfony.com/doc/current/configuration/secrets.html) or
in the environment of the server:

```dotenv
###> flexible-ux/recaptcha-bundle ###
# The site key and the secret of a reCAPTCHA v3 key: https://www.google.com/recaptcha/admin
RECAPTCHA3_KEY=
RECAPTCHA3_SECRET=
###< flexible-ux/recaptcha-bundle ###
```

Both must be defined wherever a form with the field is used, even where reCAPTCHA is turned off;
empty is fine there.

Every setting has a default, so the configuration file is only needed to change one. This is the one
the recipe creates:

```yaml
# config/packages/flexible_ux_recaptcha.yaml
flexible_ux_recaptcha:
    # The two halves of a reCAPTCHA v3 key: the site key goes to the browser, the secret never does.
    site_key: '%env(RECAPTCHA3_KEY)%'
    secret_key: '%env(RECAPTCHA3_SECRET)%'

    # The lowest score a submission is accepted with, from 0.0 (a bot) to 1.0 (a person).
    score_threshold: 0.5

    # Where reCAPTCHA is loaded from and verified with; www.recaptcha.net where Google is not reachable.
    # host: www.google.com

    # Seconds to wait for Google's answer when a token is verified.
    # timeout: 5.0

# Google is not asked anything while developing or running the tests: the field is a plain hidden
# input and every submission is accepted.
when@dev:
    flexible_ux_recaptcha:
        enabled: false

when@test:
    flexible_ux_recaptcha:
        enabled: false
```

`php bin/console config:dump-reference flexible_ux_recaptcha` prints the full reference; the
[documentation](docs/index.md#configuration-reference) explains each key.

## Usage

Add the field to a form. It is not mapped, so the token never reaches your data, and it validates
itself:

```php
use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;

$builder
    ->add('email', EmailType::class)
    ->add('message', TextareaType::class)
    ->add('recaptcha', Recaptcha3Type::class, [
        'action_name' => 'contact',
    ]);
```

```twig
{{ form_row(form.recaptcha) }}
```

Nothing changes in the controller of the page: `$form->isValid()` is false when Google does not
vouch for the submission.

The field renders a hidden input bound to the `recaptcha3` Stimulus controller. The controller loads
reCAPTCHA as soon as the field is on the page, asks for a token when the form is submitted and lets
the submission go on, with the button that was clicked, once the token is in. On the server the token
is verified with Google and must come back for the `contact` action with a score of at least
`score_threshold`; otherwise the field carries the error, which its row renders.

### Options

| Option | Default | Purpose |
|--------|---------|---------|
| `action_name` | `'homepage'` | What the visitor is doing, as reCAPTCHA reports it in its console: letters, digits, underscores and slashes. The token is issued for it and must come back with it. |
| `locale` | `null` | Language of the reCAPTCHA badge, such as `'ca'` or `'pt_BR'`. Google picks the one of the browser when null. |
| `script_nonce_csp` | `null` | Nonce of the Content Security Policy of the page, set on the `<script>` element the controller adds to load reCAPTCHA. |
| `notice` | `false` | Render the sentence Google asks for where its badge is hidden. |
| `notice_attr` | `['class' => 'recaptcha-notice']` | HTML attributes of the paragraph of the notice. |
| `constraints` | a `Recaptcha3` for `action_name` | Give your own `Recaptcha3` to change its messages or its threshold; it expects the action of the field unless it names one. |

### The badge and the notice

Google lets you hide the badge it pins to the corner of the page, as long as the form says that
reCAPTCHA protects it (see its [FAQ](https://developers.google.com/recaptcha/docs/faq)). The `notice`
option renders that sentence, translated and with the links to Google's privacy policy and terms,
after the input:

```php
$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'notice' => true,
    'notice_attr' => ['class' => 'text-xs text-gray-500'],
]);
```

```css
/* As Google's FAQ gives it: with `visibility`, not with `display`. */
.grecaptcha-badge { visibility: hidden; }
```

### Messages and threshold of one form

```php
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;

$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'constraints' => [
        new Recaptcha3(
            message: 'contact.recaptcha.invalid',
            messageMissingValue: 'contact.recaptcha.missing',
            scoreThreshold: 0.8,
        ),
    ],
]);
```

`message` is shown when Google does not vouch for the submission, and its `{{ errorCodes }}`
parameter holds the reasons (`score-threshold-not-met`, `action-mismatch`, `timeout-or-duplicate`...).
`messageMissingValue` is shown when there was no token at all: reCAPTCHA was blocked or did not
answer in the browser, or the form was posted by something that is not one.

### Reading the score

Every verification, accepted or not, is published as a `RecaptchaVerifiedEvent`:

```php
use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class RecaptchaScoreListener
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(RecaptchaVerifiedEvent $event): void
    {
        $this->logger->info('reCAPTCHA verified a submission.', [
            'success' => $event->result->success,
            'score' => $event->result->score,
            'action' => $event->result->action,
            'errors' => $event->result->errorCodes,
        ]);
    }
}
```

### Outside a form

The constraint works on any property, and the verifier is autowirable:

```php
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;

public function vote(Request $request, RecaptchaVerifierInterface $verifier): JsonResponse
{
    $result = $verifier->verify(
        $request->getPayload()->getString('token'),
        expectedAction: 'vote',
        scoreThreshold: 0.7,
        remoteIp: $request->getClientIp(),
    );

    if (!$result->success) {
        return new JsonResponse(['errors' => $result->errorCodes], 403);
    }

    // ...
}
```

## Documentation

[docs/index.md](docs/index.md) is the full reference: the configuration, the field, the constraint
and its error codes, the verifier, the event, the address passed on to Google, what the controller
does in the browser and the events it dispatches, the form theme, Content Security Policy, how to
test an application that uses the field, and troubleshooting.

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

Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](LICENSE)
