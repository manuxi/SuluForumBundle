# SuluForumBundle

🇬🇧 English | [🇩🇪 Deutsch](README.de.md)

A forum for [Sulu CMS](https://sulu.io) 3.x: categories, topics, questions and answers, with a "solved" mark for
questions. Written for the website, with plain overridable Twig templates, no JavaScript needed and no CSS framework.

> **State: work in progress, no release yet.** This is the core. Reporting posts, approval of first posts,
> moderation on the website and the administration in the Sulu admin follow in a later version (see
> [What is not included yet](#what-is-not-included-yet)).

## Features

- **Categories** (two levels at most, one webspace and one language each), **topics** (question or discussion,
  open / solved / locked, pinned) and **posts** with sorting from a fixed list and paging.
- **Markdown with a preview**, rendered with [`league/commonmark`](https://commonmark.thephpleague.com) and
  sanitized with `symfony/html-sanitizer`. **Raw HTML in posts is not allowed**: it is shown as plain text.
  Links are marked `rel="ugc nofollow noopener"`.
- **Imported HTML** (for example from an old forum) has its own post format. It is sanitized when it is saved and
  once more every time it is shown.
- **Questions** can be marked as solved by their author (or a moderator); the solution is shown on top.
- **Edits** keep the old text as a revision.
- **Authors** are a Sulu user *and* always a name as text. So imported posts without account and posts of removed
  accounts work. A removed account turns into "removed member", the posts stay.
- **Topics can be attached to foreign content** (type and id, for example a discussion below an article).
- **Visibility** (visible, pending, hidden, deleted) is part of the model; every public query and page only shows
  visible content.
- **Safe by default**: a voter decides on every change (author or moderator), CSRF token and a spam guard (hidden
  trap field, minimum fill time) on every form, limits against mass posting, no cache for forum pages, no value
  from the URL ever reaches the SQL.
- Plain Twig templates and German and English translations.

## Requirements

- PHP 8.2 or newer, Sulu 3.x (tested with 3.1.0), Symfony 7.x
- Doctrine ORM 3 with MariaDB 10.11 / MySQL 8 (or SQLite for tests)
- Members must be able to sign in on the website. The bundle works with **any signed-in Sulu user** of the website
  firewall, it does not bring a login of its own (the official `sulu/community-bundle` does).

The bundle needs only Sulu, a few Symfony components, Doctrine and `league/commonmark`. It needs no other bundle.

## Installation

```bash
composer require manuxi/sulu-forum-bundle
```

While the bundle is not published, use a path repository in the `composer.json` of your application:

```json
{
    "repositories": [{ "type": "path", "url": "../SuluForumBundle", "options": { "symlink": true } }],
    "require": { "manuxi/sulu-forum-bundle": "@dev" }
}
```

1. Register the bundle in `config/bundles.php`:

    ```php
    Manuxi\SuluForumBundle\SuluForumBundle::class => ['all' => true],
    ```

2. Import the routes in `config/routes/website.yaml` (or `config/routes_website.yaml`) with the address you want:

    ```yaml
    sulu_forum:
        resource: '@SuluForumBundle/Resources/config/routes_website.yaml'
        prefix: /forum
    ```

3. Create the tables. The bundle uses the tables `forum_categories`, `forum_topics`, `forum_posts`,
   `forum_post_revisions` and `forum_member_profiles`. With Doctrine migrations in your application:

    ```bash
    bin/console doctrine:migrations:diff
    bin/console doctrine:migrations:migrate
    ```

   Or look at the SQL first: `bin/console doctrine:schema:update --dump-sql` (only the statements for tables
   starting with `forum_` belong to this bundle).

4. Optional configuration, `config/packages/sulu_forum.yaml` (these are the defaults):

    ```yaml
    sulu_forum:
        base_template: '@SuluForum/base.html.twig'   # your layout, see docs/templates.md
        default_webspace: ~                          # used when the request has no webspace
        moderator_role: ROLE_FORUM_MODERATOR         # users with this role are moderators
        max_body_length: 20000
        page_size: { topics: 20, posts: 20 }
        limits:                                      # per account, 0 = off
            min_seconds_between_posts: 10
            posts_per_hour: 30
            topics_per_day: 10
            min_form_seconds: 3                      # forms sent faster are treated as spam
    ```

5. Create categories. Until the administration exists (see below), insert them with a migration, a fixture or
   a command, for example:

    ```php
    $category = new Category('your_webspace', 'en', 'General', 'general');
    $entityManager->persist($category);
    $entityManager->flush();
    ```

6. Make sure the forum pages are **not cached publicly** (see [docs/security.md](docs/security.md)). The bundle sends
   `Cache-Control: private, no-store` itself.

## Pages

With the prefix `/forum`:

| Address | Purpose |
|---|---|
| `/forum/` | categories |
| `/forum/category/{slug}?sort=&page=` | topics, `sort` is one of `latest`, `newest`, `replies`, `views` |
| `/forum/category/{slug}/new` | new topic |
| `/forum/topic/{id}/{slug}?page=` | topic with posts and the reply form |
| `/forum/post/{id}/edit` | edit an own post |
| `/forum/profile` | choose the forum name |

Members choose their own **forum name** on first use, so neither login name nor e-mail address is ever shown.

## Documentation

- [Templates and layout](docs/templates.md)
- [Security, caching and limits](docs/security.md)
- [Data model and integration](docs/integration.md)

## What is not included yet

Planned for a later version: reporting posts, approval of the first posts of new members, moderation actions on
the website (hide, lock, move, pin), the administration in the Sulu admin, search and an import for old forums.
The model already has the fields for it (visibility, trust level, ban, moderator flag).

## Development

```bash
composer install
composer test       # PHPUnit
composer phpstan    # PHPStan
composer cs         # PHP CS Fixer (dry run)
```

## License

MIT, see [LICENSE](LICENSE).
