# Sicherheit, Zwischenspeicher und Grenzen

[🇬🇧 English](security.md) | 🇩🇪 Deutsch

## Wer darf was

Ein Voter, `ForumVoter`, entscheidet bei jeder Änderung. Die Controller fragen ihn, bevor sie Daten anfassen.

| Attribut | Gegenstand | Erlaubt für |
|---|---|---|
| `sulu_forum.topic.create` | Kategorie | angemeldetes Mitglied mit Forum-Profil, nicht gesperrt; in geschlossener Kategorie nur Moderatoren |
| `sulu_forum.post.reply` | Thema | wie oben; in gesperrtem Thema oder geschlossener Kategorie nur Moderatoren; nie in einem Thema, das nicht sichtbar ist |
| `sulu_forum.post.edit` | Beitrag | Verfasser des Beitrags oder Moderator. Mitglieder bearbeiten nie importierte HTML-Beiträge, nie in gesperrten Themen oder nicht sichtbare Beiträge |
| `sulu_forum.topic.solve` | Thema | Fragesteller oder Moderator, nur bei Fragen, nicht in gesperrten Themen |

Ein **Moderator** ist ein Mitgliedsprofil mit dem Moderator-Kennzeichen oder ein Benutzer mit der Rolle aus
`sulu_forum.moderator_role`. Moderatoren brauchen keinen Zugang zum Sulu-Admin. Ein gesperrtes Mitglied
(`MemberProfile::ban()`) darf bis zum Ende der Sperre nichts, auch nicht als Moderator.

Anonyme Besucher werden zur Anmeldung deiner Anwendung geleitet (Zugriff verweigert → Einstiegspunkt der Anmeldung).
Lesen braucht kein Konto.

## Formulare

- Jedes Formular hat ein **eigenes CSRF-Token** (`sulu_forum_topic_new_<Kategorie>`, `sulu_forum_reply_<Thema>`,
  `sulu_forum_edit_<Beitrag>`, `sulu_forum_solve_<Thema>`, `sulu_forum_profile`). Das Token eines anderen Formulars wird
  abgelehnt.
- **Spam-Wächter:** ein unsichtbares Fallenfeld, das Menschen leer lassen, und ein signierter Zeitstempel. Formulare, die
  schneller als `limits.min_form_seconds` oder älter als ein Tag abgeschickt werden, werden abgelehnt (HTTP 403).
- **Grenzen je Konto** (`limits`): Mindestabstand zwischen Beiträgen, Beiträge pro Stunde, neue Themen pro Tag. Das
  Mitglied sieht einen Hinweis und behält seinen Text.
- Größen: Titel 3 bis 150 Zeichen, Text 2 bis `max_body_length` Zeichen. Steuerzeichen werden entfernt.

## Texte

- Mitglieder schreiben **Markdown**. Rohes HTML in einem Beitrag wird **nicht ausgeführt**, sondern als Text angezeigt.
  Unsichere Link-Arten (`javascript:`, `data:`, `vbscript:`) fallen weg. Bilder sind in Beiträgen von Mitgliedern nicht
  erlaubt.
- Das Ergebnis wird mit `symfony/html-sanitizer` gesäubert: kein Script, Style, Formular, Frame, keine Ereignis-Attribute.
  Links bekommen `rel="ugc nofollow noopener"`, nie `target`.
- Importiertes HTML (Beitragsformat `html`) wird beim Speichern gesäubert und **bei jeder Anzeige noch einmal**
  (`forum_post_html`). Eine von Hand veränderte Datenbankzeile kann also ebenfalls kein Script einschleusen.

## Abfragen

- Sortierungen kommen aus dem Enum `TopicSort`. Jeder andere Wert in der Adresse fällt auf den Standard zurück und
  gelangt nie ins SQL.
- Seitenzahlen werden auf die vorhandenen Seiten begrenzt. Listen statt Werte in der Adresse ergeben HTTP 400.
- Alle öffentlichen Abfragen filtern `visibility = visible`. Ausgeblendete, wartende und gelöschte Inhalte stehen nicht
  in Listen, Zählern, Themenseiten, Bearbeitungsformularen und nicht als Lösung.
- Zähler (`reply_count`, `view_count`, `post_count`) werden mit `UPDATE ... SET x = x + 1` erhöht. Wer gleichzeitig
  antwortet, wird mitgezählt; es wird keine Tabelle und kein Thema gesperrt.

## Zwischenspeicher

Forumseiten zeigen Persönliches (Formulare, Bearbeiten-Links, Namen). Das Bundle sendet deshalb für jede Route, deren Name
mit `sulu_forum_` beginnt, `Cache-Control: private, no-store, no-cache, must-revalidate`. Achte darauf, dass weder der
HTTP-Cache von Sulu, noch ein Reverse-Proxy oder CDN das überschreibt und dass **keine Cache-Regel** deiner Anwendung auf
die Forumadresse passt. Eine „Angemeldet als“-Box im Layout gehört in ein eigenes, privat geladenes Fragment (ESI/Ajax), nicht
in eine zwischengespeicherte Seite.

## Gelöschte Konten

Wird ein Sulu-Benutzer über Doctrine entfernt, ruft `UserRemovalListener` den `AccountAnonymizer` auf: Verfasser und Name
an Themen, Beiträgen und Versionen werden geleert, das Profil (Forumname, Sperre) wird gelöscht. Die Inhalte bleiben und
erscheinen als „Gelöschtes Mitglied“. Entfernst du Konten auf anderem Weg, rufe `AccountAnonymizer::anonymize($user)` selbst auf.
