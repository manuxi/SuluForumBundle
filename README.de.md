# SuluForumBundle

[🇬🇧 English](README.md) | 🇩🇪 Deutsch

Ein Forum für [Sulu CMS](https://sulu.io) 3.x: Kategorien, Themen, Fragen und Antworten, bei Fragen mit „gelöst“-Markierung.
Gemacht für die Webseite, mit schlichten, überschreibbaren Twig-Vorlagen, ohne JavaScript und ohne CSS-Framework.

> **Stand: in Arbeit, noch keine Version.** Das ist der Kern. Melden von Beiträgen, Freigabe der ersten Beiträge,
> Moderation auf der Webseite und die Verwaltung im Sulu-Admin kommen in einer späteren Version (siehe
> [Was noch fehlt](#was-noch-fehlt)).

## Funktionen

- **Kategorien** (höchstens zwei Ebenen, je eine Webspace und eine Sprache), **Themen** (Frage oder Diskussion,
  offen / gelöst / gesperrt, angeheftet) und **Beiträge**, mit Sortierung aus einer festen Liste und Seiten.
- **Markdown mit Vorschau**, erzeugt mit [`league/commonmark`](https://commonmark.thephpleague.com) und gesäubert
  mit `symfony/html-sanitizer`. **Rohes HTML in Beiträgen ist verboten**: Es wird als normaler Text angezeigt.
  Links tragen `rel="ugc nofollow noopener"`.
- **Importiertes HTML** (zum Beispiel aus einem alten Forum) hat ein eigenes Beitragsformat. Es wird beim Speichern
  und bei jeder Anzeige gesäubert.
- **Fragen** kann der Fragesteller (oder ein Moderator) als gelöst markieren; die Lösung steht oben.
- **Bearbeiten** hebt den alten Text als Version auf.
- **Verfasser** sind ein Sulu-Benutzer *und* immer ein Name als Text. Dadurch funktionieren importierte Beiträge ohne
  Konto und Beiträge gelöschter Konten. Ein gelöschtes Konto wird zu „Gelöschtes Mitglied“, die Beiträge bleiben.
- **Themen können an fremden Inhalten hängen** (Typ und Kennung, zum Beispiel eine Diskussion unter einem Artikel).
- **Sichtbarkeit** (sichtbar, wartend, ausgeblendet, gelöscht) ist Teil des Modells; jede öffentliche Abfrage und
  Seite zeigt nur Sichtbares.
- **Sicher von Anfang an**: Ein Voter entscheidet bei jeder Änderung (Verfasser oder Moderator), jedes Formular hat
  CSRF-Schutz und einen Spam-Wächter (unsichtbares Fallenfeld, Mindestzeit), Grenzen gegen Massenbeiträge, kein
  Zwischenspeicher für Forumseiten, nie ein Wert aus der Adresse im SQL.
- Schlichte Twig-Vorlagen sowie deutsche und englische Übersetzungen.

## Voraussetzungen

- PHP 8.2 oder neuer, Sulu 3.x (getestet mit 3.1.0), Symfony 7.x
- Doctrine ORM 3 mit MariaDB 10.11 / MySQL 8 (oder SQLite für Tests)
- Mitglieder müssen sich auf der Webseite anmelden können. Das Bundle arbeitet mit **jedem angemeldeten Sulu-Benutzer**
  der Webseite und bringt keine eigene Anmeldung mit (das offizielle `sulu/community-bundle` liefert eine).

Das Bundle braucht nur Sulu, einige Symfony-Komponenten, Doctrine und `league/commonmark`, kein weiteres Bundle.

## Installation

```bash
composer require manuxi/sulu-forum-bundle
```

Solange das Bundle nicht veröffentlicht ist, nimm ein Path-Repository in der `composer.json` deiner Anwendung:

```json
{
    "repositories": [{ "type": "path", "url": "../SuluForumBundle", "options": { "symlink": true } }],
    "require": { "manuxi/sulu-forum-bundle": "@dev" }
}
```

1. Bundle in `config/bundles.php` eintragen:

    ```php
    Manuxi\SuluForumBundle\SuluForumBundle::class => ['all' => true],
    ```

2. Routen mit der gewünschten Adresse einbinden, in `config/routes/website.yaml` (oder `config/routes_website.yaml`):

    ```yaml
    sulu_forum:
        resource: '@SuluForumBundle/Resources/config/routes_website.yaml'
        prefix: /forum
    ```

3. Tabellen anlegen. Das Bundle nutzt `forum_categories`, `forum_topics`, `forum_posts`, `forum_post_revisions` und
   `forum_member_profiles`. Mit Doctrine-Migrationen in deiner Anwendung:

    ```bash
    bin/console doctrine:migrations:diff
    bin/console doctrine:migrations:migrate
    ```

   Oder erst das SQL ansehen: `bin/console doctrine:schema:update --dump-sql` (zum Bundle gehören nur die
   Anweisungen für Tabellen, die mit `forum_` beginnen).

4. Einstellungen sind optional, `config/packages/sulu_forum.yaml` (hier die Standardwerte):

    ```yaml
    sulu_forum:
        base_template: '@SuluForum/base.html.twig'   # dein Layout, siehe docs/templates.de.md
        default_webspace: ~                          # gilt, wenn die Anfrage keinen Webspace hat
        moderator_role: ROLE_FORUM_MODERATOR         # Benutzer mit dieser Rolle sind Moderatoren
        max_body_length: 20000
        page_size: { topics: 20, posts: 20 }
        limits:                                      # je Konto, 0 = aus
            min_seconds_between_posts: 10
            posts_per_hour: 30
            topics_per_day: 10
            min_form_seconds: 3                      # schneller abgeschickte Formulare gelten als Spam
    ```

5. Kategorien anlegen. Solange es die Verwaltung noch nicht gibt (siehe unten), geht das mit einer Migration,
   einer Fixture oder einem Befehl, zum Beispiel:

    ```php
    $category = new Category('your_webspace', 'de', 'Allgemein', 'allgemein');
    $entityManager->persist($category);
    $entityManager->flush();
    ```

6. Forumseiten dürfen **nicht öffentlich zwischengespeichert** werden (siehe [docs/security.de.md](docs/security.de.md)).
   Das Bundle sendet selbst `Cache-Control: private, no-store`.

## Seiten

Mit dem Präfix `/forum`:

| Adresse | Zweck |
|---|---|
| `/forum/` | Kategorien |
| `/forum/category/{slug}?sort=&page=` | Themen, `sort` ist `latest`, `newest`, `replies` oder `views` |
| `/forum/category/{slug}/new` | neues Thema |
| `/forum/topic/{id}/{slug}?page=` | Thema mit Beiträgen und Antwortformular |
| `/forum/post/{id}/edit` | eigenen Beitrag bearbeiten |
| `/forum/profile` | Namen im Forum wählen |

Mitglieder wählen beim ersten Mal ihren **Namen im Forum**. Weder Anmeldename noch E-Mail-Adresse werden je angezeigt.

## Dokumentation

- [Vorlagen und Layout](docs/templates.de.md)
- [Sicherheit, Zwischenspeicher und Grenzen](docs/security.de.md)
- [Datenmodell und Einbindung](docs/integration.de.md)

## Was noch fehlt

Für eine spätere Version geplant: Beiträge melden, Freigabe der ersten Beiträge neuer Mitglieder, Moderation auf der
Webseite (ausblenden, sperren, verschieben, anheften), die Verwaltung im Sulu-Admin, Suche und ein Import alter Foren.
Das Modell hat die Felder dafür schon (Sichtbarkeit, Vertrauensstufe, Sperre, Moderator-Kennzeichen).

## Entwicklung

```bash
composer install
composer test       # PHPUnit
composer phpstan    # PHPStan
composer cs         # PHP CS Fixer (Probelauf)
```

## Lizenz

MIT, siehe [LICENSE](LICENSE).
