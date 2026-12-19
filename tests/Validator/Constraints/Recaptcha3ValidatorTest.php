<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Tests\Validator\Constraints;

use FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface;
use FlexibleUx\RecaptchaBundle\Tests\Fixtures\RecordingVerifier;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3;
use FlexibleUx\RecaptchaBundle\Validator\Constraints\Recaptcha3Validator;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaResult;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * @extends ConstraintValidatorTestCase<Recaptcha3Validator>
 */
final class Recaptcha3ValidatorTest extends ConstraintValidatorTestCase
{
    private RecordingVerifier $verifier;

    protected function setUp(): void
    {
        // Before the parent, which builds the validator.
        $this->verifier = new RecordingVerifier();

        parent::setUp();
    }

    protected function createValidator(): Recaptcha3Validator
    {
        return new Recaptcha3Validator($this->verifier, self::ipResolver('203.0.113.7'));
    }

    public function testATokenTheVerifierAcceptsRaisesNothing(): void
    {
        $this->validate('the-token', new Recaptcha3());

        $this->assertNoViolation();
        self::assertSame(
            [['token' => 'the-token', 'expectedAction' => null, 'scoreThreshold' => null, 'remoteIp' => '203.0.113.7']],
            $this->verifier->calls,
        );
    }

    public function testTheActionAndTheThresholdOfTheConstraintAreExpected(): void
    {
        $this->validate('the-token', new Recaptcha3(action: 'contact', scoreThreshold: 0.7));

        $this->assertNoViolation();
        self::assertSame('contact', $this->verifier->calls[0]['expectedAction']);
        self::assertSame(0.7, $this->verifier->calls[0]['scoreThreshold']);
    }

    public function testATokenTheVerifierRefusesRaisesTheMessageWithTheReasons(): void
    {
        $this->verifier->result = RecaptchaResult::failure('timeout-or-duplicate', 'action-mismatch');

        $this->validate('the-token', new Recaptcha3(message: 'Refused: {{ errorCodes }}'));

        $this->buildViolation('Refused: {{ errorCodes }}')
            ->setParameter('{{ errorCodes }}', 'timeout-or-duplicate, action-mismatch')
            ->setCode(Recaptcha3::INVALID_ERROR)
            ->assertRaised();
    }

    #[DataProvider('provideMissingTokens')]
    public function testNoTokenRaisesItsOwnMessageWithoutAskingTheVerifier(mixed $value): void
    {
        $this->validate($value, new Recaptcha3(messageMissingValue: 'No token.'));

        $this->buildViolation('No token.')
            ->setCode(Recaptcha3::MISSING_VALUE_ERROR)
            ->assertRaised();
        self::assertSame([], $this->verifier->calls);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideMissingTokens(): iterable
    {
        yield 'null' => [null];
        yield 'an empty string' => [''];
        yield 'blanks' => ["  \n"];
    }

    public function testAStringableTokenIsVerified(): void
    {
        $token = new class implements \Stringable {
            public function __toString(): string
            {
                return 'the-token';
            }
        };

        $this->validate($token, new Recaptcha3());

        $this->assertNoViolation();
        self::assertSame('the-token', $this->verifier->calls[0]['token']);
    }

    public function testTheAddressIsLeftOutWhenTheResolverHasNone(): void
    {
        $this->validator = new Recaptcha3Validator($this->verifier, self::ipResolver(null));

        $this->validate('the-token', new Recaptcha3());

        $this->assertNoViolation();
        self::assertNull($this->verifier->calls[0]['remoteIp']);
    }

    #[DataProvider('provideAnyValue')]
    public function testNothingIsVerifiedWhenDisabled(mixed $value): void
    {
        $this->verifier->result = RecaptchaResult::failure('invalid-input-response');
        $this->validator = new Recaptcha3Validator($this->verifier, self::ipResolver('203.0.113.7'), false);

        $this->validate($value, new Recaptcha3());

        $this->assertNoViolation();
        self::assertSame([], $this->verifier->calls);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideAnyValue(): iterable
    {
        yield 'no token' => [null];
        yield 'an empty string' => [''];
        yield 'a token' => ['the-token'];
    }

    public function testAnotherConstraintIsNotItsBusiness(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        $this->validate('the-token', new NotBlank());
    }

    #[DataProvider('provideValuesThatAreNoToken')]
    public function testAValueThatCannotBeATokenIsAProgrammingError(mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);

        $this->validate($value, new Recaptcha3());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function provideValuesThatAreNoToken(): iterable
    {
        yield 'an array' => [['the-token']];
        yield 'an integer' => [42];
        yield 'an object' => [new \stdClass()];
    }

    private static function ipResolver(?string $ip): IpResolverInterface
    {
        return new readonly class($ip) implements IpResolverInterface {
            public function __construct(private ?string $ip)
            {
            }

            public function resolveIp(): ?string
            {
                return $this->ip;
            }
        };
    }
}
