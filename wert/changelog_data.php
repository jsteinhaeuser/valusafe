<?php
/**
 * changelog_data.php — Auslieferungsfassung
 *
 * Erzeugt am 07.12.2026 10:35 von bin/changelog_export.php.
 * NICHT von Hand aendern — Aenderungen gehoeren in die Projektchronik,
 * aus der diese Datei bei jedem Paketbau neu entsteht.
 *
 * Enthaelt die 5 juengsten Versionen mit anwenderrelevanten
 * Aenderungen. Die vollstaendige Liste steht unter
 * https://palindrom.de/valusafe/
 */

return [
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
            ]
        ]
    ],
    [
        'version' => '4.9.6',
        'date' => '2026-11-29',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Sicherheit: Die Seiten Aktivitäts-Log und System-Logs übernahmen Filterangaben aus der Adresse ungeprüft in die Seite. Über einen präparierten Link ließ sich so fremdes Skript im angemeldeten Browser ausführen. Die Angaben werden jetzt geprüft und sicher ausgegeben.',
                'text_en' => 'Security: the activity log and system log pages copied filter values from the address into the page without checking them. A crafted link could thereby run foreign script in the signed-in browser. The values are now checked and safely escaped.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Handy: Auf schmalen Bildschirmen (etwa 320 bis 390 Pixel) ragte die obere Leiste über den Rand hinaus, der Export-Knopf war abgeschnitten. Name und Versionsnummer werden dort jetzt wie vorgesehen ausgeblendet, Suche, Profil und Export passen wieder in die Zeile. (Die Änderung am Knopf „Schnellerfassung“ in 4.9.5 betraf diese Leiste nicht – der Knopf ist auf dem Handy ohnehin ausgeblendet.)',
                'text_en' => 'Phone: on narrow screens (around 320 to 390 pixels) the top bar ran past the edge and the export button was cut off. Name and version number are now hidden there as intended, so search, profile and export fit on one line again. (The change to the “Quick entry” button in 4.9.5 did not affect this bar – the button is hidden on phones anyway.)'
            ]
        ]
    ],
    [
        'version' => '4.9.5',
        'date' => '2026-11-26',
        'entries' => [
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Update-Seite: Scheitert die Versionsabfrage, nennt die Meldung jetzt den Grund (etwa „palindrom.de antwortet mit Status 404“) statt „Antwort größer als angekündigt“. Die Meldungen der Update-Seite erscheinen jetzt in der eingestellten Sprache, bisher immer auf Deutsch.',
                'text_en' => 'Update page: if the version check fails, the message now names the reason (such as “palindrom.de answers with status 404”) instead of “answer larger than announced”. The messages of the update page now appear in the selected language; until now they were always in German.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Export-Menü und Hilfefenster lassen sich jetzt vollständig mit der Tastatur bedienen – der Fokus springt beim Öffnen hinein, die Pfeiltasten wechseln im Export-Menü den Eintrag, Esc schließt und kehrt zum Knopf zurück. Der Zurück-Pfeil oben und der Schließen-Knopf der Hilfe haben jetzt einen Namen für Screenreader, die Versicherungsseite einen eigenen Seitentitel, und eine fehlgeschlagene Anmeldung wird von Screenreadern sofort angesagt.',
                'text_en' => 'Accessibility: the export menu and the help window can now be used entirely with the keyboard – focus moves into them when they open, the arrow keys move through the export menu, Esc closes and returns to the button. The back arrow at the top and the close button of the help window now have a name for screen readers, the insurance page has its own page title, and a failed sign-in is announced by screen readers right away.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Bilder: Die Reihenfolge, die man beim Bearbeiten durch Ziehen der Bilder festlegt, wird jetzt gespeichert. Bisher sah es nur so aus – nach dem Neuladen stand wieder die alte Reihenfolge da.',
                'text_en' => 'Images: the order you set by dragging the images while editing an item is now saved. Until now it only looked that way – after reloading, the old order was back.'
            ],
            [
                'type' => 'fix',
                'public' => true,
                'text' => 'Barrierefreiheit: Beim Bearbeiten lassen sich die Bilder jetzt auch mit der Tastatur vergrößern; die Großansicht ist für Screenreader als Fenster erkennbar, und Esc führt zurück zum Bild. Übersicht, Neu, Bearbeiten, Einstellungen und Versicherungen haben eine Hauptüberschrift für Screenreader. Auf sehr schmalen Bildschirmen wird der Knopf „Schnell“ oben nicht mehr abgeschnitten.',
                'text_en' => 'Accessibility: while editing, images can now also be enlarged with the keyboard; the large view is recognisable as a window for screen readers, and Esc returns to the image. Overview, new item, edit, settings and insurance now have a main heading for screen readers. On very narrow screens the “Quick” button at the top is no longer cut off.'
            ],
            [
                'type' => 'feature',
                'public' => true,
                'text' => 'Ältere Änderungen: die vollständige Liste steht unter https://palindrom.de/valusafe/'
            ]
        ]
    ]
];
