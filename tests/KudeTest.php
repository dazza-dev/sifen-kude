<?php

namespace DazzaDev\SifenKude\Tests;

use chillerlan\QRCode\QRCode;
use DazzaDev\SifenKude\Exceptions\KudeException;
use DazzaDev\SifenKude\Kude;
use DazzaDev\SifenKude\Support\Format;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KudeTest extends TestCase
{
    /**
     * Signed fixture XML
     */
    private function fixture(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/Fixtures/'.$name.'.xml');
    }

    /**
     * Value of an XPath expression on a fixture
     */
    private function xmlValue(string $name, string $query): string
    {
        $document = new DOMDocument;
        $document->loadXML($this->fixture($name));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('s', 'http://ekuatia.set.gov.py/sifen/xsd');

        return (string) $xpath->evaluate("string({$query})");
    }

    /**
     * Fixture names with each format
     *
     * @return array<string, array{string, string}>
     */
    public static function documents(): array
    {
        $cases = [];
        foreach (['invoice', 'self-invoice', 'credit-note', 'debit-note', 'delivery-note'] as $name) {
            foreach ([Kude::A4, Kude::TICKET] as $format) {
                $cases["{$name} {$format}"] = [$name, $format];
            }
        }

        return $cases;
    }

    #[DataProvider('documents')]
    public function test_renders_a_single_page_pdf(string $name, string $format): void
    {
        $pdf = (new Kude($this->fixture($name)))->setFormat($format)->render();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertSame(1, preg_match_all('/\/Type\s*\/Page\b(?!s)/', $pdf));

        $width = $format === Kude::A4 ? '595.28' : '226.77';
        $this->assertMatchesRegularExpression('/\/MediaBox \[0\.000 0\.000 '.preg_quote($width, '/').'/', $pdf);
    }

    public function test_invoice_html_has_the_required_fields(): void
    {
        $html = (new Kude($this->fixture('invoice')))->toHtml();

        $cdc = $this->xmlValue('invoice', '/s:rDE/s:DE/@Id');
        $this->assertStringContainsString('KuDE de Factura electrónica', $html);
        $this->assertStringContainsString(Format::cdc($cdc), $html);
        $this->assertStringContainsString('https://ekuatia.set.gov.py/consultas-test/', $html);
        $this->assertStringContainsString('001-001-0000001', $html);
        $this->assertStringContainsString('80069563-1', $html);
        $this->assertStringContainsString('Timbrado Nº:</span> 12345678', $html);
        $this->assertStringContainsString('01-01-2026', $html);
        $this->assertStringContainsString('02-12-2026 10:15:30', $html);
        $this->assertStringContainsString('80000001-3', $html);
        $this->assertStringContainsString('Plazo:</span> 30 días', $html);
        $this->assertStringContainsString('1.095.000', $html);
        $this->assertStringContainsString('TOTAL IVA: 94.719', $html);
        $this->assertStringContainsString('ESTE DOCUMENTO ES UNA REPRESENTACIÓN GRÁFICA DE UN DOCUMENTO ELECTRÓNICO (XML)', $html);
    }

    public function test_xml_content_is_escaped(): void
    {
        $html = (new Kude($this->fixture('invoice')))->toHtml();

        $this->assertStringContainsString('Disco duro &lt;SSD&gt; &quot;1TB&quot;', $html);
        $this->assertStringContainsString('Cliente &amp; Hijos S.A.', $html);
        $this->assertStringNotContainsString('<SSD>', $html);
    }

    public function test_qr_image_encodes_the_dcarqr_url(): void
    {
        $html = (new Kude($this->fixture('invoice')))->toHtml();

        $this->assertSame(1, preg_match('/src="data:image\/png;base64,([^"]+)" alt="QR"/', $html, $match));

        $decoded = (new QRCode)->readFromBlob((string) base64_decode($match[1]));
        $this->assertSame($this->xmlValue('invoice', '//s:gCamFuFD/s:dCarQR'), (string) $decoded);
    }

    public function test_self_invoice_has_no_iva_columns(): void
    {
        $html = (new Kude($this->fixture('self-invoice')))->toHtml();

        $this->assertStringContainsString('DATOS DEL VENDEDOR', $html);
        $this->assertStringContainsString('Juan Pérez', $html);
        $this->assertStringContainsString('Constancia de no ser contribuyente', $html);
        $this->assertStringContainsString('TOTAL A PAGAR:', $html);
        $this->assertStringNotContainsString('LIQUIDACIÓN IVA', $html);
    }

    public function test_notes_show_the_reason_and_associated_cdc(): void
    {
        $html = (new Kude($this->fixture('credit-note')))->toHtml();

        $this->assertStringContainsString('Motivo de emisión:</span> Devolución', $html);
        $this->assertStringContainsString('CDC '.Format::cdc($this->xmlValue('credit-note', '//s:gCamDEAsoc/s:dCdCDERef')), $html);
    }

    public function test_delivery_note_shows_transport_without_prices(): void
    {
        $html = (new Kude($this->fixture('delivery-note')))->toHtml();

        $this->assertStringContainsString('DATOS DEL TRASLADO', $html);
        $this->assertStringContainsString('ABC1234', $html);
        $this->assertStringContainsString('Transportes S.A.', $html);
        $this->assertStringContainsString('Kilómetros estimados de recorrido:</span> 25', $html);
        $this->assertStringNotContainsString('Precio unitario', $html);
        $this->assertStringNotContainsString('TOTAL DE LA OPERACIÓN', $html);
    }

    public function test_summary_ticket_has_no_item_or_tax_detail(): void
    {
        $kude = (new Kude($this->fixture('invoice')))->setFormat(Kude::SUMMARY);
        $html = $kude->toHtml();

        $this->assertStringContainsString('Cantidad total de ítems</td><td class="num">3</td>', $html);
        $this->assertStringContainsString('1.095.000', $html);
        $this->assertStringNotContainsString('INF012', $html);
        $this->assertStringNotContainsString('Liquidación del IVA', $html);
        $this->assertStringStartsWith('%PDF-', $kude->render());
    }

    public function test_logo_is_embedded(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'kude-logo');
        $image = imagecreatetruecolor(10, 10);
        imagepng($image, $path);

        try {
            $html = (new Kude($this->fixture('invoice')))->setLogo($path)->toHtml();
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('<img class="logo" src="data:image/png;base64,', $html);
    }

    public function test_invalid_input_is_rejected(): void
    {
        $unsigned = preg_replace('/<gCamFuFD>.*<\/gCamFuFD>/s', '', $this->fixture('invoice'));

        foreach ([
            'no QR' => fn () => (new Kude((string) $unsigned))->toHtml(),
            'not XML' => fn () => new Kude('no es xml'),
            'format' => fn () => (new Kude($this->fixture('invoice')))->setFormat('a5'),
            'logo' => fn () => (new Kude($this->fixture('invoice')))->setLogo(__FILE__),
        ] as $case => $callback) {
            try {
                $callback();
                $this->fail("Accepted: {$case}.");
            } catch (KudeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_formats(): void
    {
        $this->assertSame('1.095.000', Format::amount('1095000'));
        $this->assertSame('1.234,50', Format::amount('1234.5', false));
        $this->assertSame('1,5', Format::number('1.5000'));
        $this->assertSame('10', Format::number('10'));
        $this->assertSame('02-12-2026 10:15:30', Format::date('2026-12-02T10:15:30'));
        $this->assertSame('01-01-2026', Format::date('2026-01-01'));
        $this->assertSame('0180 0695 6310 0100 1000 0001 2202 6120 2112 3456 7893', Format::cdc('01800695631001001000000122026120211234567893'));
    }
}
