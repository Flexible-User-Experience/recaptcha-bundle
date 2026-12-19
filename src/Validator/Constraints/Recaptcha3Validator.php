<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Validator\Constraints;

use FlexibleUx\RecaptchaBundle\IpResolver\IpResolverInterface;
use FlexibleUx\RecaptchaBundle\Verifier\RecaptchaVerifierInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Keeps nothing between two validations: what Google said about a token is published as
 * a {@see \FlexibleUx\RecaptchaBundle\Event\RecaptchaVerifiedEvent} by the verifier.
 */
final class Recaptcha3Validator extends ConstraintValidator
{
    public function __construct(
        private readonly RecaptchaVerifierInterface $verifier,
        private readonly IpResolverInterface $ipResolver,
        private readonly bool $enabled = true,
    ) {
    }

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Recaptcha3) {
            throw new UnexpectedTypeException($constraint, Recaptcha3::class);
        }

        if (null !== $value && !\is_string($value) && !$value instanceof \Stringable) {
            throw new UnexpectedValueException($value, 'string');
        }

        if (!$this->enabled) {
            return;
        }

        $token = trim((string) $value);

        if ('' === $token) {
            $this->context->buildViolation($constraint->messageMissingValue)
                ->setCode(Recaptcha3::MISSING_VALUE_ERROR)
                ->addViolation();

            return;
        }

        $result = $this->verifier->verify($token, $constraint->action, $constraint->scoreThreshold, $this->ipResolver->resolveIp());

        if (!$result->success) {
            $this->context->buildViolation($constraint->message)
                ->setParameter('{{ errorCodes }}', implode(', ', $result->errorCodes))
                ->setCode(Recaptcha3::INVALID_ERROR)
                ->addViolation();
        }
    }
}
