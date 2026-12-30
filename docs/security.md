# Security, caching and limits

🇬🇧 English | [🇩🇪 Deutsch](security.de.md)

## Who may do what

One voter, `ForumVoter`, decides on every change. The controllers ask it before they touch any data.

| Attribute | Subject | Allowed for |
|---|---|---|
| `sulu_forum.topic.create` | category | signed-in member with a forum profile, not banned; in a closed category only moderators |
| `sulu_forum.post.reply` | topic | the same; in a locked topic or closed category only moderators; never in a topic which is not visible |
| `sulu_forum.post.edit` | post | author of the post or moderator. Members never edit imported HTML posts, never in locked topics or not visible posts |
| `sulu_forum.topic.solve` | topic | author of the question or moderator, only for questions, not in locked topics |

A **moderator** is a member profile with the moderator flag, or a user with the role from `sulu_forum.moderator_role`.
Moderators do not need access to the Sulu admin. A banned member (`MemberProfile::ban()`) may do nothing until the
ban ends, also not as moderator.

Anonymous visitors are sent to the login of your application (access denied → authentication entry point). Reading
needs no account.

## Forms

- Every form carries a **CSRF token of its own** (`sulu_forum_topic_new_<category>`, `sulu_forum_reply_<topic>`,
  `sulu_forum_edit_<post>`, `sulu_forum_solve_<topic>`, `sulu_forum_profile`). A token of another form is refused.
- **Spam guard:** a hidden trap field which humans leave empty and a signed time stamp. Forms sent faster than
  `limits.min_form_seconds` or older than a day are refused (HTTP 403).
- **Limits per account** (`limits`): minimum seconds between posts, posts per hour, new topics per day. The member
  sees a message and keeps the text.
- Size limits: title 3 to 150 characters, text 2 to `max_body_length` characters. Control characters are removed.

## Texts

- Members write **Markdown**. Raw HTML in a post is **not interpreted**, it is shown as text. Unsafe link schemes
  (`javascript:`, `data:`, `vbscript:`) are dropped. Images are not allowed in member posts.
- The result is sanitized with `symfony/html-sanitizer`: no script, style, form, frame, event attributes. Links get
  `rel="ugc nofollow noopener"`, never `target`.
- Imported HTML (post format `html`) is sanitized when it is saved and **again every time it is shown**
  (`forum_post_html`), so a manipulated database row can not inject script either.

## Queries

- Sort orders come from the enum `TopicSort`. Any other value in the URL falls back to the default; the value never
  reaches the SQL.
- Page numbers are clamped to the existing pages. Arrays instead of values in the URL give HTTP 400.
- All public queries filter `visibility = visible`. Hidden, pending and deleted content is not in lists, counters,
  topic pages, edit forms or the "solved" mark.
- Counters (`reply_count`, `view_count`, `post_count`) are raised with `UPDATE ... SET x = x + 1`. Members answering
  at the same moment are all counted; no table or topic is locked.

## Caching

Forum pages show personal things (forms, edit links, names). The bundle therefore sends
`Cache-Control: private, no-store, no-cache, must-revalidate` for every route whose name starts with `sulu_forum_`.
Make sure neither Sulu's HTTP cache, a reverse proxy nor a CDN overrides this and that **no cache rule** of your
application matches the forum address. Put the "signed in as" box of your layout in a separate, privately loaded
fragment (ESI/ajax), not in a cached page.

## Removed accounts

When a Sulu user is removed through Doctrine, `UserRemovalListener` calls `AccountAnonymizer`: author and author name
of the user's topics, posts and revisions are cleared, the profile (forum name, ban) is deleted. The content stays and
is shown as "removed member". Call `AccountAnonymizer::anonymize($user)` yourself if you remove accounts by other means.
