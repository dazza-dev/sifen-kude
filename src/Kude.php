<?php

namespace DazzaDev\SifenKude;

use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use DazzaDev\SifenKude\Exceptions\KudeException;
use DazzaDev\SifenKude\Support\DocumentReader;
use DOMDocument;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Dompdf\Options;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Renders the KuDE (graphic representation) of a signed DE as PDF or HTML.
 */
class Kude
{
    public const A4 = 'a4';

    public const TICKET = 'ticket';

    /**
     * Ticket without item and tax detail (MT §13.7)
     */
    public const SUMMARY = 'summary';

    /**
     * Ticket width in points (80 mm)
     */
    public const TICKET_WIDTH = 226.77;

    private DOMDocument $document;

    private string $format = self::A4;

    private ?string $logo = null;

    /**
     * @param  DOMDocument|string  $signedXml  Signed rDE with gCamFuFD
     */
    public function __construct(DOMDocument|string $signedXml)
    {
        $this->document = $signedXml instanceof DOMDocument ? $signedXml : $this->load($signedXml);
    }

    /**
     * Set the format: a4, ticket (80 mm) or summary (80 mm without item detail)
     */
    public function setFormat(string $format): self
    {
        if (! in_array($format, [self::A4, self::TICKET, self::SUMMARY], true)) {
            throw new KudeException("Unsupported KuDE format: {$format}");
        }

        $this->format = $format;

        return $this;
    }

    /**
     * Set the issuer logo from a local PNG, JPEG or GIF file
     */
    public function setLogo(string $path): self
    {
        $content = is_file($path) ? file_get_contents($path) : false;
        $info = $content === false ? false : getimagesizefromstring($content);

        if ($content === false || $info === false || ! in_array($info['mime'], ['image/png', 'image/jpeg', 'image/gif'], true)) {
            throw new KudeException("Invalid logo image: {$path}");
        }

        $this->logo = 'data:'.$info['mime'].';base64,'.base64_encode($content);

        return $this;
    }

    /**
     * KuDE as HTML
     */
    public function toHtml(): string
    {
        $data = (new DocumentReader($this->document))->read();

        $twig = new Environment(new FilesystemLoader(__DIR__.'/Views'), ['autoescape' => 'html', 'strict_variables' => true]);

        return $twig->render(($this->format === self::A4 ? self::A4 : self::TICKET).'.html.twig', [
            ...$data,
            'summary' => $this->format === self::SUMMARY,
            'logo' => $this->logo,
            'qr' => $this->qr($data['qr_url']),
        ]);
    }

    /**
     * KuDE as PDF content
     */
    public function render(): string
    {
        $html = $this->toHtml();

        if ($this->format !== self::A4) {
            $bottom = 0.0;
            $this->pdf($html, 14400, function (Frame $frame) use (&$bottom) {
                [, $y, , $height] = $frame->get_border_box();
                $bottom = max($bottom, (float) $y + (float) $height);
            });

            return (string) $this->pdf($html, $bottom + 12)->output();
        }

        $pdf = $this->pdf($html);
        $pdf->getCanvas()->page_text(500, 815, 'Página {PAGE_NUM}/{PAGE_COUNT}', $pdf->getFontMetrics()->getFont('helvetica'), 7);

        return (string) $pdf->output();
    }

    /**
     * Write the PDF to a file
     */
    public function save(string $path): void
    {
        if (file_put_contents($path, $this->render()) === false) {
            throw new KudeException("Unable to write the KuDE: {$path}");
        }
    }

    /**
     * Render the HTML with dompdf, A4 or 80 mm wide with the given height
     *
     * @param  ?callable(Frame): void  $onFrame  Called after each frame is rendered
     */
    private function pdf(string $html, ?float $height = null, ?callable $onFrame = null): Dompdf
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('helvetica');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper($height === null ? 'A4' : [0, 0, self::TICKET_WIDTH, $height]);
        if ($onFrame !== null) {
            $dompdf->setCallbacks([['event' => 'end_frame', 'f' => $onFrame]]);
        }
        $dompdf->render();

        return $dompdf;
    }

    /**
     * QR image of the dCarQR URL as a PNG data URI
     */
    private function qr(string $url): string
    {
        $options = new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'scale' => 6,
            'quietzoneSize' => 2,
            'outputBase64' => true,
        ]);

        return (new QRCode($options))->render($url);
    }

    /**
     * Load the signed XML without network access
     */
    private function load(string $xml): DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            throw new KudeException('Invalid XML content.');
        }

        return $document;
    }
}
