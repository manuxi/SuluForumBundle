<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Exception;

use DomainException;

/**
 * The submitted data is not valid. The messages are translation keys of the domain "sulu_forum".
 */
class ForumValidationException extends DomainException
{
    /**
     * @param array<string, array<string, scalar>> $errors translation key => parameters
     */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('Invalid forum input: ' . implode(', ', array_keys($errors)));
    }

    /**
     * @return array<string, array<string, scalar>>
     */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
