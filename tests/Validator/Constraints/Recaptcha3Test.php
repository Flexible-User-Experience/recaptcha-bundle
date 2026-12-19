<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Validator\Constraints;

use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;

final class Recaptcha3Test extends TestCase
{
    public function testItExpectsNothingByDefault(): void
    {
        $constraint = new Recaptcha3();

        self::assertSame('We could not confirm that this form was sent by a person. Please try again.', $constraint->message);
        self::assertSame('Google\'s spam protection could not be loaded. Please reload the page and try again.', $constraint->messageMissingValue);
        self::assertNull($constraint->action);
        self::assertNull($constraint->scoreThreshold);
        self::assertSame(['Default'], $constraint->groups);
        self::assertSame(Recaptcha3Validator::class, $constraint->validatedBy());
    }

    public function testItIsConfiguredWithNamedArguments(): void
    {
        $constraint = new Recaptcha3(
            message: 'contact.recaptcha.invalid',
            messageMissingValue: 'contact.recaptcha.missing',
            action: 'contact/send_2',
            scoreThreshold: 0.7,
            groups: ['public'],
            payload: ['severity' => 'error'],
        );

        self::assertSame('contact.recaptcha.invalid', $constraint->message);
        self::assertSame('contact.recaptcha.missing', $constraint->messageMissingValue);
        self::assertSame('contact/send_2', $constraint->action);
        self::assertSame(0.7, $constraint->scoreThreshold);
        self::assertSame(['public'], $constraint->groups);
        self::assertSame(['severity' => 'error'], $constraint->payload);
    }

    public function testItIsAnAttributeOfAProperty(): void
    {
        $dto = new class {
            #[Recaptcha3(action: 'signup')]
            public ?string $captcha = null;
        };

        $attributes = new \ReflectionProperty($dto, 'captcha')->getAttributes(Recaptcha3::class);

        self::assertCount(1, $attributes);
        self::assertSame('signup', $attributes[0]->newInstance()->action);
    }

    public function testItsErrorsHaveNames(): void
    {
        self::assertSame('INVALID_ERROR', Recaptcha3::getErrorName(Recaptcha3::INVALID_ERROR));
        self::assertSame('MISSING_VALUE_ERROR', Recaptcha3::getErrorName(Recaptcha3::MISSING_VALUE_ERROR));
    }

    #[DataProvider('provideActionsGoogleRefuses')]
    public function testAnActionGoogleWouldRefuseIsADefinitionError(string $action): void
    {
        $this->expectException(ConstraintDefinitionException::class);
        $this->expectExceptionMessage('may only contain letters, digits, underscores and slashes');

        new Recaptcha3(action: $action);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideActionsGoogleRefuses(): iterable
    {
        yield 'empty' => [''];
        yield 'a space' => ['contact form'];
        yield 'a hyphen' => ['contact-form'];
        yield 'a dot' => ['contact.form'];
    }

    #[DataProvider('provideThresholdsOutOfRange')]
    public function testAThresholdOutOfRangeIsADefinitionError(float $scoreThreshold): void
    {
        $this->expectException(ConstraintDefinitionException::class);
        $this->expectExceptionMessage('must be between 0.0 and 1.0');

        new Recaptcha3(scoreThreshold: $scoreThreshold);
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function provideThresholdsOutOfRange(): iterable
    {
        yield 'negative' => [-0.1];
        yield 'above one' => [1.1];
    }
}
