<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser;

use FlexibleUx\RecaptchaBundle\Tests\Browser\Harness\HarnessKernel;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\PantherTestCase;

/**
 * Base of the browser tests: starts PHP's built-in server on the harness (see `README.md`)
 * once per class, opens the contact form with what the test asks of it as query parameters
 * and waits for the field's controller to be connected.
 */
abstract class BrowserTestCase extends PantherTestCase
{
    protected const string ORIGIN = 'http://127.0.0.1:9877';

    public static function setUpBeforeClass(): void
    {
        // The kernel Panther boots in this process runs with debug off, so a container compiled
        // by an earlier run would be reused whatever changed in the bundle since. The web
        // server runs its own, in debug mode, which rebuilds itself.
        (new Filesystem())->remove(__DIR__.'/Harness/project/var/cache/test');
    }

    /**
     * Panther boots a kernel alongside the web server (for `static::getContainer()`); the
     * harness kernel is the one to boot, with the environment the phpunit configuration sets.
     */
    protected static function getKernelClass(): string
    {
        return HarnessKernel::class;
    }

    protected static function createHarnessClient(): Client
    {
        return static::createPantherClient([
            'webServerDir' => __DIR__.'/Harness/project/public',
            'router' => __DIR__.'/Harness/router.php',
            'hostname' => '127.0.0.1',
            'port' => 9877,
        ]);
    }

    /**
     * @param array<string, string|int> $query what the test asks of the page (see ContactController)
     */
    protected function openContactForm(array $query = []): Client
    {
        $client = static::createHarnessClient();
        $client->request('GET', '/'.([] === $query ? '' : '?'.http_build_query($query)));
        // The log of the test before, which the tab kept.
        $client->executeScript('sessionStorage.clear();');
        $this->waitForTheController($client);

        return $client;
    }

    /**
     * The controller is fetched lazily: a click before it is connected would send the form
     * as a browser without JavaScript does.
     */
    protected function waitForTheController(Client $client): void
    {
        $client->wait(10, 50)->until(static fn (): bool => true === $client->executeScript(<<<'JS'
            const field = document.querySelector('[data-controller~="recaptcha3"]');

            return null !== field && null != window.__harness?.app.getControllerForElementAndIdentifier(field, 'recaptcha3');
            JS));
    }

    /**
     * Waits for the page the server answers a submission with: `sent` or `refused`.
     */
    protected function waitForTheAnswer(Client $client, string $outcome): void
    {
        $client->waitFor(\sprintf('body[data-outcome="%s"]', $outcome), 10);

        if ('refused' === $outcome) {
            $this->waitForTheController($client);
        }
    }

    /**
     * What happened in the tab since the form was opened, submissions included: the calls to
     * `grecaptcha.execute`, the events of the controller and the submissions the rest of the
     * page saw (see Harness/project/assets/app.js). The driver hands the keys of an entry over
     * in alphabetical order: compare entries with assertEquals.
     *
     * @return list<array<string, mixed>>
     */
    protected function log(Client $client, ?string $event = null): array
    {
        $entries = $client->executeScript("return JSON.parse(sessionStorage.getItem('harness.log') ?? '[]');");

        return array_values(array_filter($entries, static fn (array $entry): bool => null === $event || $event === $entry['event']));
    }

    /**
     * The text of the first element matching the selector, null when there is none.
     */
    protected function text(Client $client, string $selector): ?string
    {
        return $client->executeScript('return document.querySelector(arguments[0])?.textContent.trim() ?? null;', [$selector]);
    }

    protected function attribute(Client $client, string $selector, string $name): ?string
    {
        return $client->executeScript('return document.querySelector(arguments[0])?.getAttribute(arguments[1]) ?? null;', [$selector, $name]);
    }
}
