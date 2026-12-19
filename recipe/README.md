# Flex recipe

This directory holds the Symfony Flex recipe for the bundle, in the layout the
[symfony/recipes-contrib](https://github.com/symfony/recipes-contrib) repository expects under
`flexible-ux/recaptcha-bundle/1.0/`:

| File | Purpose |
|------|---------|
| `manifest.json` | Registers `FlexibleUxRecaptchaBundle` for all environments, copies `config/` into the application and adds the `RECAPTCHA3_KEY` and `RECAPTCHA3_SECRET` variables, empty, to `.env`. |
| `config/packages/flexible_ux_recaptcha.yaml` | The two keys read from the environment, the score threshold, and reCAPTCHA turned off in the `dev` and `test` environments. |
| `post-install.txt` | What `composer require` prints once the recipe is applied. |

The two variables keep the names `karser/karser-recaptcha3-bundle` gave them, so an application that
moves from that bundle keeps its `.env.local`, its secrets and the environment of its servers as they
are.

Flex itself takes care of the front-end from the bundle's `assets/package.json`: the `recaptcha3`
controller lands in `assets/controllers.json`, with or without this recipe. The controller imports
nothing but `@hotwired/stimulus`, which StimulusBundle has already put in `importmap.php`.

## What it writes

Applied to a new Symfony 8.2 application (`composer require flexible-ux/recaptcha-bundle`), the
recipe and Flex change this, and `composer remove` takes all of it back:

- `config/bundles.php`: `FlexibleUx\RecaptchaBundle\FlexibleUxRecaptchaBundle::class => ['all' => true]`
- `config/packages/flexible_ux_recaptcha.yaml`: created
- `.env`: a `###> flexible-ux/recaptcha-bundle ###` block with the two variables
- `assets/controllers.json`: `"@flexible-ux/recaptcha-bundle": {"recaptcha3": {"enabled": true, "fetch": "lazy"}}`

## Submitting or updating it

1. Fork `symfony/recipes-contrib`, copy this directory, without this file, to
   `flexible-ux/recaptcha-bundle/1.0/` (the version directory is the lowest bundle version the recipe
   applies to).
2. Open a pull request; the recipes bot validates the manifest and builds a `flex/pull-<n>` branch
   you can test with
   `composer config extra.symfony.endpoint "https://api.github.com/repos/symfony/recipes-contrib/contents/index.json?ref=flex/pull-<n>"`
   in a sample application before it is merged. A contrib recipe is only applied where the
   application allows it: `composer config extra.symfony.allow-contrib true`, or a yes when Flex asks.
3. Until the recipe is merged, Flex falls back to its auto-generated recipe for packages of type
   `symfony-bundle`: the bundle class is still registered in `config/bundles.php` and the controller
   in `assets/controllers.json`; the configuration file, the two variables and the post-install
   notes are missing, and the README of the bundle says how to add the first two by hand.

Keep the two copies in sync: a change to the configuration reference belongs here first, then in
the pull request to recipes-contrib.
