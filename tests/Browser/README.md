# Browser tests

End-to-end tests of the field in a real Chrome, driven by [Symfony Panther](https://github.com/symfony/panther)
against the harness application in `Harness/`: a consumer of the bundle with AssetMapper, its
importmap and StimulusBundle's loader wired the way `composer require` wires them, serving one
contact form whose behaviour comes from the query string (see `Harness/ContactController.php`).

```console
composer install
vendor/bin/bdi detect drivers            # downloads a chromedriver matching the installed Chrome into drivers/
php tests/Browser/Harness/build.php      # importmap:require of Stimulus into the harness (needs network)
vendor/bin/phpunit --testsuite browser
```

`vendor/bin/phpunit` alone runs the default suite (unit and integration) and leaves these out; CI
runs them in their own job. A failing test leaves a screenshot in `var/panther/screenshots/`.

Where `bdi` has no driver for the platform (Linux on ARM), install the Chromium and the chromedriver
of the distribution instead (`apk add chromium chromium-chromedriver` on Alpine): Panther finds a
`chromedriver` that is on the `PATH`. In a container, where Chrome cannot use its sandbox, run the
suite with `PANTHER_NO_SANDBOX=1`.

## Google is never asked anything

`Harness/FakeGoogle.php` plays both ends of Google:

- **In the browser**, the page loads `Harness/fake-google-api.js` in place of `api.js`. The harness
  swaps the origin of the URL the field builds for a path of its own (`templates/contact.html.twig`)
  and touches nothing else, so the controller loads it, waits for it and asks it for tokens exactly
  as it does with the real script. Its tokens name the action they were issued for and the score
  they are worth; the query string of the page makes it slow, silent or unwilling.
- **On the server**, the bundle posts those tokens to a mock HTTP client that answers as
  `siteverify` does, and like `siteverify` accepts a token once.

Chrome is also started with a proxy nothing listens on (`PANTHER_CHROME_ARGUMENTS` in
`phpunit.dist.xml`). It reaches the harness on `127.0.0.1`, which it never proxies, and no other
host: a page that asked Google for something would fail instead of getting it.

What follows from that: the suite proves that the controller, the form field and the verifier agree
with each other and with a `grecaptcha` that behaves as Google documents it. It does not prove
anything about Google's own script; in particular, that reCAPTCHA has to be loaded again after a
Turbo visit replaced the body is an assumption the suite encodes, not one it checks.
