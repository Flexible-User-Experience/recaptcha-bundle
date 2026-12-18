# FlexibleUxRecaptchaBundle

A Symfony bundle for [Google reCAPTCHA v3](https://developers.google.com/recaptcha/docs/v3): a hidden
form field, a validation constraint and a Stimulus controller wired with AssetMapper.

> **Work in progress.** There is no release yet. The configuration, the token verifier and the
> `Recaptcha3` constraint are in place; the form field and the front-end are still to come. See
> [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.5+
- Symfony 8.1+

## Testing

```console
composer install
vendor/bin/phpunit
```

## License

[MIT](LICENSE)
