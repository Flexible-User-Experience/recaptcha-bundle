# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- The package skeleton: `FlexibleUxRecaptchaBundle`, registered under the `flexible_ux_recaptcha`
  alias, which loads `config/services.php`. It declares no service yet.
- An integration test that boots the bundle inside a minimal kernel, and a CI workflow running the
  suite on PHP 8.5 with Symfony 8.1 (lowest dependencies) and 8.2, and on PHP 8.6 with Symfony 8.2.
