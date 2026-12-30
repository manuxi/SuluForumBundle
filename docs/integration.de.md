# Datenmodell und Einbindung

[🇬🇧 English](integration.md) | 🇩🇪 Deutsch

## Datenmodell

| Entität (Tabelle) | Inhalt |
|---|---|
| `Category` (`forum_categories`) | Eltern (höchstens zwei Ebenen), Name, Kürzel, Beschreibung, Reihenfolge, Webspace, Sprache, geschlossen |
| `Topic` (`forum_topics`) | Kategorie, Titel, Kürzel, Art (`question`/`discussion`), Zustand (`open`/`solved`/`locked`), angeheftet, Sichtbarkeit, Verfasser (Benutzer, optional) und Verfassername, letzter Beitrag, `reply_count`, `view_count`, beste Antwort, optional `subject_type` + `subject_id` |
| `Post` (`forum_posts`) | Thema, Verfasser (Benutzer, optional) und **Verfassername (immer)**, `body` (Quelltext), `format` (`markdown`/`html`), `body_html`, Sichtbarkeit, erster Beitrag des Themas, erstellt und bearbeitet am |
| `PostRevision` (`forum_post_revisions`) | der Text eines Beitrags vor einer Änderung, wer geändert hat |
| `MemberProfile` (`forum_member_profiles`) | Name im Forum (vom Mitglied gewählt), Vertrauensstufe, Moderator-Kennzeichen, Sperre bis + Grund, Beitragszähler |

Kategorien gehören zu einem Webspace und einer Sprache. Die Seiten zeigen die Kategorien von Webspace und Sprache der
aktuellen Anfrage (`ScopeResolver`).

Das SQL ist schlicht: keine JSON-Spalten, keine Funktionen, die es nur in MySQL 8 gibt. Lange Texte sind `MEDIUMTEXT`.
Es läuft auf MariaDB 10.11.

## Sichtbarkeit

`Visibility` ist `visible`, `pending`, `hidden` oder `deleted`. Jede öffentliche Abfrage
(`TopicRepository::paginatePublicByCategory`, `findPublic`, `findPublicBySubject`, `PostRepository::paginatePublicByTopic`,
`findPublic`, ...) liefert nur `visible`. Nach einer Änderung der Sichtbarkeit (Moderation) rechnet
`CounterUpdater::recount($topic)` den Antwortzähler neu.

Neue Beiträge sind sofort sichtbar. Um Beiträge zurückzuhalten, etwa die ersten Beiträge neuer Mitglieder, ersetze den
Service-Alias `Manuxi\SuluForumBundle\Service\PostVisibilityPolicyInterface` durch eine eigene Umsetzung, die
`Visibility::Pending` liefert.

## Themen an fremden Inhalten

```php
$forumService->createTopic($category, $user, 'Diskussion', 'Text', TopicType::Discussion, 'article', (string) $article->getId());
```

```twig
{% for topic in forum_topics_for_subject('article', article.id) %}
    <a href="{{ path('sulu_forum_topic', {id: topic.id, slug: topic.slug}) }}">{{ topic.title }}</a>
{% endfor %}
```

## Schreiben im eigenen Code

`Manuxi\SuluForumBundle\Service\ForumService` legt Themen und Antworten an, bearbeitet Beiträge und markiert Lösungen. Der
Dienst prüft Eingaben und Grenzen, prüft aber **keine Rechte**: Frage vorher den `ForumVoter` (`isGranted`). Ein Import kann
`Topic` und `Post` direkt anlegen: importierte Beiträge bekommen `PostFormat::Html`, keinen Verfasser (`null`) und den alten
Namen als Text; `bodyHtml` entsteht mit `ContentRenderer::render($source, PostFormat::Html)`.

## Mitglieder und Anmeldung

Das Bundle nutzt den angemeldeten Sulu-Benutzer der Webseite. Ein Mitglied wählt vor dem ersten Beitrag einen Namen im
Forum (`/forum/profile`). Anmeldename und E-Mail-Adresse werden nie ausgegeben. Halte **Mitglieder und Betreiber in deiner
Anwendung strikt getrennt** (eigene Rollen, kein Mitglied in der Admin-Firewall).

## Routen

Namen: `sulu_forum_index`, `sulu_forum_category`, `sulu_forum_topic_new`, `sulu_forum_topic`, `sulu_forum_topic_reply`,
`sulu_forum_topic_solve`, `sulu_forum_post_edit`, `sulu_forum_profile`.
