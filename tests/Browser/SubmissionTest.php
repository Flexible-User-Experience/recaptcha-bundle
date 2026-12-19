<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser;

use Facebook\WebDriver\WebDriverBy;
use FlexibleUx\RecaptchaBundle\Tests\Browser\Harness\HarnessKernel;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;

/**
 * A form with the field, in an application wired as Flex wires one, with reCAPTCHA
 * answering: what the visitor's click turns into, on the page and on the server.
 */
final class SubmissionTest extends BrowserTestCase
{
    public function testTheFormIsSentWithATokenIssuedForTheActionOfTheField(): void
    {
        $client = $this->openContactForm();

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'sent');

        // The server verified the token: it reads the action and the score Google answered.
        self::assertSame('Sent by Ada', $this->text($client, '#sent'));
        self::assertSame('contact', $this->attribute($client, '#sent', 'data-action'));
        self::assertSame('0.9', $this->attribute($client, '#sent', 'data-score'));

        // The token was asked for at the click, for the site key and the action of the field,
        // and the rest of the page saw one submission: the one that carried it.
        $log = $this->log($client);
        self::assertSame(['execute', 'token', 'submit'], array_column($log, 'event'));
        self::assertEquals(['event' => 'execute', 'siteKey' => HarnessKernel::SITE_KEY, 'action' => 'contact'], $log[0]);
        self::assertSame('contact', $log[1]['action']);
        self::assertNotSame('', $log[1]['token']);
        self::assertSame($log[1]['token'], $log[2]['token']);
    }

    public function testATokenIssuedAtOnceIsSentToo(): void
    {
        // No task between the click and the token: the controller is still inside the submit
        // event it holds when the token is in, where a browser drops any other submission.
        $client = $this->openContactForm(['behaviour' => 'instant']);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'sent');

        self::assertSame(['execute', 'token', 'submit'], array_column($this->log($client), 'event'));
    }

    public function testTheServerSeesTheButtonThatWasClicked(): void
    {
        $client = $this->openContactForm();

        $client->getMouse()->clickTo('#draft');
        $this->waitForTheAnswer($client, 'sent');

        self::assertSame('draft', $this->attribute($client, '#sent', 'data-button'));
        self::assertSame(['draft'], array_column($this->log($client, 'submit'), 'button'));
    }

    public function testThePageAsksNothingOfAnyOtherHost(): void
    {
        $origins = <<<'JS'
            return [...new Set(performance.getEntriesByType('resource').map((entry) => new URL(entry.name).origin))];
            JS;
        $client = $this->openContactForm();
        $client->waitFor('.grecaptcha-badge', 10);

        // The script is the one of the field, on the origin the harness swapped Google's for.
        self::assertSame(
            ['/fake-google/recaptcha/api.js?render='.HarnessKernel::SITE_KEY],
            $client->executeScript('return [...document.querySelectorAll("head script[src*=recaptcha]")].map((script) => script.getAttribute("src"));'),
        );
        self::assertSame([self::ORIGIN], $client->executeScript($origins));

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'sent');

        self::assertSame([self::ORIGIN], $client->executeScript($origins));
    }

    public function testEverySubmissionCarriesATokenOfItsOwn(): void
    {
        // A name the server finds too short: the token is verified, and spent, and the form
        // comes back all the same.
        $client = $this->openContactForm(['name' => 'Al']);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        self::assertNotNull($this->text($client, '#name-row li'));
        self::assertNull($this->text($client, '#recaptcha-row li'));
        // The spent token is not on the page any more.
        self::assertSame('', $client->executeScript('return document.querySelector("#contact_recaptcha").value;'));

        $name = $client->findElement(WebDriverBy::cssSelector('#contact_name'));
        $name->clear();
        $name->sendKeys('Ada');
        $client->getMouse()->clickTo('#send');
        // Google verifies a token once: the form is accepted because this one is new.
        $this->waitForTheAnswer($client, 'sent');

        $tokens = array_column($this->log($client, 'submit'), 'token');
        self::assertCount(2, $tokens);
        self::assertNotSame($tokens[0], $tokens[1]);
        self::assertCount(2, $this->log($client, 'execute'));
    }

    public function testATokenSentASecondTimeIsRefused(): void
    {
        $client = $this->openContactForm();
        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'sent');
        $token = $this->log($client, 'token')[0]['token'];

        // What a script replaying a captured submission does.
        $answer = $client->executeAsyncScript(<<<'JS'
            const [token, done] = arguments;
            fetch('/', { method: 'POST', body: new URLSearchParams({ 'contact[name]': 'Ada', 'contact[recaptcha]': token }) })
                .then((response) => response.text())
                .then((html) => {
                    const page = new DOMParser().parseFromString(html, 'text/html');
                    done({ outcome: page.body.dataset.outcome, message: page.querySelector('#recaptcha-row li')?.textContent.trim() ?? null });
                }, (failure) => done({ outcome: String(failure), message: null }));
            JS, [$token]);

        // (The driver reads a result with an `error` key as a failure of its own: hence `message`.)
        self::assertEquals(['outcome' => 'refused', 'message' => (new Recaptcha3())->message], $answer);
    }

    public function testAScoreUnderTheThresholdIsRefusedOnTheField(): void
    {
        $client = $this->openContactForm(['score' => '0.1']);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        // The error is the one of the field, rendered by its row, and the only one.
        self::assertSame((new Recaptcha3())->message, $this->text($client, '#recaptcha-row li'));
        self::assertNull($this->text($client, '#name-row li'));
        self::assertNull($this->text($client, '#sent'));
        self::assertSame(['execute', 'token', 'submit'], array_column($this->log($client), 'event'));
    }

    public function testClicksWhileTheTokenIsOnItsWayDoNotSendTheFormAgain(): void
    {
        $client = $this->openContactForm(['behaviour' => 'slow']);

        $client->executeScript('document.querySelector("#send").click(); document.querySelector("#send").click(); document.querySelector("#draft").click();');
        $this->waitForTheAnswer($client, 'sent');

        // One token and one submission, with the button of the first click.
        self::assertSame('send', $this->attribute($client, '#sent', 'data-button'));
        self::assertSame(['execute', 'token', 'submit'], array_column($this->log($client), 'event'));
    }

    public function testReCaptchaIsLoadedAgainOnceTheBodyOfItsBadgeIsReplaced(): void
    {
        $client = $this->openContactForm();
        $client->waitFor('.grecaptcha-badge', 10);

        // What a Turbo visit does: the body goes, and the badge reCAPTCHA appended to it with it.
        $client->executeScript(<<<'JS'
            const body = document.body.cloneNode(true);
            body.querySelector('.grecaptcha-badge').remove();
            document.documentElement.replaceChild(body, document.body);
            JS);
        $client->wait(10, 50)->until(static fn (): bool => true === $client->executeScript(
            'return 2 === window.__fakeGoogle.loads && null !== document.querySelector(".grecaptcha-badge");',
        ));

        self::assertSame(1, $client->executeScript('return document.querySelectorAll("head script[src*=recaptcha]").length;'));

        $this->waitForTheController($client);
        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'sent');

        self::assertSame('Sent by Ada', $this->text($client, '#sent'));
    }
}
