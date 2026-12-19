# Migrating from karser/karser-recaptcha3-bundle

`flexible-ux/recaptcha-bundle` was written to take the place of
[`karser/karser-recaptcha3-bundle`](https://github.com/karser/KarserRecaptcha3Bundle) 0.3 in
applications on Symfony 8. The names an application touches were kept on purpose: the environment
variables, the configuration keys, the short names of the classes, the options of the field and the
variables of its view. Most of the migration is a matter of namespaces.

What follows was done, step by step, on an application that used karser's bundle with its recipe.

- [Before you start](#before-you-start)
- [Steps](#steps)
- [What stays the same](#what-stays-the-same)
- [What changes](#what-changes)
- [From karser's README to this bundle](#from-karsers-readme-to-this-bundle)
- [Checklist](#checklist)

## Before you start

karser's field renders its own `<script>` elements and asks nothing of the front-end. This bundle
ships a Stimulus controller instead, so the application needs:

- PHP 8.5+ and Symfony 8.1+;
- [AssetMapper](https://symfony.com/doc/current/frontend/asset_mapper.html) and
  [StimulusBundle](https://symfony.com/bundles/StimulusBundle/current/index.html) 3, with Stimulus
  started on the pages that have the form.

The keys do not change: a reCAPTCHA v3 key works with both bundles.

## Steps

The order matters in one place: move the configuration and the `.env` block **before** removing
karser's bundle, or Flex deletes them with it.

### 1. Install the bundle

```console
composer require flexible-ux/recaptcha-bundle
```

The two bundles live side by side until step 6. Flex registers the new one in `config/bundles.php`
and enables its controller in `assets/controllers.json`:

```json
"@flexible-ux/recaptcha-bundle": {
    "recaptcha3": {
        "enabled": true,
        "fetch": "lazy"
    }
}
```

### 2. Move the configuration

```console
git mv config/packages/karser_recaptcha3.yaml config/packages/flexible_ux_recaptcha.yaml
```

and rename the root key, wherever it appears in the file:

```diff
-karser_recaptcha3:
+flexible_ux_recaptcha:
     site_key: '%env(RECAPTCHA3_KEY)%'
     secret_key: '%env(RECAPTCHA3_SECRET)%'
     score_threshold: 0.6
     enabled: true

 when@dev:
-    karser_recaptcha3:
+    flexible_ux_recaptcha:
         enabled: false
```

Every key beneath it keeps its name and its meaning. If the recipe of this bundle already created
`config/packages/flexible_ux_recaptcha.yaml`, carry your values over to that file and delete
karser's.

### 3. Keep the block of `.env`

The variables keep their names, so `.env.local`, the secrets vault and the environment of the
servers stay as they are. Only rename the markers of the block in `.env`, so that Flex leaves it
alone when karser's bundle goes:

```diff
-###> karser/karser-recaptcha3-bundle ###
+###> flexible-ux/recaptcha-bundle ###
 RECAPTCHA3_KEY=
 RECAPTCHA3_SECRET=
-###< karser/karser-recaptcha3-bundle ###
+###< flexible-ux/recaptcha-bundle ###
```

If the recipe of this bundle already added a block of its own, keep one of the two.

### 4. Change the namespaces

| karser | this bundle |
|--------|-------------|
| `Karser\Recaptcha3Bundle\Form\Recaptcha3Type` | `FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type` |
| `Karser\Recaptcha3Bundle\Validator\Constraints\Recaptcha3` | `FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3` |

```console
grep -rl 'Karser\\Recaptcha3Bundle' src tests | xargs sed -i \
    -e 's/Karser\\Recaptcha3Bundle\\Form\\Recaptcha3Type/FlexibleUx\\RecaptchaBundle\\Form\\Type\\Recaptcha3Type/' \
    -e 's/Karser\\Recaptcha3Bundle\\Validator\\Constraints\\Recaptcha3/FlexibleUx\\RecaptchaBundle\\Validator\\Constraints\\Recaptcha3/'
```

A form like this one needs nothing else:

```php
$builder->add('recaptcha', Recaptcha3Type::class, [
    'action_name' => 'contact',
    'mapped' => false,
    'error_bubbling' => false,
    'constraints' => [
        new Recaptcha3(message: 'contact.recaptcha.invalid', messageMissingValue: 'contact.recaptcha.missing'),
    ],
]);
```

`mapped`, `error_bubbling` and, unless you set its messages, `constraints` are now the defaults of
the field and can go. Anything else that names `Karser\` is covered under
[What changes](#what-changes).

### 5. Update the templates

- Remove karser's theme from `twig.form_themes`, if the application lists it. The theme of this
  bundle is registered by the bundle.

  ```diff
   twig:
       form_themes:
           - 'bootstrap_5_layout.html.twig'
  -        - '@KarserRecaptcha3/Form/karser_recaptcha3_widget.html.twig'
  ```

- Rename the blocks an application theme overrides for every captcha field:

  | karser | this bundle |
  |--------|-------------|
  | `karser_recaptcha3_widget` | `flexible_ux_recaptcha3_widget` |
  | `karser_recaptcha3_row` | `flexible_ux_recaptcha3_row` |

  A block named after one field, such as `_contact_recaptcha_row`, keeps its name, and
  `form.vars.enabled`, `site_key`, `host`, `action_name`, `locale` and `script_nonce_csp` are still
  there.

- A widget block you overrode to print karser's two `<script>` elements has to go, not be renamed:
  the field renders no script any more.

### 6. Remove karser's bundle

```console
composer remove karser/karser-recaptcha3-bundle
```

Flex takes its line out of `config/bundles.php`. Had steps 2 and 3 been skipped, it would also have
deleted `config/packages/karser_recaptcha3.yaml`, changes of yours included, and the block of
`.env`.

karser's bundle 0.3 does not depend on `google/recaptcha`. If the `composer.json` of the application
still requires that package and nothing else uses its `ReCaptcha\` classes, remove it too.

### 7. Update the tests

The address of `api.js` is no longer in a `<script>` element; it is an attribute of the input:

```diff
-self::assertCount(1, $crawler->filter('script[src^="https://www.google.com/recaptcha/api.js?render="]'));
+self::assertCount(1, $crawler->filter('input[data-recaptcha3-src-value^="https://www.google.com/recaptcha/api.js?render="]'));
```

Tests that assert on the messages need the new ones, unless the form sets its own. See
[Testing your application](index.md#testing-your-application) for how to play Google in a functional
test.

### 8. Deploy

Nothing out of the ordinary: the production cache is cleared and `asset-map:compile` publishes the
controller with the rest of the assets.

## What stays the same

| | |
|-|-|
| Environment variables | `RECAPTCHA3_KEY`, `RECAPTCHA3_SECRET` |
| Configuration keys | `site_key`, `secret_key`, `score_threshold` (0.5), `host` (`www.google.com`), `enabled` (true) |
| Field options | `action_name` (`homepage`), `locale`, `script_nonce_csp`, `mapped` (false) |
| Constraint options | `message`, `messageMissingValue`, `groups`, `payload` |
| View variables | `site_key`, `host`, `enabled`, `action_name`, `locale`, `script_nonce_csp` |
| `enabled: false` | The field is a plain hidden input and any submission is accepted. |
| An empty token | Is refused, without asking Google, with `messageMissingValue`. |
| The address of the visitor | Sent to Google, from a service you can decorate. |

## What changes

### For the visitor

| | karser | this bundle |
|-|--------|-------------|
| When the token is fetched | When the page loads, and again every 100 seconds. | When the form is submitted: every submission has a token of its own, issued a moment before. |
| reCAPTCHA cannot be loaded | The form is sent with an empty field. | The same, after at most five seconds; an application may keep the form instead by cancelling `recaptcha3:error`. |
| Message of a refusal | `Your computer or network may be sending automated queries` | `We could not confirm that this form was sent by a person. Please try again.` |
| Message without a token | `The captcha value is missing` | `Google's spam protection could not be loaded. Please reload the page and try again.` |
| Language of the messages | English, unless the application translates them. | Catalan, English, French, German, Italian, Portuguese and Spanish, in the `validators` domain. |
| Where the errors show | On the form: a hidden field hands them up, unless `error_bubbling` is set to false and a row is written to render them. | On the field. Its row renders them. |
| Language of the badge | English, unless `locale` is set. | The language of the browser, unless `locale` is set. |

Translations of karser's two messages that the application keeps in its `validators` files no longer
match anything. Delete them, or keep your wording by overriding the new sentences (see
[Translations](index.md#translations)).

### In the page

| | karser | this bundle |
|-|--------|-------------|
| Markup | The hidden input, an inline `<script>` defining a callback and a `<script src=".../api.js?...&onload=...">`. | The hidden input, with `data-controller="recaptcha3"` and three `data-recaptcha3-*-value` attributes. |
| Content Security Policy | The inline script needs a nonce (`script_nonce_csp`) or `'unsafe-inline'`. | No inline script. `script_nonce_csp` is set on the `<script>` element the controller adds for `api.js`. |
| JavaScript needed | None of the application's. | Stimulus, through AssetMapper and StimulusBundle. |
| Submitting from JavaScript | Any way. | `form.requestSubmit()`. `form.submit()` fires no `submit` event, so no token is fetched. |

### On the server

| | karser | this bundle |
|-|--------|-------------|
| The action | Sent to Google with the token and never compared on the way back. | Compared: a token issued for another action is refused with `action-mismatch`. The action must be made of letters, digits, underscores and slashes. |
| The constraint of the field | None unless given in `constraints`: a field without it is not validated. | Added by the field. One given in `constraints` is used instead. |
| A threshold for one form | `setScoreThreshold()` on the `karser_recaptcha3.google.recaptcha` service, which changes it for the rest of the request. | The `scoreThreshold` option of the constraint, or the argument of `verify()`. |
| `{{ errorCodes }}` | English sentences, joined by `; `. | The codes themselves, joined by `, `. See [Error codes](index.md#error-codes). |
| `{{ value }}` | The token. | Not set. |
| Violation codes | `Recaptcha3::INVALID_FORMAT_ERROR` for both cases. | `Recaptcha3::INVALID_ERROR` and `Recaptcha3::MISSING_VALUE_ERROR`. |
| The score | `Recaptcha3Validator::getLastResponse()`, on a validator that keeps the last answer. | `RecaptchaVerifiedEvent`. The validator keeps nothing. See [Reading the score](index.md#reading-the-score). |
| The request to Google | cURL, or Symfony's HTTP client by aliasing `karser_recaptcha3.google.request_method`. | Symfony's HTTP client, with a `timeout` (5 seconds) and the `http_client` option to choose which. |
| Google out of reach | A refusal. | A refusal, with the `connection-failed` code. |
| The keys | `site_key` and `secret_key` are required. | They default to the two environment variables. |

### Classes and services

| karser | this bundle |
|--------|-------------|
| `Karser\Recaptcha3Bundle\KarserRecaptcha3Bundle` | `FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle` |
| `Karser\Recaptcha3Bundle\Form\Recaptcha3Type` | `FlexibleUx\RecaptchaBundle\Form\Type\Recaptcha3Type` |
| `Karser\Recaptcha3Bundle\Validator\Constraints\Recaptcha3` | `FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3` |
| `Karser\Recaptcha3Bundle\Validator\Constraints\Recaptcha3Validator` and its `getLastResponse()` | `FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent` |
| `Karser\Recaptcha3Bundle\Services\IpResolverInterface`, `karser_recaptcha3.ip_resolver` | `FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface`, `flexible_ux_recaptcha.ip_resolver` |
| `Karser\Recaptcha3Bundle\ReCaptcha\ReCaptcha`, `karser_recaptcha3.google.recaptcha` | `FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface`, `flexible_ux_recaptcha.verifier` |
| `Karser\Recaptcha3Bundle\ReCaptcha\Response` | `FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult` |
| `karser_recaptcha3.google.request_method.*` | The `http_client` option |

### Options that are gone

karser's field accepts `site_key` and `host` options and ignores them. Here they are not options:
passing one is an `UndefinedOptionsException`. Both are configuration (`site_key`, `host`).

## From karser's README to this bundle

**reCAPTCHA where Google is not reachable.** The same setting: `host: www.recaptcha.net`.

**The language of the captcha.** The same option: `'locale' => $request->getLocale()`. A locale with
a region, `pt_BR`, is sent to Google as `pt-BR`. The messages are translated by the bundle.

**Getting the score.** Instead of injecting the validator and calling `getLastResponse()` after the
form was handled:

```php
use FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

#[AsEventListener]
final class RecaptchaScoreListener
{
    public function __invoke(RecaptchaVerifiedEvent $event): void
    {
        $score = $event->result->score;
        // ...
    }
}
```

**The constraint in an API method.** The same, on a property of the object that is validated:
`#[Recaptcha3(action: 'signup')]`. Name the action the client asked the token for; without one, any
action is accepted, as with karser.

**Showing the errors of the answer.** `{{ errorCodes }}` is still a parameter of `message`. It now
holds codes such as `score-threshold-not-met`, not sentences.

**Functional and end-to-end tests.** The same setting, `enabled: false`, usually under `when@test`.
karser's README reads it from a variable, which works here too:
`enabled: '%env(bool:RECAPTCHA3_ENABLED)%'`.

**A threshold set from PHP.** Give it to the constraint, `new Recaptcha3(scoreThreshold: 0.7)`, or to
the verifier, `$verifier->verify($token, scoreThreshold: 0.7)`.

**The address of the visitor behind Cloudflare.** Decorate `flexible_ux_recaptcha.ip_resolver`
instead of `karser_recaptcha3.ip_resolver`. The method is the same, `resolveIp(): ?string`; only the
interface moved. See [The address of the visitor](index.md#the-address-of-the-visitor).

**Symfony's HTTP client.** It is the only transport; there is nothing to alias.

## Checklist

- [ ] `composer require flexible-ux/recaptcha-bundle`
- [ ] `config/packages/karser_recaptcha3.yaml` moved to `flexible_ux_recaptcha.yaml`, root key renamed
- [ ] Markers of the `.env` block renamed
- [ ] Namespaces of `Recaptcha3Type` and `Recaptcha3` changed
- [ ] karser's theme out of `twig.form_themes`; `karser_recaptcha3_*` blocks renamed
- [ ] `getLastResponse()`, `setScoreThreshold()` and decorators of `karser_recaptcha3.ip_resolver` replaced
- [ ] `site_key` and `host` options of the field removed
- [ ] Translations of karser's messages removed or moved to the new sentences
- [ ] `composer remove karser/karser-recaptcha3-bundle`
- [ ] Tests updated: the `data-recaptcha3-src-value` attribute, the new messages
- [ ] The form submitted in a browser on a domain of the key, with the network tab open: one request
      to `api.js`, a token in the field of the request that posts the form
