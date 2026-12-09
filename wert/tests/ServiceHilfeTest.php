<?php

namespace Tests;

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../service_helpers.php';

/**
 * Menue "Hilfe & Informationen" (service_helpers.php): Sprachfassungen der
 * PDFs (4.9.11) - FAQ_en.pdf ersetzt im Menue FAQ.pdf, ohne "(in German)".
 */
class ServiceHilfeTest extends TestCase
{
    private string $dir;
    private array $sitzungVorher = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/valusafe-service-' . getmypid() . '-' . mt_rand() . '/';
        mkdir($this->dir);
        foreach (['FAQ.pdf', 'FAQ_en.pdf', 'Benutzerhandbuch.pdf', 'about.md', 'about_en.md'] as $f) {
            file_put_contents($this->dir . $f, 'x');
        }
        $this->sitzungVorher = $_SESSION ?? [];
        $GLOBALS['translations'] = require __DIR__ . '/../lang/en.php';
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '*') ?: []);
        rmdir($this->dir);
        $_SESSION = $this->sitzungVorher;
        unset($GLOBALS['translations']);
    }

    public function testSprachfassungErkenntMdUndPdf(): void
    {
        $this->assertTrue(vsServiceIstSprachfassung('FAQ_en.pdf'));
        $this->assertTrue(vsServiceIstSprachfassung('erste_schritte_fr.md'));
        $this->assertFalse(vsServiceIstSprachfassung('FAQ.pdf'));
        $this->assertFalse(vsServiceIstSprachfassung('Facts_Features.pdf'));
    }

    public function testPdfDateiJeSprache(): void
    {
        $this->assertSame('FAQ.pdf', vsServicePdfDatei($this->dir, 'FAQ.pdf', 'de'));
        $this->assertSame('FAQ_en.pdf', vsServicePdfDatei($this->dir, 'FAQ.pdf', 'en'));
        $this->assertSame('FAQ_en.pdf', vsServicePdfDatei($this->dir, 'FAQ.pdf', 'fr'), 'ohne _fr gilt Englisch');
        $this->assertSame('Benutzerhandbuch.pdf', vsServicePdfDatei($this->dir, 'Benutzerhandbuch.pdf', 'en'), 'ohne _en die deutsche');
    }

    public function testMenueEnglisch(): void
    {
        $_SESSION['lang'] = 'en';
        $liste = array_column(vsServiceDateien($this->dir), null, 'file');
        $this->assertArrayHasKey('FAQ_en.pdf', $liste);
        $this->assertArrayNotHasKey('FAQ.pdf', $liste, 'nur ein Eintrag je Dokument');
        $this->assertArrayNotHasKey('about_en.md', $liste);
        if (function_exists('t')) {
            $this->assertStringNotContainsString('in German', $liste['FAQ_en.pdf']['label']);
            $this->assertStringContainsString('in German', $liste['Benutzerhandbuch.pdf']['label']);
        }
    }

    public function testMenueDeutsch(): void
    {
        $_SESSION['lang'] = 'de';
        $dateien = array_column(vsServiceDateien($this->dir), 'file');
        $this->assertContains('FAQ.pdf', $dateien);
        $this->assertNotContains('FAQ_en.pdf', $dateien);
    }
}
