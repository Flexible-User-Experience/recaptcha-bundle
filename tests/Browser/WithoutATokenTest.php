<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Browser;

use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;

/**
 * reCAPTCHA out of reach, silent or unwilling: the form is never held for good. It goes
 * without a token and the server says so on the field, unless the application decides
 * otherwise.
 */
final class WithoutATokenTest extends BrowserTestCase
{
    public function testTheFormGoesWithoutATokenWhenReCaptchaCannotBeLoaded(): void
    {
        // What an ad blocker, or a network Google is not reachable from, makes of api.js.
        $client = $this->openContactForm(['google' => 'blocked']);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        self::assertSame((new Recaptcha3())->messageMissingValue, $this->text($client, '#recaptcha-row li'));
        self::assertNull($this->text($client, '#name-row li'));

        $log = $this->log($client);
        self::assertSame(['error', 'submit'], array_column($log, 'event'));
        self::assertStringContainsString('could not be loaded from /blocked-google/recaptcha/api.js', $log[0]['message']);
        self::assertSame('', $log[1]['token']);
    }

    public function testTheFormGoesWithoutATokenWhenReCaptchaDoesNotAnswerInTime(): void
    {
        $client = $this->openContactForm(['behaviour' => 'hang', 'timeout' => 300]);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        self::assertSame((new Recaptcha3())->messageMissingValue, $this->text($client, '#recaptcha-row li'));
        self::assertEquals(
            [
                ['event' => 'execute', 'siteKey' => 'the-site-key', 'action' => 'contact'],
                ['event' => 'error', 'message' => 'reCAPTCHA did not answer in time.'],
                ['event' => 'submit', 'button' => 'send', 'token' => ''],
            ],
            $this->log($client),
        );
    }

    public function testTheFormGoesWithoutATokenWhenReCaptchaRefusesToIssueOne(): void
    {
        // The refusal comes at once, as for a site key reCAPTCHA does not know.
        $client = $this->openContactForm(['behaviour' => 'refuse']);

        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        self::assertSame((new Recaptcha3())->messageMissingValue, $this->text($client, '#recaptcha-row li'));
        self::assertEquals(
            [
                ['event' => 'execute', 'siteKey' => 'the-site-key', 'action' => 'contact'],
                ['event' => 'error', 'message' => 'reCAPTCHA refused to issue a token.'],
                ['event' => 'submit', 'button' => 'send', 'token' => ''],
            ],
            $this->log($client),
        );
    }

    public function testAnApplicationCanKeepTheFormFromGoingWithoutAToken(): void
    {
        $client = $this->openContactForm(['behaviour' => 'refuse']);
        // The listener of the harness cancels `recaptcha3:error` from now on.
        $client->executeScript('window.__harness.keepFormsWithoutToken = true;');

        $client->getMouse()->clickTo('#send');
        $client->wait(10, 50)->until(fn (): bool => [] !== $this->log($client, 'error'));
        // Long enough for a submission to have left the page, had there been one.
        usleep(500_000);

        self::assertSame('new', $this->attribute($client, 'body', 'data-outcome'));
        self::assertTrue($client->executeScript('return window.__harness.keepFormsWithoutToken;'), 'the page must not have been left');
        self::assertEquals(
            [
                ['event' => 'execute', 'siteKey' => 'the-site-key', 'action' => 'contact'],
                ['event' => 'error', 'message' => 'reCAPTCHA refused to issue a token.'],
            ],
            $this->log($client),
        );

        // The form is not stuck: the next click is a submission like any other.
        $client->executeScript('window.__harness.keepFormsWithoutToken = false;');
        $client->getMouse()->clickTo('#send');
        $this->waitForTheAnswer($client, 'refused');

        self::assertSame((new Recaptcha3())->messageMissingValue, $this->text($client, '#recaptcha-row li'));
    }
}
