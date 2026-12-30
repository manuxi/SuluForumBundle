<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('sulu_forum');
        $root = $treeBuilder->getRootNode();

        $root
            ->children()
                ->scalarNode('base_template')
                    ->info('Twig template which the forum pages extend. Override it in the application to put the forum into the site layout.')
                    ->defaultValue('@SuluForum/base.html.twig')
                ->end()
                ->scalarNode('default_webspace')
                    ->info('Webspace key used when the request has no webspace (for example in a single-site setup without Sulu routing). Null = do not filter categories.')
                    ->defaultNull()
                ->end()
                ->scalarNode('moderator_role')
                    ->info('Users with this Symfony role are moderators, additionally to member profiles with the moderator flag.')
                    ->defaultValue('ROLE_FORUM_MODERATOR')
                ->end()
                ->integerNode('max_body_length')->min(100)->max(200000)->defaultValue(20000)->end()
                ->arrayNode('page_size')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('topics')->min(5)->max(100)->defaultValue(20)->end()
                        ->integerNode('posts')->min(5)->max(100)->defaultValue(20)->end()
                    ->end()
                ->end()
                ->arrayNode('limits')
                    ->info('Limits against mass posting, per account. 0 switches a limit off.')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->integerNode('min_seconds_between_posts')->min(0)->defaultValue(10)->end()
                        ->integerNode('posts_per_hour')->min(0)->defaultValue(30)->end()
                        ->integerNode('topics_per_day')->min(0)->defaultValue(10)->end()
                        ->integerNode('min_form_seconds')->info('Forms sent faster than this are treated as spam.')->min(0)->defaultValue(3)->end()
                    ->end()
                ->end()
            ->end();

        return $treeBuilder;
    }
}
