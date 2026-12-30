# Data model and integration

🇬🇧 English | [🇩🇪 Deutsch](integration.de.md)

## Data model

| Entity (table) | Content |
|---|---|
| `Category` (`forum_categories`) | parent (two levels at most), name, slug, description, position, webspace key, locale, closed |
| `Topic` (`forum_topics`) | category, title, slug, type (`question`/`discussion`), state (`open`/`solved`/`locked`), pinned, visibility, author (user, optional) and author name, last post, `reply_count`, `view_count`, best post, optional `subject_type` + `subject_id` |
| `Post` (`forum_posts`) | topic, author (user, optional) and **author name (always)**, `body` (source), `format` (`markdown`/`html`), `body_html`, visibility, first post of the topic, created and edited at |
| `PostRevision` (`forum_post_revisions`) | the text of a post before an edit, who edited |
| `MemberProfile` (`forum_member_profiles`) | forum name (chosen by the member), trust level, moderator flag, ban until + reason, post counter |

Categories belong to one webspace and one language. The pages show the categories of the webspace and language of the
current request (`ScopeResolver`).

The SQL is plain: no JSON columns, no MySQL-8-only functions. Long texts are `MEDIUMTEXT`. It runs on MariaDB 10.11.

## Visibility

`Visibility` is `visible`, `pending`, `hidden` or `deleted`. Every public query (`TopicRepository::paginatePublicByCategory`,
`findPublic`, `findPublicBySubject`, `PostRepository::paginatePublicByTopic`, `findPublic`, ...) returns only `visible`.
After you change visibilities (moderation), call `CounterUpdater::recount($topic)` to recalculate the reply counter.

New posts are visible at once. To hold posts back, for example the first posts of new members, replace the service alias
`Manuxi\SuluForumBundle\Service\PostVisibilityPolicyInterface` with an own implementation which returns `Visibility::Pending`.

## Topics on foreign content

```php
$forumService->createTopic($category, $user, 'Discussion', 'Text', TopicType::Discussion, 'article', (string) $article->getId());
```

```twig
{% for topic in forum_topics_for_subject('article', article.id) %}
    <a href="{{ path('sulu_forum_topic', {id: topic.id, slug: topic.slug}) }}">{{ topic.title }}</a>
{% endfor %}
```

## Write operations in your own code

`Manuxi\SuluForumBundle\Service\ForumService` creates topics and replies, edits posts and marks solutions. It validates
and limits, but does **not** check rights: ask `ForumVoter` before (`isGranted`). Imports can create `Topic` and `Post`
entities directly: give imported posts `PostFormat::Html`, no author (`null`) and the old name as text, and render
`bodyHtml` with `ContentRenderer::render($source, PostFormat::Html)`.

## Members and the login

The bundle uses the signed-in Sulu user of the website firewall. A member must choose a forum name
(`/forum/profile`) before writing. Neither the login name nor the e-mail address is ever printed.
Keep **members and administrators strictly apart** in your application (separate roles, no member in the admin
firewall).

## Routes

Route names: `sulu_forum_index`, `sulu_forum_category`, `sulu_forum_topic_new`, `sulu_forum_topic`,
`sulu_forum_topic_reply`, `sulu_forum_topic_solve`, `sulu_forum_post_edit`, `sulu_forum_profile`.
