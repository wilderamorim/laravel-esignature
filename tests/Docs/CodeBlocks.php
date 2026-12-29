<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Docs;

/**
 * Everything on a page that is code, which both languages must have alike.
 */
final class CodeBlocks
{
    /**
     * @return list<string>
     */
    public static function of(string $markdown): array
    {
        preg_match_all(
            '#^<!-- php\n.*?-->$|^<<< [^\n]+$|^<!--@include: [^\n]+-->$|^(([`~])\2{2,})[^\n]*\n.*?^\1\2*[ \t]*$#sm',
            $markdown,
            $matches,
        );

        // A page in Portuguese is one folder deeper and includes the generated parts of its language.
        return array_map(
            static function (string $block): string {
                if (! str_starts_with($block, '<<< ') && ! str_starts_with($block, '<!--@include: ')) {
                    return $block;
                }

                return str_replace(['../', 'parts/pt/'], ['', 'parts/en/'], $block);
            },
            $matches[0],
        );
    }
}
