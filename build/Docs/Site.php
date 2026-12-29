<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Build\Docs;

use ElePHPant\StructuredData\Graph;
use ElePHPant\StructuredData\Node;
use ElePHPant\StructuredData\Recipes\Person;
use ElePHPant\StructuredData\Schema;
use ElePHPant\StructuredData\StructuredData;
use RuntimeException;

/**
 * The structured data of the documentation site.
 */
final readonly class Site
{
    public const URL = 'https://wilderamorim.github.io/laravel-esignature/';

    private const REPOSITORY = 'https://github.com/wilderamorim/laravel-esignature';

    private const NAME = 'Laravel eSignature';

    public function __construct(private string $root) {}

    /**
     * The JSON-LD of each page, indexed by the path of its file inside docs.
     */
    public function json(): string
    {
        $pages = [];

        foreach (['' => 'en-US', 'pt/' => 'pt-BR'] as $folder => $language) {
            $pages[$folder.'index.md'] = $this->home($folder, $language)->toJson();

            foreach (glob("{$this->root}/docs/{$folder}guide/*.md") ?: [] as $file) {
                $path = substr($file, strlen($this->root.'/docs/'));
                $pages[$path] = $this->page($path, $folder, $language);
            }
        }

        return json_encode($pages, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
    }

    private function home(string $folder, string $language): Graph
    {
        $site = StructuredData::website()
            ->url(self::URL.$folder)
            ->name(self::NAME)
            ->alternateName('elephpant/laravel-esignature')
            ->language($language)
            ->publisher(self::author());
        $code = Schema::softwareSourceCode()
            ->id(self::URL.'#code')
            ->name('elephpant/laravel-esignature')
            ->url(self::URL)
            ->codeRepository(self::REPOSITORY)
            ->programmingLanguage('PHP')
            ->license('https://opensource.org/license/mit')
            ->author(self::author()->node()->reference());

        return Graph::make()->add(...$site->graph()->nodes(), ...[$code]);
    }

    private function page(string $path, string $folder, string $language): string
    {
        $markdown = (string) file_get_contents($this->root.'/docs/'.$path);

        if (preg_match('~^description: (.+)$~m', $markdown, $description) !== 1) {
            throw new RuntimeException($path.' has no description.');
        }

        if (preg_match('~^# (.+)$~m', $markdown, $title) !== 1) {
            throw new RuntimeException($path.' has no title.');
        }

        return StructuredData::article()
            ->with(static fn (Node $node): Node => $node->replaceTypes('TechArticle'))
            ->url(self::URL.substr($path, 0, -3))
            ->headline($title[1])
            ->description(trim($description[1], '"'))
            ->image(self::URL.'og.png')
            ->language($language)
            ->author(self::author())
            ->breadcrumb([self::NAME => self::URL.$folder, $title[1] => null])
            ->toJson();
    }

    private static function author(): Person
    {
        return StructuredData::person()
            ->id('https://github.com/wilderamorim#person')
            ->name('Wilder Amorim')
            ->url('https://github.com/wilderamorim');
    }
}
