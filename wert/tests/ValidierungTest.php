<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../helpers.php';

/**
 * Fehler je Feld, uebersetzt (WCAG 3.3.1, 3.3.3; 4.9.9).
 * Bis 4.9.8 lieferte validateWertsachenData() eine Liste fester deutscher Texte.
 */
class ValidierungTest extends TestCase
{
    private function daten(array $aenderung = []): array
    {
        return array_merge(['name' => 'Notebook', 'preis' => 10, 'kaufdatum' => ''], $aenderung);
    }

    public function testGueltigeDatenOhneFehler(): void
    {
        $this->assertSame([], validateWertsachenData($this->daten(['kaufdatum' => '2024-03-15'])));
    }

    public function testFehlerTragenDenFeldnamen(): void
    {
        $f = validateWertsachenData($this->daten(['name' => '', 'preis' => -1, 'kaufdatum' => '2024-02-30']));
        $this->assertSame(['name', 'preis', 'kaufdatum'], array_keys($f));
    }

    public function testZuLangerNameNurEinFehler(): void
    {
        $f = validateWertsachenData($this->daten(['name' => str_repeat('ä', 256)]));
        $this->assertCount(1, $f);
        $this->assertArrayHasKey('name', $f);
        // 255 Zeichen mit Umlauten sind erlaubt (mb_strlen statt strlen)
        $this->assertSame([], validateWertsachenData($this->daten(['name' => str_repeat('ä', 255)])));
    }

    public function testUebersetzungWirdVerwendet(): void
    {
        $GLOBALS['translations']['val_name_required'] = 'Please enter a name.';
        try {
            $f = validateWertsachenData($this->daten(['name' => '']));
            $this->assertSame('Please enter a name.', $f['name']);
        } finally {
            unset($GLOBALS['translations']['val_name_required']);
        }
    }

    public function testFeldAttributeUndText(): void
    {
        $f = ['preis' => 'Der Preis darf nicht negativ sein.'];
        $this->assertSame(' aria-invalid="true" aria-describedby="fehler-preis"', vsFeldFehlerAttr($f, 'preis'));
        $this->assertSame('', vsFeldFehlerAttr($f, 'name'));
        $this->assertStringContainsString('id="fehler-preis"', vsFeldFehlerText($f, 'preis'));
        $this->assertSame('', vsFeldFehlerText($f, 'name'));
    }

    public function testSammelmeldungVerlinktFelder(): void
    {
        $html = showErrorMessages(['preis' => 'Preis <falsch>', 0 => 'Upload fehlgeschlagen']);
        $this->assertStringContainsString('<a href="#preis">Preis &lt;falsch&gt;</a>', $html);
        $this->assertStringContainsString('<li>Upload fehlgeschlagen</li>', $html);
        $this->assertStringContainsString('role="alert"', $html);
    }
}
