# Templates and layout

🇬🇧 English | [🇩🇪 Deutsch](templates.de.md)

The templates are plain HTML with the classes `forum-*` and no CSS framework. Style them in your application.

## Put the forum into your layout

All forum templates extend the template from the option `sulu_forum.base_template` (global Twig variable
`sulu_forum_base_template`). The default is a minimal page shell. To use your site layout, point the option to a
template of your application which defines the blocks `title` and `content`:

```yaml
# config/packages/sulu_forum.yaml
sulu_forum:
    base_template: 'forum/layout.html.twig'
```

```twig
{# templates/forum/layout.html.twig #}
{% extends 'base.html.twig' %}

{% block title %}{% endblock %}
{% block content %}{% endblock %}
```

## Override single templates

Copy a template to `templates/bundles/SuluForumBundle/` of your application, with the same name, and change it:

| Template | Content |
|---|---|
| `base.html.twig` | page shell (only used if you do not set `base_template`) |
| `index.html.twig` | category list |
| `category.html.twig` | topic list with sort links and paging |
| `topic.html.twig` | topic, posts, reply form, "solved" buttons |
| `topic_new.html.twig` | new topic |
| `post_edit.html.twig` | edit a post |
| `profile.html.twig` | choose the forum name |
| `partials/_editor.html.twig` | text field and preview |
| `partials/_pagination.html.twig` | paging |
| `partials/_errors.html.twig` | error list |

Keep the form fields (`_token`, `body`, `title`, `type`, `action`, `display_name`, `post`) and the call
`{{ forum_form_guard() }}` inside every form; without them the controllers refuse the request.

## Twig helpers

| Name | Purpose |
|---|---|
| `post|forum_post_html` | the sanitized HTML of a post, sanitizes again before output |
| `text|forum_markdown` | renders Markdown for a preview |
| `post|forum_author`, `topic|forum_author` | author name, or "removed member" after the account was deleted |
| `forum_form_guard()` | hidden fields of the spam guard |
| `forum_topics_for_subject(type, id, limit)` | visible topics attached to a foreign content |
| `is_granted('sulu_forum.topic.create', category)` | may the member start a topic here |
| `is_granted('sulu_forum.post.reply', topic)` | may the member reply |
| `is_granted('sulu_forum.post.edit', post)` | may the member edit the post |
| `is_granted('sulu_forum.topic.solve', topic)` | may the member mark the solution |

Never print `post.body` or `post.bodyHtml` directly with `|raw`: use `|forum_post_html`.

## Strict Content-Security-Policy

The bundle templates contain no inline scripts, no `style` attributes and no `<style>` blocks, so they work with a strict Content-Security-Policy. The bundle ships no CSS: style the classes (`forum-post`, `forum-post-best`, `forum-errors`, `forum-preview`, `forum-button`, ...) in your own stylesheet. The trap field of the spam guard (`div.forum-guard`) is hidden with the `hidden` attribute and needs no CSS.

## Translations

The texts are in the translation domain `sulu_forum` (German and English). Override single keys in
`translations/sulu_forum.de.yaml` of your application.
