<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Twig;

use Manuxi\SuluForumBundle\Content\ContentRenderer;
use Manuxi\SuluForumBundle\Entity\Post;
use Manuxi\SuluForumBundle\Entity\Topic;
use Manuxi\SuluForumBundle\Model\PostFormat;
use Manuxi\SuluForumBundle\Repository\TopicRepository;
use Manuxi\SuluForumBundle\Service\FormGuard;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\Extension\GlobalsInterface;
use Twig\TwigFilter;
use Twig\TwigFunction;

class ForumTwigExtension extends AbstractExtension implements GlobalsInterface
{
    public function __construct(
        private readonly ContentRenderer $renderer,
        private readonly FormGuard $formGuard,
        private readonly TranslatorInterface $translator,
        private readonly TopicRepository $topics,
        private readonly string $baseTemplate,
    ) {
    }

    public function getGlobals(): array
    {
        return ['sulu_forum_base_template' => $this->baseTemplate];
    }

    public function getFilters(): array
    {
        return [
            // Sanitizes the stored HTML of a post once more before it is printed.
            new TwigFilter('forum_post_html', $this->postHtml(...), ['is_safe' => ['html']]),
            // Markdown typed by a member, rendered for a preview.
            new TwigFilter('forum_markdown', fn (string $source): string => $this->renderer->render($source, PostFormat::Markdown), ['is_safe' => ['html']]),
            new TwigFilter('forum_author', $this->authorName(...)),
        ];
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('forum_form_guard', $this->formGuardFields(...), ['is_safe' => ['html']]),
            new TwigFunction('forum_topics_for_subject', $this->topicsForSubject(...)),
        ];
    }

    public function postHtml(Post $post): string
    {
        return $this->renderer->sanitize($post->getBodyHtml(), $post->getFormat());
    }

    public function authorName(Post|Topic $item): string
    {
        $name = $item->getAuthorName();

        return '' === $name && null === $item->getAuthor()
            ? $this->translator->trans('forum.removed_member', [], 'sulu_forum')
            : $name;
    }

    /**
     * Hidden fields of the spam guard: an empty trap field and the signed time stamp.
     */
    public function formGuardFields(): string
    {
        return \sprintf(
            '<div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true"><label>%1$s <input type="text" name="%2$s" value="" tabindex="-1" autocomplete="off"></label></div><input type="hidden" name="%3$s" value="%4$s">',
            htmlspecialchars($this->translator->trans('forum.guard_label', [], 'sulu_forum'), \ENT_QUOTES),
            FormGuard::HONEYPOT_FIELD,
            FormGuard::TIME_FIELD,
            $this->formGuard->issueTimeToken()
        );
    }

    /**
     * Visible topics which are attached to a foreign content, for example to show the discussion below an article.
     *
     * @return list<Topic>
     */
    public function topicsForSubject(string $type, string|int $id, int $limit = 20): array
    {
        return $this->topics->findPublicBySubject($type, (string) $id, $limit);
    }
}
