# FlexibleUxRecaptchaBundle

`flexible-ux/recaptcha-bundle` protects Symfony forms with
[Google reCAPTCHA v3](https://developers.google.com/recaptcha/docs/v3). It ships **`Recaptcha3Type`**,
a hidden form field that validates itself; the **`Recaptcha3`** constraint behind it; a verifier
service on Symfony's HTTP client; and a **Stimulus** controller, served by **AssetMapper**, that
fetches the token when the form is submitted.

- [How it works](#how-it-works)
- [Installation & setup](#installation--setup)
- [Configuration reference](#configuration-reference)
- [The form field](#the-form-field)
- [The constraint](#the-constraint)
- [The verifier](#the-verifier)
- [Reading the score](#reading-the-score)
- [The address of the visitor](#the-address-of-the-visitor)
- [In the browser](#in-the-browser)
- [Customising](#customising)
- [Content Security Policy](#content-security-policy)
- [Testing your application](#testing-your-application)
- [Troubleshooting](#troubleshooting)
- [Testing the bundle](#testing-the-bundle)

Moving from `karser/karser-recaptcha3-bundle`? See [migrating-from-karser.md](migrating-from-karser.md).

## How it works

reCAPTCHA v3 shows no challenge. The browser asks Google for a **token** naming an **action**
(`contact`, `signup`...), the server asks Google what it makes of that token, and Google answers with
a **score** from 0.0 (very likely a bot) to 1.0 (very likely a person). A token lives two minutes
and is good for one verification.

1. **Rendering.** `Recaptcha3Type` renders one element, with no `<script>`:

   ```html
   <input type="hidden" id="contact_recaptcha" name="contact[recaptcha]"
          data-controller="recaptcha3"
          data-recaptcha3-site-key-value="6Lc..."
          data-recaptcha3-action-value="contact"
          data-recaptcha3-src-value="https://www.google.com/recaptcha/api.js?render=6Lc...">
   ```

2. **In the browser.** The `recaptcha3` controller loads `api.js` as soon as the field is on the
   page. When the form is submitted it holds the submission, asks reCAPTCHA for a token for the
   action, writes it into the input and issues the submission again with the button that was
   clicked. If reCAPTCHA cannot be loaded, refuses or does not answer within five seconds, the form
   goes without a token.

3. **On the server.** The field carries a `Recaptcha3` constraint. Its validator hands the token to
   the verifier, which posts it to `https://www.google.com/recaptcha/api/siteverify` with the secret
   and the address of the visitor, then checks that the token was issued for the action of the field
   and that its score reaches the threshold. Anything else is an error on the field, which its row
   renders. An empty token is refused without asking Google.

| File | Role |
|------|------|
| `src/FlexibleUxRecaptchaBundle.php` | The configuration tree; registers `assets/` with AssetMapper as `@flexible-ux/recaptcha-bundle` and the form theme with Twig. |
| `src/Form/Type/Recaptcha3Type.php` | The field: a `HiddenType`, unmapped, that adds its own constraint. |
| `templates/form/recaptcha3_widget.html.twig` | The form theme: the `flexible_ux_recaptcha3_widget` and `flexible_ux_recaptcha3_row` blocks. |
| `assets/src/controller.js` | The `recaptcha3` Stimulus controller. |
| `src/Validator/Constraints/` | `Recaptcha3` and its validator. |
| `src/Verifier/` | `RecaptchaVerifierInterface`, `SiteVerifyVerifier` and `RecaptchaResult`. |
| `src/Event/RecaptchaVerifiedEvent.php` | Dispatched once per verification. |
| `src/IpResolver/` | `IpResolverInterface` and `RequestIpResolver`. |
| `translations/` | The two messages of the constraint and the notice, in seven languages. |

## Installation & setup

### 1. Get the keys

Register your site for **reCAPTCHA v3** (score based) in the
[reCAPTCHA admin console](https://www.google.com/recaptcha/admin) and add every domain the forms are
served from. You get a **site key**, which goes to the browser, and a **secret**, which never leaves
the server. A key of another type (the v2 checkbox, for instance) does not work with this bundle.

### 2. Install the bundle

```console
composer require flexible-ux/recaptcha-bundle
```

With [Symfony Flex](https://symfony.com/doc/current/setup/flex.html) this:

- registers `FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle` in `config/bundles.php`;
- enables the controller in `assets/controllers.json`, from the bundle's `assets/package.json`:

  ```json
  "@flexible-ux/recaptcha-bundle": {
      "recaptcha3": {
          "enabled": true,
          "fetch": "lazy"
      }
  }
  ```

- and, once the [recipe](../recipe/) is part of
  [symfony/recipes-contrib](https://github.com/symfony/recipes-contrib), creates
  `config/packages/flexible_ux_recaptcha.yaml` and adds the two variables to `.env`. Flex only
  applies a contrib recipe where the application allows it
  (`composer config extra.symfony.allow-contrib true`, or a yes when it asks).

`importmap.php` is not touched: the controller imports nothing but `@hotwired/stimulus`, which
StimulusBundle has already added. There is nothing to add to `twig.form_themes` nor to
`framework.asset_mapper.paths` either; the bundle prepends both.

Without Flex, or until the recipe is merged, do by hand what is missing from the list above. The
[README](../README.md#without-flex) has each step.

### 3. Set the keys

```dotenv
# .env
###> flexible-ux/recaptcha-bundle ###
# The site key and the secret of a reCAPTCHA v3 key: https://www.google.com/recaptcha/admin
RECAPTCHA3_KEY=
RECAPTCHA3_SECRET=
###< flexible-ux/recaptcha-bundle ###
```

Keep them empty in `.env`, which is committed, and set the real ones in `.env.local`, in the
[secrets vault](https://symfony.com/doc/current/configuration/secrets.html) or in the environment of
the server.

Both variables must be **defined** wherever a form with the field is used, including the
environments where reCAPTCHA is turned off: the site key is read when the form is built and the
secret when the field is validated. Empty is fine where reCAPTCHA is off.

### 4. Turn it off where no token can be had

A browser only gets a token on a domain registered for the key, so reCAPTCHA is usually turned off
while developing and running the tests. This is the file the recipe creates:

```yaml
# config/packages/flexible_ux_recaptcha.yaml
flexible_ux_recaptcha:
    site_key: '%env(RECAPTCHA3_KEY)%'
    secret_key: '%env(RECAPTCHA3_SECRET)%'
    score_threshold: 0.5

when@dev:
    flexible_ux_recaptcha:
        enabled: false

when@test:
    flexible_ux_recaptcha:
        enabled: false
```

With `enabled: false` the field is a plain `<input type="hidden">`: no controller, no notice, no
request to Google, and whatever is submitted is accepted.

## Configuration reference

```yaml
# config/packages/flexible_ux_recaptcha.yaml
flexible_ux_recaptcha:
    site_key: '%env(RECAPTCHA3_KEY)%'
    secret_key: '%env(RECAPTCHA3_SECRET)%'
    score_threshold: 0.5
    enabled: true
    host: www.google.com
    timeout: 5.0
    http_client: http_client
```

Those are the defaults; a key you leave out keeps its own.

| Key | Default | Purpose |
|-----|---------|---------|
| `site_key` | `'%env(RECAPTCHA3_KEY)%'` | The site key of the pair. It is public: the browser asks Google for tokens with it. |
| `secret_key` | `'%env(RECAPTCHA3_SECRET)%'` | The secret of the pair. It stays on the server, which sends it to Google with each token to verify. |
| `score_threshold` | `0.5` | Lowest score accepted, from `0.0` to `1.0`. A `Recaptcha3` constraint may set its own with `scoreThreshold`. |
| `enabled` | `true` | `false` where no token can be obtained: the field renders no controller, the constraint accepts any value and Google is never asked. |
| `host` | `www.google.com` | Host reCAPTCHA is loaded from and verified with, without a scheme or a path. Use `www.recaptcha.net` where `www.google.com` is not reachable. |
| `timeout` | `5.0` | Seconds the verification request may take, greater than zero. Past them the token counts as not verified (`connection-failed`). |
| `http_client` | `http_client` | Id of the service the verification request is sent with: any `Symfony\Contracts\HttpClient\HttpClientInterface`. |

The score Google gives is yours to interpret: start with `0.5`, look at the scores your real
traffic gets (see [Reading the score](#reading-the-score), or the reCAPTCHA admin console) and
adjust.

### A client of its own

The verification request goes out with the application's default HTTP client. Point `http_client`
to a [scoped client](https://symfony.com/doc/current/http_client.html#scoping-client) to give it
options of its own, such as an outgoing proxy:

```yaml
framework:
    http_client:
        scoped_clients:
            recaptcha.client:
                scope: 'https://www\.google\.com/recaptcha/'
                proxy: 'http://proxy.internal:3128'

flexible_ux_recaptcha:
    http_client: recaptcha.client
```

## The form field

```php
use FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;

final class ContactType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('email', EmailType::class)
            ->add('message', TextareaType::class)
            ->add('recaptcha', Recaptcha3Type::class, [
                'action_name' => 'contact',
            ]);
    }
}
```

```twig
{{ form_start(form) }}
    {{ form_row(form.email) }}
    {{ form_row(form.message) }}
    {{ form_row(form.recaptcha) }}
    <button type="submit">Send</button>
{{ form_end(form) }}
```

The controller of the page stays as it is. The field is not mapped, so `$form->getData()` holds the
email and the message and nothing else, and `$form->isValid()` is false when the token is refused.

Render the field with `form_row()`, or let `form_end()` or `form_rest()` do it. `form_widget()`
alone renders the input without its errors.

### Options

| Option | Type | Default | Purpose |
|--------|------|---------|---------|
| `action_name` | `string` | `'homepage'` | What the visitor is doing. The token is issued for it and must come back with it, and Google breaks its statistics down by it. Letters, digits, underscores and slashes only; anything else is an `InvalidOptionsException` when the form is built. |
| `locale` | `string` or `null` | `null` | Language of the reCAPTCHA badge, sent to Google as `hl`. `pt_BR` is sent as `pt-BR`. Google picks the language of the browser when null. |
| `script_nonce_csp` | `string` or `null` | `null` | Nonce set on the `<script>` element the controller adds to load reCAPTCHA. See [Content Security Policy](#content-security-policy). |
| `notice` | `bool` | `false` | Render, after the input, the sentence Google asks for where its badge is hidden. See [The badge and the notice](#the-badge-and-the-notice). |
| `notice_attr` | `array` | `['class' => 'recaptcha-notice']` | HTML attributes of the `<p>` of the notice. |
| `constraints` | `Constraint[]` | a `Recaptcha3` | See below. |
| `mapped` | `bool` | `false` | The token is no data of the application. |
| `error_bubbling` | `bool` | `false` | The errors stay on the field, where its row renders them. A hidden field hands them to the form otherwise. |

The field adds a `Recaptcha3` constraint expecting `action_name`, unless `constraints` already holds
one. Give your own to change the messages or the threshold of one form:

```php
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;

$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'locale' => 'ca',
    'notice' => true,
    'notice_attr' => ['class' => 'text-xs text-gray-500'],
    'constraints' => [
        new Recaptcha3(
            message: 'contact.recaptcha.invalid',
            messageMissingValue: 'contact.recaptcha.missing',
            scoreThreshold: 0.8,
        ),
    ],
]);
```

A `Recaptcha3` given without an `action` expects the action of the field, so the two cannot drift
apart. Name another action in the constraint only if you mean it.

### What is rendered

The value of the input is always rendered empty. The token of a refused submission is spent, so the
controller asks for a new one when the form is submitted again.

The row is the input, then the notice if asked for, then the errors of the field:

```html
<input type="hidden" id="contact_recaptcha" name="contact[recaptcha]" data-controller="recaptcha3" ...>
<p class="recaptcha-notice">This site is protected by reCAPTCHA and the Google
    <a href="https://policies.google.com/privacy">Privacy Policy</a> and
    <a href="https://policies.google.com/terms">Terms of Service</a> apply.</p>
<ul><li>We could not confirm that this form was sent by a person. Please try again.</li></ul>
```

The errors are rendered by the `form_errors` block of your form theme, so they look like those of
any other field.

These variables are available to a form theme, as `form.vars.<name>` from outside the blocks of the
field: `site_key`, `host`, `enabled`, `action_name`, `locale`, `script_nonce_csp`, `notice`,
`notice_attr` and `api_url` (the address of `api.js`, with the site key and the language).

### Several fields

A page may hold several forms with the field, each with its own action. They share one copy of
`api.js`, loaded with the address, and so the language and the nonce, of the first field that
connects.

## The constraint

`FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3` is what verifies the token. The field
adds it for you; on its own it goes on any property or getter that holds a token:

```php
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use Symfony\Component\Validator\Constraints as Assert;

final class SignupRequest
{
    #[Assert\NotBlank]
    #[Assert\Email]
    public ?string $email = null;

    #[Recaptcha3(action: 'signup')]
    public ?string $captcha = null;
}
```

| Option | Default | Purpose |
|--------|---------|---------|
| `message` | `We could not confirm that this form was sent by a person. Please try again.` | Shown when the token is refused. Its `{{ errorCodes }}` parameter holds the reasons, separated by commas. |
| `messageMissingValue` | `Google's spam protection could not be loaded. Please reload the page and try again.` | Shown when there is no token at all. |
| `action` | `null` | The action the token must have been issued for. Null accepts any, except in a `Recaptcha3Type`, where null means the action of the field. |
| `scoreThreshold` | `null` | Lowest score accepted, from `0.0` to `1.0`. Null applies `score_threshold`. |
| `groups`, `payload` | | As in every constraint. |

Unlike most constraints it does **not** accept an empty value. No token means the browser never got
one, which is also what a bot posting the form directly looks like, so there is no need for a
`NotBlank` next to it. That case has a message of its own because the two call for different words:
the visitor of the first did nothing wrong and can try again, most often after allowing the script
their browser blocked.

The two violations carry the codes `Recaptcha3::INVALID_ERROR` and
`Recaptcha3::MISSING_VALUE_ERROR`.

### Error codes

`{{ errorCodes }}` in `message`, and `RecaptchaResult::$errorCodes`, hold these codes. The first six
are Google's; the bundle adds the others, each a constant of `RecaptchaResult`.

| Code | Meaning |
|------|---------|
| `missing-input-secret`, `invalid-input-secret` | `RECAPTCHA3_SECRET` is empty or is not the secret of a key. |
| `missing-input-response`, `invalid-input-response` | The token is empty, malformed or not one of Google's. |
| `bad-request` | Google could not read the request. |
| `timeout-or-duplicate` | The token is older than two minutes or was already verified. |
| `action-mismatch` | The token was issued for another action than the expected one. |
| `score-threshold-not-met` | The score is under the threshold. |
| `connection-failed` | Google could not be reached, or did not answer within `timeout`. |
| `bad-response` | Google answered with something else than a 200. |
| `invalid-json` | The answer was not the JSON document expected. |
| `unknown-error` | Google refused the token without saying why. |

The codes are for you, not for the visitor: log them (see [Reading the score](#reading-the-score))
rather than putting `{{ errorCodes }}` in a message people read.

## The verifier

`FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface` is autowirable, for code that
verifies a token outside a form or the validator:

```php
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class VoteController
{
    #[Route('/api/vote', methods: ['POST'])]
    public function vote(Request $request, RecaptchaVerifierInterface $verifier): JsonResponse
    {
        $result = $verifier->verify(
            $request->getPayload()->getString('token'),
            expectedAction: 'vote',
            scoreThreshold: 0.7,
            remoteIp: $request->getClientIp(),
        );

        if (!$result->success) {
            return new JsonResponse(['errors' => $result->errorCodes, 'score' => $result->score], 403);
        }

        return new JsonResponse(['score' => $result->score]);
    }
}
```

`verify(string $token, ?string $expectedAction = null, ?float $scoreThreshold = null, ?string $remoteIp = null)`
returns a `RecaptchaResult`, an immutable object:

| Property | Type | |
|----------|------|-|
| `success` | `bool` | The verdict: Google recognised the token **and** it met the expected action and the threshold. |
| `score` | `?float` | From `0.0` to `1.0`. Null when Google gave none. |
| `action` | `?string` | The action the token was issued for. |
| `hostname` | `?string` | The site the token was issued on. |
| `challengeTimestamp` | `?\DateTimeImmutable` | When the token was issued. |
| `errorCodes` | `list<string>` | Why not, when `success` is false. See [Error codes](#error-codes). |

Three things to know:

- **It never throws for a token that cannot be verified.** Google out of reach, a server error and
  an answer that is not JSON are results with `success` false and the `connection-failed`,
  `bad-response` or `invalid-json` code. A form refuses the submission; it does not answer with an
  error page.
- **Its result must be used.** The method is marked `#[\NoDiscard]`: calling it without reading what
  it returns raises a warning, because a verification nobody looks at protects nothing.
- **`enabled: false` does not reach it.** That setting acts on the field and on the constraint. The
  verifier always asks Google.

The service is `flexible_ux_recaptcha.verifier`, a `SiteVerifyVerifier`. The validator uses that
service, so a decorator of it is also what forms are validated with:

```php
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

#[AsDecorator('flexible_ux_recaptcha.verifier')]
final class OfficeVerifier implements RecaptchaVerifierInterface
{
    public function __construct(
        #[AutowireDecorated]
        private readonly RecaptchaVerifierInterface $inner,
    ) {
    }

    #[\NoDiscard]
    public function verify(string $token, ?string $expectedAction = null, ?float $scoreThreshold = null, ?string $remoteIp = null): RecaptchaResult
    {
        // The office network goes through, whatever Google makes of it.
        if ('198.51.100.20' === $remoteIp) {
            return new RecaptchaResult(true, action: $expectedAction);
        }

        return $this->inner->verify($token, $expectedAction, $scoreThreshold, $remoteIp);
    }
}
```

## Reading the score

The validator keeps nothing between two validations. What Google said about a token is published by
the verifier as a `FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent`, once per verification,
accepted or not:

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

| Property | Type | |
|----------|------|-|
| `result` | `RecaptchaResult` | The verdict and what Google said. |
| `expectedAction` | `?string` | The action the token had to be issued for, if any. |
| `scoreThreshold` | `float` | The threshold the score was compared with. |

The event is the place to log scores while you settle on a threshold, to count refusals, or to act
on a score beyond accepting or refusing, such as holding a message for moderation. It is not
dispatched when there was nothing to verify: a submission without a token, or `enabled: false`.

## The address of the visitor

Google accepts the address of the visitor with each token. The validator takes it from the
`flexible_ux_recaptcha.ip_resolver` service, which returns `Request::getClientIp()`, so the
[trusted proxies](https://symfony.com/doc/current/deployment/proxies.html) of the application are
honoured.

Decorate the service to read the address from elsewhere, such as the header a CDN sets:

```php
use FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;
use Symfony\Component\HttpFoundation\RequestStack;

#[AsDecorator('flexible_ux_recaptcha.ip_resolver')]
final class CloudflareIpResolver implements IpResolverInterface
{
    public function __construct(
        #[AutowireDecorated]
        private readonly IpResolverInterface $inner,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function resolveIp(): ?string
    {
        return $this->requestStack->getCurrentRequest()?->headers->get('CF-Connecting-IP')
            ?? $this->inner->resolveIp();
    }
}
```

Return `null` to keep the address from Google: it is then left out of the request.

## In the browser

The controller lives in `assets/src/controller.js` and is served as it is: there is no build step.
It is registered as `recaptcha3` and bound to the hidden input.

**When the field connects** it adds one `<script async src="https://www.google.com/recaptcha/api.js?render=...">`
to the `<head>`. Loading ahead of the submission makes the token a matter of milliseconds, and
reCAPTCHA scores a visitor better the longer it has seen them on the page. If the application
already loads reCAPTCHA by itself, that copy is used and nothing is added.

**When the form is submitted** the controller, listening in the capture phase so that it runs ahead
of every other listener:

1. cancels the submission and keeps the other listeners from seeing it;
2. calls `grecaptcha.execute(siteKey, { action })`, with a time limit;
3. writes the token into the input and dispatches `recaptcha3:token`, or empties the input and
   dispatches `recaptcha3:error`;
4. issues the submission again with `form.requestSubmit(submitter)`, so the name and the value of
   the button that was clicked are sent as usual.

The rest of the page, Turbo included, sees one submission: the one that carries the token. A second
click while the token is on its way is ignored.

Symfony's `csrf-protection` controller, which prepares its token when a form is submitted, works
next to it as before: it listens from the document, so it sees the submission ahead of the field.

Submit the form from your own JavaScript with `form.requestSubmit()`. `form.submit()` fires no
`submit` event, so the form would go without a token.

### Values

| Value | Attribute | |
|-------|-----------|-|
| `siteKey` | `data-recaptcha3-site-key-value` | Set by the field. |
| `action` | `data-recaptcha3-action-value` | Set by the field, from `action_name`. |
| `src` | `data-recaptcha3-src-value` | Set by the field: the address of `api.js`. |
| `nonce` | `data-recaptcha3-nonce-value` | Set by the field, from `script_nonce_csp`. |
| `timeout` | `data-recaptcha3-timeout-value` | Milliseconds a submission waits for its token before going on without one. `5000` by default. |

Only the last is meant to be changed, through the `attr` option:

```php
$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'attr' => ['data-recaptcha3-timeout-value' => 8000],
]);
```

### Events

Both are dispatched on the input and bubble, so they can be listened to on the form or on the
document.

| Event | `event.detail` | |
|-------|----------------|-|
| `recaptcha3:token` | `{ token, action }` | The token is in the input; the form is about to be sent. |
| `recaptcha3:error` | `{ error }` | No token could be had: reCAPTCHA did not load, refused, or did not answer in time. The form is about to be sent without one. **Cancelable.** |

By default a form that got no token is sent anyway, and the server answers with
`messageMissingValue`: the visitor always gets an answer. Cancel `recaptcha3:error` to keep the form
on the page and say so yourself:

```js
document.addEventListener('recaptcha3:error', (event) => {
    event.preventDefault();
    console.warn(event.detail.error);
    document.querySelector('#contact-status').textContent = 'The anti-spam check could not be loaded. Please try again.';
});
```

### Turbo

Turbo Drive swaps the `<body>` on each visit. reCAPTCHA appends its badge, and with it the frame it
talks to Google through, to the body it was loaded in. When a later page has the field and that
badge is gone, the controller removes its script, forgets the old `grecaptcha` and loads `api.js`
again.

### Without JavaScript

The form is sent without a token and is refused with `messageMissingValue`. reCAPTCHA v3 cannot vouch
for a visitor it has not seen.

## Customising

### The form theme

The bundle adds `@FlexibleUxRecaptcha/form/recaptcha3_widget.html.twig` to `twig.form_themes`. It
defines two blocks:

- `flexible_ux_recaptcha3_widget`: the hidden input, with the attributes of the controller when
  reCAPTCHA is on. A `data-controller` you set through `attr` is kept next to `recaptcha3`.
- `flexible_ux_recaptcha3_row`: the widget, the notice and the errors.

Override either from a theme of your own, which comes after the bundle's and so wins:

```twig
{# templates/form/recaptcha.html.twig, listed under twig.form_themes #}
{% block flexible_ux_recaptcha3_row %}
    <div class="recaptcha">
        {{ form_widget(form) }}
        {{ form_errors(form) }}
        {% if enabled %}
            <small>Protected by reCAPTCHA.</small>
        {% endif %}
    </div>
{% endblock %}
```

or for one field of one form, by its name:

```twig
{% form_theme form _self %}

{% block _contact_recaptcha_row %}
    {{ form_widget(form) }}
    {% if form.vars.enabled %}
        <p class="text-xs">{{ 'contact.recaptcha_notice'|trans }}</p>
        {{ form_errors(form) }}
    {% endif %}
{% endblock %}
```

### The badge and the notice

reCAPTCHA v3 pins a badge to the bottom right corner of every page it is loaded on. Google lets you
hide it as long as the form says, in view, that reCAPTCHA protects it (see its
[FAQ](https://developers.google.com/recaptcha/docs/faq)):

```css
.grecaptcha-badge { visibility: hidden; }
```

`'notice' => true` renders that sentence after the input, in the language of the request, with the
links to Google's privacy policy and terms. It is a `<p class="recaptcha-notice">`; change its
attributes with `notice_attr`. The notice is not rendered with `enabled: false`, where there is
nothing to give notice of.

### Translations

The two messages of the constraint are translated in the `validators` domain and the notice in the
`FlexibleUxRecaptcha` domain, to Catalan (`ca`), English (`en`), French (`fr`), German (`de`),
Italian (`it`), Portuguese (`pt`) and Spanish (`es`).

To word a message differently, either give the constraint keys of your own (`message`,
`messageMissingValue`) and translate those, or override the bundle's translation, whose key is the
English sentence:

```yaml
# translations/validators.en.yaml
'We could not confirm that this form was sent by a person. Please try again.': 'That looked automated to us. Please try again.'
```

The notice is the `notice` key of the `FlexibleUxRecaptcha` domain and takes the `%privacy_url%` and
`%terms_url%` parameters:

```yaml
# translations/FlexibleUxRecaptcha.nl.yaml
notice: 'Deze site wordt beschermd door reCAPTCHA en het <a href="%privacy_url%">Privacybeleid</a> en de <a href="%terms_url%">Servicevoorwaarden</a> van Google zijn van toepassing.'
```

## Content Security Policy

The field renders no inline script and no inline style, so the page needs neither a nonce nor
`'unsafe-inline'` for it. What reCAPTCHA itself needs is Google's to say: its
[FAQ](https://developers.google.com/recaptcha/docs/faq) lists the sources to allow in `script-src`
and `frame-src`, or a nonce.

With a nonce-based policy, pass the nonce of the response to the field. The controller sets it on the
`<script>` element it adds:

```php
$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'script_nonce_csp' => $nonce,
]);
```

With `host: www.recaptcha.net`, allow that host instead of `www.google.com`.

## Testing your application

With `enabled: false` under `when@test`, as the recipe sets it, the functional tests of a form
submit it as they would without the field.

To test what your application does when Google refuses, keep reCAPTCHA on in the `test` environment
and give it a client that plays Google:

```yaml
# config/packages/flexible_ux_recaptcha.yaml
when@test:
    flexible_ux_recaptcha:
        enabled: true
        http_client: recaptcha.mock_client
```

```yaml
# config/services.yaml
when@test:
    services:
        recaptcha.mock_client:
            class: Symfony\Component\HttpClient\MockHttpClient
            public: true
```

```php
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class ContactTest extends WebTestCase
{
    public function testAMessageGoogleScoresLowIsRefused(): void
    {
        $client = static::createClient();
        // The same container, and with it the same mock client, for the two requests below.
        $client->disableReboot();
        static::getContainer()->get('recaptcha.mock_client')->setResponseFactory(
            new JsonMockResponse(['success' => true, 'score' => 0.1, 'action' => 'contact']),
        );

        $client->request('GET', '/contact');
        $client->submitForm('Send', [
            'contact[email]' => 'ada@example.com',
            'contact[message]' => 'Hello',
            'contact[recaptcha]' => 'a-token',
        ]);

        self::assertSelectorTextContains('form', 'We could not confirm that this form was sent by a person.');
    }

    public function testAMessageWithoutATokenIsRefusedWithoutAskingGoogle(): void
    {
        $client = static::createClient();
        $client->request('GET', '/contact');
        $client->submitForm('Send', ['contact[email]' => 'ada@example.com', 'contact[message]' => 'Hello']);

        self::assertSelectorTextContains('form', 'spam protection could not be loaded');
        self::assertSame(0, static::getContainer()->get('recaptcha.mock_client')->getRequestsCount());
    }

    public function testTheFieldIsBoundToTheController(): void
    {
        $crawler = static::createClient()->request('GET', '/contact');

        self::assertCount(1, $crawler->filter('input[name="contact[recaptcha]"][data-controller="recaptcha3"]'));
        self::assertCount(1, $crawler->filter('input[data-recaptcha3-src-value^="https://www.google.com/recaptcha/api.js?render="]'));
    }
}
```

A test like these never leaves the machine. A `MockHttpClient` does not call Google: one that was
given no answer returns an empty response, which the verifier reads as `invalid-json`, and the
submission is refused.

In a browser test (Panther, Playwright) the page would load the real `api.js`. Either turn reCAPTCHA
off there, or serve a stand-in for `api.js` from the test server and hand its address to the row,
`{{ form_row(form.recaptcha, {api_url: '/fake-google/api.js'}) }}`, as the bundle's own suite does;
see [`tests/Browser`](../tests/Browser/README.md).

## Troubleshooting

**`Environment variable not found: "RECAPTCHA3_KEY"` (or `"RECAPTCHA3_SECRET"`).** The two variables
must be defined in every environment a form with the field is used in, even with `enabled: false`.
Add them, empty, to `.env`; see [Set the keys](#3-set-the-keys).

**Every submission is refused with "Google's spam protection could not be loaded".** The form
arrived without a token. In the browser, check that:

- the input has `data-controller="recaptcha3"`. If not, `enabled` is false in that environment;
- `assets/controllers.json` enables `recaptcha3` under `@flexible-ux/recaptcha-bundle`, and the page
  starts Stimulus (`import './stimulus_bootstrap.js'` in `assets/app.js`, as the recipe of
  StimulusBundle sets it up; `./bootstrap.js` in older applications);
- `api.js` loads: `RECAPTCHA3_KEY` is not empty, and neither a Content Security Policy nor a content
  blocker is in its way (the console shows both);
- the console shows no error from reCAPTCHA about the key: it must be a v3 key and list the domain
  of the page;
- the form is submitted by a button or with `requestSubmit()`, not with `form.submit()`.

**Every submission is refused with "We could not confirm that this form was sent by a person".**
Google answered, and the answer was no. Log the error codes with a listener of
`RecaptchaVerifiedEvent`:

- `invalid-input-secret`: `RECAPTCHA3_SECRET` is not the secret of the key the page uses;
- `action-mismatch`: the constraint names another action than the field, or the token comes from
  another form;
- `score-threshold-not-met`: lower `score_threshold`, or the `scoreThreshold` of that form. A site
  with little traffic gets cautious scores at first;
- `timeout-or-duplicate`: the same token was verified twice, by two constraints on the same value or
  by your own call to the verifier after the form validated it;
- `connection-failed`: the server cannot reach `https://www.google.com` within `timeout`. Check the
  firewall, set a proxy (see [A client of its own](#a-client-of-its-own)) or use
  `host: www.recaptcha.net`.

**The error is not shown.** The field was rendered with `form_widget()`. Use `form_row()`, or add
`form_errors(form.recaptcha)`.

**The badge covers something.** Hide it and turn the notice on; see
[The badge and the notice](#the-badge-and-the-notice).

**It works in production and not on a staging domain.** A key only issues tokens on the domains it
lists. Add the domain to the key, or give that environment a key of its own.

## Testing the bundle

```console
composer install
vendor/bin/phpunit                        # unit and integration tests
vendor/bin/bdi detect drivers             # once: a chromedriver matching your Chrome, into drivers/
php tests/Browser/Harness/build.php       # once: Stimulus into the harness importmap (needs network)
vendor/bin/phpunit --testsuite browser    # the field in a headless Chrome, through Symfony Panther
```

Neither suite contacts Google. The unit and integration tests verify tokens against a mock HTTP
client; the browser tests run against a harness application that plays both `api.js` and
`siteverify`, in a Chrome that can reach nothing but that harness. See
[`tests/Browser/README.md`](../tests/Browser/README.md).
