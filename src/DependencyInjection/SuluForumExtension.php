<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\DependencyInjection;

use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Symfony\Component\HttpKernel\DependencyInjection\Extension;

class SuluForumExtension extends Extension implements PrependExtensionInterface
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);

        $container->setParameter('sulu_forum.base_template', $config['base_template']);
        $container->setParameter('sulu_forum.default_webspace', $config['default_webspace']);
        $container->setParameter('sulu_forum.moderator_role', $config['moderator_role']);
        $container->setParameter('sulu_forum.max_body_length', $config['max_body_length']);
        $container->setParameter('sulu_forum.page_size.topics', $config['page_size']['topics']);
        $container->setParameter('sulu_forum.page_size.posts', $config['page_size']['posts']);
        $container->setParameter('sulu_forum.limits.min_seconds_between_posts', $config['limits']['min_seconds_between_posts']);
        $container->setParameter('sulu_forum.limits.posts_per_hour', $config['limits']['posts_per_hour']);
        $container->setParameter('sulu_forum.limits.topics_per_day', $config['limits']['topics_per_day']);
        $container->setParameter('sulu_forum.limits.min_form_seconds', $config['limits']['min_form_seconds']);

        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../Resources/config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('doctrine')) {
            $container->prependExtensionConfig('doctrine', [
                'orm' => [
                    'mappings' => [
                        'SuluForumBundle' => [
                            'type' => 'attribute',
                            'is_bundle' => false,
                            'dir' => __DIR__ . '/../Entity',
                            'prefix' => 'Manuxi\SuluForumBundle\Entity',
                            'alias' => 'SuluForumBundle',
                        ],
                    ],
                ],
            ]);
        }
    }

    public function getAlias(): string
    {
        return 'sulu_forum';
    }
}
