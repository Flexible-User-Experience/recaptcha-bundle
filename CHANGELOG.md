# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0] - 2026-12-19

### Added

- The package skeleton: `FlexibleUxRecaptchaBundle`, registered under the `flexible_ux_recaptcha`
  alias, which loads `config/services.php`.
- An integration test that boots the bundle inside a minimal kernel, and a CI workflow running the
  suite on PHP 8.5 with Symfony 8.1 (lowest dependencies) and 8.2, and on PHP 8.6 with Symfony 8.2.
- The bundle configuration: `site_key`, `secret_key`, `score_threshold` (0.5), `enabled` (true),
  `host` (`www.google.com`; `www.recaptcha.net` where Google is not reachable), `timeout` (5
  seconds) and `http_client` (the id of the client the verification request is sent with). Nothing
  is required: the two keys default to the `RECAPTCHA3_KEY` and `RECAPTCHA3_SECRET` environment
  variables. They are read where a form uses the field (the site key when it is built, the secret
  when it is validated), not when the container is compiled, so the bundle loads in an application
  that has not defined them yet.
- `RecaptchaVerifierInterface`, autowirable, and `SiteVerifyVerifier`, its implementation on
  Symfony's HTTP client. `verify()` returns an immutable `RecaptchaResult` (the verdict, the score,
  the action, the hostname, the challenge timestamp and the error codes) and never throws for a
  token that cannot be verified: Google out of reach, a server error or an answer that is not JSON
  are the `connection-failed`, `bad-response` and `invalid-json` error codes. The method is marked
  `#[\NoDiscard]`, so a verification whose result is ignored raises a warning.
- The verifier compares the token with what the caller expects, on top of what Google checks: the
  action it was issued for (`action-mismatch`) and the score (`score-threshold-not-met`), against
  the configured threshold or the one of the call.
- The `Recaptcha3` validation constraint, usable as an attribute, with the `message`,
  `messageMissingValue`, `action` and `scoreThreshold` options. An empty value is a violation of
  its own (`messageMissingValue`), raised without asking Google; the `{{ errorCodes }}` parameter of
  `message` holds the reasons of a refusal. With `enabled: false` the constraint accepts any value
  and no request is sent.
- `RecaptchaVerifiedEvent`, dispatched once per verification, accepted or not, with the result, the
  expected action and the threshold applied: where an application reads the score. The validator
  keeps no state between two validations.
- `IpResolverInterface` and the `flexible_ux_recaptcha.ip_resolver` service, which takes the
  address passed on to Google from the current request. Decorate it to read the address from
  elsewhere, or to return `null` and leave it out.
- `Recaptcha3Type`, a hidden form field that validates itself: unmapped, it carries a `Recaptcha3`
  constraint expecting the action it was issued for (the `action_name` option, `homepage` by
  default), so `->add('recaptcha', Recaptcha3Type::class, ['action_name' => 'contact'])` is all a
  form needs. A `Recaptcha3` constraint given in `constraints` is used instead, for its messages or
  its threshold, and expects the action of the field unless it names one. The other options are
  `locale` (the language of the badge), `script_nonce_csp`, `notice` and `notice_attr`.
- The errors of the field stay on the field (`error_bubbling` is off) and its row renders them,
  where Symfony renders nothing but the input of a hidden field. With `notice: true` the row also
  renders the sentence Google asks for where its badge is hidden, translated, with the links to
  its privacy policy and its terms.
- The `recaptcha3` Stimulus controller, served by AssetMapper from the bundle (`assets/` is
  registered as `@flexible-ux/recaptcha-bundle`, and the form theme is added to `twig.form_themes`,
  with no configuration). It loads reCAPTCHA when the field is on the page and asks for the token
  when the form is submitted, so a token is never stale nor used twice: the submission is held
  until the token is in, then issued again with the same submit button. If reCAPTCHA cannot be
  loaded or does not answer within five seconds the form is sent without a token, and the server
  answers with `messageMissingValue`. No inline script is rendered. The controller dispatches
  `recaptcha3:token` and `recaptcha3:error` (cancel the latter to keep the form from being sent).
- With `enabled: false` the field is a plain hidden input: no controller, no notice, no request to
  Google.
- Translations of the two messages of the constraint (`validators` domain) and of the notice
  (`FlexibleUxRecaptcha` domain) to Catalan, English, French, German, Italian, Portuguese and
  Spanish.
- Browser tests. `vendor/bin/phpunit --testsuite browser` drives a form with the field in a
  headless Chrome through Symfony Panther (new dev requirements `symfony/panther` and
  `dbrekelmans/bdi`) against `tests/Browser/Harness`, a kernel that consumes the bundle the way an
  application does: AssetMapper serving the working tree, `build.php` doing the `importmap:require`
  of Stimulus at the constraint of `assets/package.json`, StimulusBundle's loader and a
  `controllers.json` as Flex writes it. Google is never contacted: the harness serves a fake
  `api.js` in its place and verifies the tokens it issues behind a mock HTTP client, once each, and
  Chrome is started with a proxy that lets it reach nothing but the harness. The suite covers the
  token asked for at the click with the site key and the action of the field, the single
  submission the rest of the page sees, the submit button the server receives, a new token for
  every submission, a token sent twice, a score under the threshold, clicks while a token is on its
  way, the reload of reCAPTCHA once the body of its badge is replaced, and the form going without a
  token when reCAPTCHA cannot be loaded, does not answer in time or refuses - unless the
  application cancels `recaptcha3:error`. `vendor/bin/phpunit` alone still runs only the unit and
  integration suite (`defaultTestSuite="default"`).
- CI runs the browser suite in its own job on every push and pull request, uploading Panther's
  screenshots on failure.
- The Flex recipe, in `recipe/` in the layout of symfony/recipes-contrib: it registers the bundle,
  creates `config/packages/flexible_ux_recaptcha.yaml` (the two keys read from the environment, the
  threshold, and reCAPTCHA turned off under `when@dev` and `when@test`) and adds `RECAPTCHA3_KEY`
  and `RECAPTCHA3_SECRET`, empty, to `.env`. The variables keep the names
  `karser/karser-recaptcha3-bundle` gave them. With or without the recipe, Flex enables the
  `recaptcha3` controller in `assets/controllers.json` from `assets/package.json`.
- Documentation: the README, a full reference in `docs/index.md` (configuration, the field, the
  constraint and its error codes, the verifier, the event, the address passed on to Google, the
  controller and its events, the form theme, Content Security Policy, testing an application,
  troubleshooting) and `docs/migrating-from-karser.md`, the steps and the differences for an
  application that moves from `karser/karser-recaptcha3-bundle` 0.3.
- `docs/` and `recipe/` are left out of the package Composer downloads, like the tests.

[Unreleased]: https://github.com/Flexible-User-Experience/recaptcha-bundle/compare/v1.0.0...HEAD
[1.0.0]: https://github.com/Flexible-User-Experience/recaptcha-bundle/releases/tag/v1.0.0
