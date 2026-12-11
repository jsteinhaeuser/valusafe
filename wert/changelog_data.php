<?php
/**
 * changelog_data.php — Auslieferungsfassung
 *
 * Erzeugt am 11.12.2026 10:21 von bin/changelog_export.php.
 * NICHT von Hand aendern — Aenderungen gehoeren in die Projektchronik,
 * aus der diese Datei bei jedem Paketbau neu entsteht.
 *
 * Enthaelt die 5 juengsten Versionen mit anwenderrelevanten
 * Aenderungen. Die vollstaendige Liste steht unter
 * https://palindrom.de/valusafe/
 */

return [
    [
        'version' => '4.9.11',
        'date' => '2026-12-11',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Docker: Im Container fehlten die Schutzdateien der Ordner für Bilder und Belege. Belege waren dadurch nicht nur über ValuSafe, sondern auch direkt über ihre Adresse abrufbar – die Dateinamen sind zufällig und nicht zu erraten, wer sie nicht kennt, kam also nicht heran. Der Container legt die Schutzdateien jetzt bei jedem Start an, auch in bestehenden Installationen. Installationen auf einem Webspace haben die Schutzdateien seit 4.9.1.',
                'text_en' => 'Docker: the protection files of the folders for images and receipts were missing in the container. Receipts could therefore be retrieved not only through ValuSafe but also directly by their address – the file names are random and cannot be guessed, so nobody who did not know them could get at them. The container now writes the protection files at every start, including existing installations. Installations on web space have had the protection files since 4.9.1.'
            ],
            [
                'type' => 'feature',
                'public' => true,
                'text' => 'Docker: eigene Compose-Datei für Synology (docker/synology/docker-compose.yml). Bilder, Belege, Sicherungen und Datenbank liegen dort in sichtbaren Ordnern, die File Station und Hyper Backup erfassen.',
                'text_en' => 'Docker: a separate compose file for Synology (docker/synology/docker-compose.yml). Images, receipts, backups and the database live in visible folders that File Station and Hyper Backup can reach.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Die Anmeldeseite zeigt den Untertitel „Inventarverwaltung für Wertgegenstände“ jetzt in der eingestellten Sprache. Bisher stand er bei allen Sprachen auf Deutsch, weil die Einrichtung ihn fest in die Konfiguration geschrieben hat. Ein selbst eingetragener Untertitel bleibt unverändert.',
                'text_en' => 'The sign-in page now shows its subtitle “Inventory management for valuables” in the selected language. Until now it appeared in German for every language, because the setup wrote it into the configuration. A subtitle you entered yourself stays as it is.'
            ],
            [
                'type' => 'feature',
                'public' => true,
                'text' => 'Die FAQ und Facts & Features gibt es jetzt auch auf Englisch. Unter „Hilfe & Informationen“ öffnet ValuSafe bei englischer Oberfläche die englische Fassung; bei anderen Sprachen ebenfalls, mit dem Hinweis, dass sie englisch ist. Die beiden Benutzerhandbücher sind weiterhin nur auf Deutsch.',
                'text_en' => 'The FAQ and Facts & Features are now also available in English. Under “Help & information”, ValuSafe opens the English version when the interface is in English; for other languages too, with a note that it is in English. The two user manuals are still available in German only.'
            ]
        ]
    ],
    [
        'version' => '4.9.10',
        'date' => '2026-12-08',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Beträge, Zahlen und Daten stehen jetzt in der Schreibweise der eingestellten Sprache – auf Englisch zum Beispiel €53,107.00 und 22/12/2026, auf Französisch 53 107,00 € – in der Liste, im Dashboard, in den Exporten und in der Verwaltung. Bisher galt überall die deutsche Schreibweise. Im Dashboard steht „Kaufpreis“ statt der Abkürzung „EK:“, übersetzt in alle Sprachen. Die Kopfzeile der Verwaltung heißt jetzt „Admin“ statt „Dashboard“, und im QR-Generator ist die Auswahl der Ausgabe nicht mehr abgeschnitten.',
                'text_en' => 'Amounts, numbers and dates now follow the selected language – in English, for example, €53,107.00 and 22/12/2026, in French 53 107,00 € – in the list, on the dashboard, in exports and in the admin area. Until now German notation was used everywhere. The dashboard shows “Purchase price” instead of the German abbreviation “EK:”. The admin area header now reads “Admin” instead of “Dashboard”, and the output choice in the QR generator is no longer cut off.'
            ]
        ]
    ],
    [
        'version' => '4.9.9',
        'date' => '2026-12-07',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Fünf Minuten bevor die Anmeldung wegen Untätigkeit endet, fragt ValuSafe nach, ob du angemeldet bleiben willst; wer auf der Seite tippt oder klickt, bleibt ohnehin angemeldet – lange Formulare gehen nicht mehr verloren. Fehler in Formularen stehen jetzt direkt am betroffenen Feld und sind übersetzt, und wer beim Bearbeiten einen Fehler macht, behält seine Eingaben. Meldungen nach dem Speichern werden vorgelesen, die Seiten „Passwort zurücksetzen“ und der Duplikat-Hinweis sind übersetzt.',
                'text_en' => 'Accessibility: five minutes before your sign-in ends for inactivity, ValuSafe asks whether you want to stay signed in; typing or clicking on the page keeps you signed in anyway – long forms are no longer lost. Form errors now appear next to the field concerned and are translated, and a mistake while editing no longer discards what you entered. Messages after saving are announced, and the “reset password” page and the duplicate notice are translated.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit im Verwaltungsbereich: Die Seiten Wiederherstellen und Login-Security sowie Hinweise auf der Startseite sind jetzt übersetzt. Für Sprachen, in denen der Verwaltungsbereich englisch erscheint (alle außer Deutsch und Englisch), ist der englische Text jetzt als englisch ausgezeichnet – Screenreader lesen ihn mit der richtigen Aussprache vor.',
                'text_en' => 'Accessibility in the admin area: the restore and login security pages and notices on the start page are now translated. For languages in which the admin area appears in English (all except German and English), the English text is now marked as English, so screen readers read it with the right pronunciation.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit im Verwaltungsbereich: Bei anderen Sprachen als Deutsch und Englisch ist die Verwaltung jetzt durchgehend englisch, auch Navigation, Knöpfe und Spaltenköpfe; bisher standen dort englische Texte neben Texten in der eingestellten Sprache. Die Seite Rechtevergabe folgt jetzt ebenfalls der Sprache der Verwaltung. Der Vorderbereich bleibt in der eingestellten Sprache.',
                'text_en' => 'Accessibility in the admin area: for languages other than German and English the admin area is now entirely in English, including navigation, buttons and column headings; until now English texts stood next to texts in the selected language. The permissions page now also follows the language of the admin area. The rest of the app stays in the selected language.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Fehlermeldungen beim Hochladen von Bildern und Dateien, beim Speichern und auf der Seite Rechtevergabe erscheinen jetzt in der eingestellten Sprache, ebenso die E-Mail zum Zurücksetzen des Passworts. Die Seite Zugriff verweigert gibt ihre Sprache an.',
                'text_en' => 'Accessibility: error messages when uploading images and files, when saving and on the permissions page now appear in the selected language, as does the password reset email. The access denied page now declares its language.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Auf schmalen Handys werden Menübeschriftungen, Kategorien und Dateinamen umbrochen statt abgeschnitten, und der Hilfe-Knopf in der Verwaltung verdeckt nicht mehr „Mehr“. Breite Tabellen lassen sich mit der Tastatur scrollen. Im Theme Midnight sind einige Beschriftungen und Knöpfe besser lesbar (Schnellerfassung, Aktivitäts-Log, Rechtevergabe, Öffentlicher Link), dazu die Versionsübersicht in allen Themes.',
                'text_en' => 'Accessibility: on narrow phones, menu labels, categories and file names now wrap instead of being cut off, and the help button in the admin area no longer covers “More”. Wide tables can be scrolled with the keyboard. In the Midnight theme some labels and buttons are easier to read (quick entry, activity log, permissions, public link), as is the version history in all themes.'
            ]
        ]
    ],
    [
        'version' => '4.9.8',
        'date' => '2026-12-07',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Fehlermeldungen in Formularen werden jetzt vorgelesen und bekommen den Fokus, über jedem Formular steht, was das Sternchen bedeutet. Die Anmeldung mit zweitem Faktor und die Seite „Passwort vergessen“ sind übersetzt; ein Code aus der App darf Leerzeichen enthalten. Die Spalten der Liste lassen sich per Tastatur sortieren, die Diagramme der Statistik haben eine Beschreibung und die Werte als Tabelle. Im dunklen Theme Midnight waren einige Kästen auf den Seiten Backup, Wiederherstellen und QR-Codes kaum lesbar – behoben, ebenso blasse Grautöne im Aktivitäts-Log. Die installierte App lässt sich wieder ins Querformat drehen.',
                'text_en' => 'Accessibility: form errors are now announced and receive focus, and every form says what the asterisk means. The two-factor sign-in and the “forgot password” page are translated; a code from the app may contain spaces. List columns can be sorted with the keyboard, and the statistics charts have a description and their values as a table. In the dark Midnight theme some boxes on the backup, restore and QR code pages were hard to read – fixed, as were pale greys in the activity log. The installed app can be turned to landscape again.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Alles, was bisher nur durch Ziehen ging, hat jetzt Knöpfe – die eigene Reihenfolge der Liste (▲ ▼ in der Tabellenansicht), die Spalten im Spalten-Manager, die Reihenfolge der Bilder (◀ ▶) sowie Verschieben und Zoomen beim Zuschneiden. Auswahlfelder in der Liste, auf der Seite QR-Codes und in den Protokollen wechseln die Seite erst mit „Anwenden“ bzw. „Anzeigen“, ein neues Profilbild wird erst mit „Hochladen“ gespeichert. Auf dem Handy sind die Knöpfe auf den Bildern (Hauptbild, Zuschneiden, Löschen) jetzt sichtbar. Wer auf Seite 2 oder später die eigene Reihenfolge änderte, brachte bisher die Reihenfolge durcheinander – behoben.',
                'text_en' => 'Accessibility: everything that could only be done by dragging now has buttons – the custom order of the list (▲ ▼ in table view), the columns in the column manager, the order of images (◀ ▶), and moving and zooming when cropping. Drop-down lists in the item list, on the QR code page and in the logs only change the page after “Apply” or “Show”, and a new profile picture is only saved after “Upload”. On phones the buttons on images (main image, crop, delete) are now visible. Changing the custom order on page 2 or later used to mix up the order – fixed.'
            ]
        ]
    ],
    [
        'version' => '4.9.7',
        'date' => '2026-12-07',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Jede Seite hat jetzt genau eine Hauptüberschrift mit dem Seitentitel, und die Überschriften darunter folgen ohne Sprünge aufeinander – in der Verwaltung, im Dashboard, in den Einstellungen und auf den übrigen Seiten. Wer mit einem Screenreader arbeitet, kann so über die Überschriften gezielt durch eine Seite springen. Am Aussehen ändert sich nichts.',
                'text_en' => 'Accessibility: every page now has exactly one main heading with the page title, and the headings below it follow on without skipping levels – in the admin area, on the dashboard, in the settings and on the other pages. Screen reader users can thus jump through a page by its headings. Nothing changes in how the pages look.'
            ],
            [
                'type' => 'feature',
                'public' => true,
                'text' => 'Ältere Änderungen: die vollständige Liste steht unter https://palindrom.de/valusafe/'
            ]
        ]
    ]
];
