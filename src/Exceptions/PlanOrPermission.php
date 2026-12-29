<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Exceptions;

/** The account, its plan or its credits do not allow the call. */
final class PlanOrPermission extends ESignatureException
{
    /**
     * @param  list<string>  $codes
     */
    public function __construct(
        string $message,
        public readonly array $codes = [],
        ?string $connection = null,
    ) {
        parent::__construct($message, $connection);
    }
}
