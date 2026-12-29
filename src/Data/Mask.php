<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Data;

/**
 * What a dump shows in the place of a secret or of personal data.
 *
 * @internal
 */
final class Mask
{
    public static function of(?string $value): ?string
    {
        return $value === null ? null : '********';
    }
}
