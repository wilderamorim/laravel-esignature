<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Docs;

/**
 * The repository is public, so its examples only use addresses that reach nobody.
 */
final class EmailAddresses
{
    /**
     * The addresses of the text that are not of an example domain.
     *
     * @return list<string>
     */
    public static function real(string $text): array
    {
        preg_match_all('~[a-z0-9._%+-]+@((?:[a-z0-9-]+\.)+[a-z]{2,})~i', $text, $found, PREG_SET_ORDER);

        $real = [];

        foreach ($found as [$address, $domain]) {
            if (preg_match('~(?:^|\.)example\.(?:com|org|net)$|\.test$~i', $domain) !== 1) {
                $real[] = $address;
            }
        }

        return $real;
    }
}
