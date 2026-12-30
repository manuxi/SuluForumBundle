# Vorlagen und Layout

[🇬🇧 English](templates.md) | 🇩🇪 Deutsch

Die Vorlagen sind schlichtes HTML mit den Klassen `forum-*` und ohne CSS-Framework. Das Aussehen legst du in deiner
Anwendung fest.

## Forum ins eigene Layout setzen

Alle Forum-Vorlagen erweitern die Vorlage aus der Einstellung `sulu_forum.base_template` (globale Twig-Variable
`sulu_forum_base_template`). Standard ist ein minimaler Seitenrahmen. Für das Layout deiner Webseite zeigst du die
Einstellung auf eine Vorlage deiner Anwendung, die die Blöcke `title` und `content` kennt:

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

## Einzelne Vorlagen überschreiben

Kopiere eine Vorlage mit gleichem Namen nach `templates/bundles/SuluForumBundle/` deiner Anwendung und ändere sie:

| Vorlage | Inhalt |
|---|---|
| `base.html.twig` | Seitenrahmen (nur ohne `base_template`) |
| `index.html.twig` | Kategorien |
| `category.html.twig` | Themenliste mit Sortierung und Seiten |
| `topic.html.twig` | Thema, Beiträge, Antwortformular, „Löst es“-Knöpfe |
| `topic_new.html.twig` | neues Thema |
| `post_edit.html.twig` | Beitrag bearbeiten |
| `profile.html.twig` | Namen im Forum wählen |
| `partials/_editor.html.twig` | Textfeld und Vorschau |
| `partials/_pagination.html.twig` | Seitenzahlen |
| `partials/_errors.html.twig` | Fehlerliste |

Lass die Formularfelder (`_token`, `body`, `title`, `type`, `action`, `display_name`, `post`) und den Aufruf
`{{ forum_form_guard() }}` in jedem Formular stehen. Ohne sie lehnen die Controller die Anfrage ab.

## Twig-Helfer

| Name | Zweck |
|---|---|
| `post|forum_post_html` | das gesäuberte HTML eines Beitrags, säubert vor der Ausgabe noch einmal |
| `text|forum_markdown` | Markdown für eine Vorschau |
| `post|forum_author`, `topic|forum_author` | Name des Verfassers, nach dem Löschen des Kontos „Gelöschtes Mitglied“ |
| `forum_form_guard()` | unsichtbare Felder des Spam-Wächters |
| `forum_topics_for_subject(type, id, limit)` | sichtbare Themen, die an einem fremden Inhalt hängen |
| `is_granted('sulu_forum.topic.create', category)` | darf das Mitglied hier ein Thema eröffnen |
| `is_granted('sulu_forum.post.reply', topic)` | darf das Mitglied antworten |
| `is_granted('sulu_forum.post.edit', post)` | darf das Mitglied den Beitrag bearbeiten |
| `is_granted('sulu_forum.topic.solve', topic)` | darf das Mitglied die Lösung markieren |

Gib `post.body` oder `post.bodyHtml` nie direkt mit `|raw` aus, sondern mit `|forum_post_html`.

## Strenge Content-Security-Policy

Die Vorlagen des Bundles enthalten keine Inline-Skripte, keine `style`-Attribute und keine `<style>`-Blöcke und laufen daher auch mit einer strengen Content-Security-Policy. Das Bundle liefert kein CSS mit: Die Klassen (`forum-post`, `forum-post-best`, `forum-errors`, `forum-preview`, `forum-button`, ...) gestaltest du im eigenen Stylesheet. Das Falle-Feld des Spam-Schutzes (`div.forum-guard`) wird mit dem Attribut `hidden` versteckt und braucht kein CSS.

## Übersetzungen

Die Texte stehen in der Übersetzungsdomäne `sulu_forum` (Deutsch und Englisch). Einzelne Schlüssel überschreibst du in
`translations/sulu_forum.de.yaml` deiner Anwendung.
