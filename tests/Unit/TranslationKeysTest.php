<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Yaml\Yaml;

class TranslationKeysTest extends TestCase
{
    private const DIR = __DIR__ . '/../../src/Resources';

    /**
     * @return array<string, string>
     */
    private function load(string $locale): array
    {
        $data = Yaml::parseFile(self::DIR . '/translations/sulu_forum.' . $locale . '.yaml');
        $this->assertIsArray($data);

        return $data;
    }

    public function testGermanAndEnglishHaveTheSameKeys(): void
    {
        $de = array_keys($this->load('de'));
        $en = array_keys($this->load('en'));
        sort($de);
        sort($en);

        $this->assertSame($en, $de);
    }

    public function testNoTranslationIsEmptyAndPlaceholdersMatch(): void
    {
        $de = $this->load('de');
        $en = $this->load('en');

        foreach ($en as $key => $text) {
            $this->assertNotSame('', trim((string) $text), $key);
            $this->assertNotSame('', trim((string) $de[$key]), $key);
            preg_match_all('/%\w+%/', (string) $text, $enPlaceholders);
            preg_match_all('/%\w+%/', (string) $de[$key], $dePlaceholders);
            $this->assertEqualsCanonicalizing($enPlaceholders[0], $dePlaceholders[0], 'Placeholders of ' . $key);
        }
    }

    public function testEveryKeyUsedInTemplatesAndCodeExists(): void
    {
        $known = $this->load('en');
        $used = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::DIR . '/..', FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            \assert($file instanceof SplFileInfo);
            if (!preg_match('/\.(twig|php)$/', $file->getFilename())) {
                continue;
            }
            $content = (string) file_get_contents($file->getPathname());
            preg_match_all("/'(forum\.[a-z_.]*[a-z_])'/", $content, $literal);
            preg_match_all("/\('(forum\.[a-z_.]+\.)' ~/", $content, $prefix);
            foreach ($literal[1] as $key) {
                $used[$key] = $file->getFilename();
            }
            foreach ($prefix[1] as $keyPrefix) {
                // Keys which are built from a value, for example 'forum.sort.' ~ s.value.
                $this->assertNotEmpty(array_filter(array_keys($known), static fn (string $k): bool => str_starts_with($k, $keyPrefix)), $keyPrefix);
            }
        }

        $this->assertNotEmpty($used);
        foreach ($used as $key => $where) {
            $this->assertArrayHasKey($key, $known, 'Missing translation "' . $key . '" used in ' . $where);
        }
    }

    public function testSortAndTypeLabelsExistForEveryCase(): void
    {
        $known = $this->load('en');

        foreach (\Manuxi\SuluForumBundle\Model\TopicSort::cases() as $sort) {
            $this->assertArrayHasKey('forum.sort.' . $sort->value, $known);
        }
        foreach (\Manuxi\SuluForumBundle\Model\TopicType::cases() as $type) {
            $this->assertArrayHasKey('forum.type.' . $type->value, $known);
        }
    }
}
