-- Testdaten fuer die axe-Pruefung im Docker-Workflow (.github/workflows/docker.yml).
-- Nur fuer den frischen CI-Container: zwei Raeume, zwei Kategorien, eine
-- Versicherung, drei Gegenstaende - einer mit langem Namen ohne Leerzeichen,
-- damit der Umbruch bei 320 px etwas zu tun hat. Die IDs beginnen bei 1,
-- die Pruefung oeffnet edit.php?id=1 und manage_documents.php?id=1.
INSERT INTO raeume (name) VALUES ('Wohnzimmer'), ('Arbeitszimmer');
INSERT INTO kategorien (name) VALUES ('Elektronik'), ('Buecher');
INSERT INTO versicherungen (name) VALUES ('Hausrat');
INSERT INTO wertsachen (name, kategorie_id, raum_id, kaufdatum, preis, erstellt_von, gelistet_am, versicherung_id, hersteller, seriennummer)
VALUES
  ('Notebook, 14 Zoll', 1, 2, '2024-03-01', 1299.00, 'admin', CURDATE(), 1, 'Beispiel', 'SN-12345'),
  ('Fahrrad', NULL, 1, '2022-06-15', 850.00, 'admin', CURDATE(), NULL, NULL, NULL),
  ('Uebergabeprotokoll_export_pdf_handover_Langername_ohne_Leerzeichen', 2, 1, NULL, 25.00, 'admin', CURDATE(), NULL, NULL, NULL);
