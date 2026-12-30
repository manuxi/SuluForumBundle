<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Tests\Unit;

use Manuxi\SuluForumBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

class ConfigurationTest extends TestCase
{
    /**
     * @param array<string, mixed> $config
     *
     * @return array<string, mixed>
     */
    private function process(array $config): array
    {
        return (new Processor())->processConfiguration(new Configuration(), [$config]);
    }

    public function testDefaults(): void
    {
        $config = $this->process([]);

        $this->assertSame('@SuluForum/base.html.twig', $config['base_template']);
        $this->assertSame('ROLE_FORUM_MODERATOR', $config['moderator_role']);
        $this->assertSame(20000, $config['max_body_length']);
        $this->assertSame(20, $config['page_size']['topics']);
        $this->assertSame(10, $config['limits']['min_seconds_between_posts']);
        $this->assertNull($config['default_webspace']);
    }

    public function testValuesAreChecked(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['limits' => ['posts_per_hour' => -1]]);
    }

    public function testPageSizeIsBounded(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->process(['page_size' => ['topics' => 100000]]);
    }
}
