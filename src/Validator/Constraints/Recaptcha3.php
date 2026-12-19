<?php

declare(strict_types=1);

namespace FlexibleUx\RecaptchaBundle\Validator\Constraints;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Exception\ConstraintDefinitionException;

/**
 * The value is a reCAPTCHA v3 token that Google recognises and scores high enough.
 *
 * Unlike most constraints it does not accept an empty value: no token means the browser
 * never got one, which is what a bot posting the form directly looks like.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class Recaptcha3 extends Constraint
{
    public const string INVALID_ERROR = '52b3aeab-86f5-4936-a6a7-81c3666b299b';
    public const string MISSING_VALUE_ERROR = '4f02da50-ac32-42c1-8198-3fe97c080cc9';

    protected const array ERROR_NAMES = [
        self::INVALID_ERROR => 'INVALID_ERROR',
        self::MISSING_VALUE_ERROR => 'MISSING_VALUE_ERROR',
    ];

    /**
     * What Google accepts as the name of an action; it issues no token for anything else.
     */
    public const string ACTION_PATTERN = '{^[A-Za-z0-9_/]+$}';

    public string $message = 'We could not confirm that this form was sent by a person. Please try again.';
    public string $messageMissingValue = 'Google\'s spam protection could not be loaded. Please reload the page and try again.';
    public ?string $action = null;
    public ?float $scoreThreshold = null;

    /**
     * @param string|null   $message             shown when the token is refused; `{{ errorCodes }}` holds the reasons
     * @param string|null   $messageMissingValue shown when there is no token at all
     * @param string|null   $action              the action the token must have been issued for; null accepts any
     * @param float|null    $scoreThreshold      lowest score accepted, from 0.0 to 1.0; null applies the configured one
     * @param string[]|null $groups
     */
    public function __construct(
        ?string $message = null,
        ?string $messageMissingValue = null,
        ?string $action = null,
        ?float $scoreThreshold = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);

        $this->message = $message ?? $this->message;
        $this->messageMissingValue = $messageMissingValue ?? $this->messageMissingValue;
        $this->action = $action;
        $this->scoreThreshold = $scoreThreshold;

        if (null !== $action && 1 !== preg_match(self::ACTION_PATTERN, $action)) {
            throw new ConstraintDefinitionException(\sprintf('The "action" option of "%s" may only contain letters, digits, underscores and slashes, "%s" given.', self::class, $action));
        }

        if (null !== $scoreThreshold && ($scoreThreshold < 0.0 || $scoreThreshold > 1.0)) {
            throw new ConstraintDefinitionException(\sprintf('The "scoreThreshold" option of "%s" must be between 0.0 and 1.0, %s given.', self::class, $scoreThreshold));
        }
    }
}
