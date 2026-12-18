# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- The package skeleton: `FlexibleUxRecaptchaBundle`, registered under the `flexible_ux_recaptcha`
  alias, which loads `config/services.php`.
- An integration test that boots the bundle inside a minimal kernel, and a CI workflow running the
  suite on PHP 8.5 with Symfony 8.1 (lowest dependencies) and 8.2, and on PHP 8.6 with Symfony 8.2.
- The bundle configuration: `site_key`, `secret_key`, `score_threshold` (0.5), `enabled` (true),
  `host` (`www.google.com`; `www.recaptcha.net` where Google is not reachable), `timeout` (5
  seconds) and `http_client` (the id of the client the verification request is sent with). Nothing
  is required: the two keys default to the `RECAPTCHA3_KEY` and `RECAPTCHA3_SECRET` environment
  variables, which are only read once a token is verified, so the bundle loads in an application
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
