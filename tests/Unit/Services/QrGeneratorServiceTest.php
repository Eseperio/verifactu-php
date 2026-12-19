<?php

declare(strict_types=1);

namespace eseperio\verifactu\tests\Unit;

use BaconQrCode\Writer;
use eseperio\verifactu\models\InvoiceCancellation;
use eseperio\verifactu\models\InvoiceId;
use eseperio\verifactu\models\InvoiceRecord;
use eseperio\verifactu\models\InvoiceSubmission;
use eseperio\verifactu\services\QrGeneratorService;
use eseperio\verifactu\Verifactu;
use PHPUnit\Framework\TestCase;

class QrGeneratorServiceTest extends TestCase
{
    /**
     * Test that the URL has only the four parameters of the AEAT specification,
     * using the example in its section 4.
     */
    public function testBuildQrContent(): void
    {
        $invoice = $this->createInvoice('12345678&G33', 241.4);
        $expected = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR'
            . '?nif=89890001K&numserie=12345678%26G33&fecha=01-01-2024&importe=241.40';

        $this->assertSame($expected, $this->buildQrContent($invoice));

        // The hash is not part of the URL
        $invoice->hash = 'abcdef1234567890';
        $this->assertSame($expected, $this->buildQrContent($invoice));
    }

    /**
     * Test that the amount always has a dot and two decimals.
     */
    public function testBuildQrContentFormatsAmount(): void
    {
        $this->assertStringEndsWith('&importe=1234567.80', $this->buildQrContent($this->createInvoice('F1', 1234567.8)));
        $this->assertStringEndsWith('&importe=-123.45', $this->buildQrContent($this->createInvoice('F1', -123.45)));
        $this->assertStringEndsWith('&importe=100.00', $this->buildQrContent($this->createInvoice('F1', 100)));
    }

    /**
     * Test that YYYY-MM-DD dates are converted to DD-MM-YYYY, as in the XML.
     */
    public function testBuildQrContentFormatsDate(): void
    {
        $invoice = $this->createInvoice();
        $invoice->getInvoiceId()->issueDate = '2024-01-31';

        $this->assertStringContainsString('&fecha=31-01-2024&', $this->buildQrContent($invoice));
    }

    /**
     * Test that cancellations, which have no amount, are rejected.
     */
    public function testBuildQrContentRejectsCancellations(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->buildQrContent(new InvoiceCancellation());
    }

    /**
     * Test that the QrGeneratorService::getFileExtension method returns the correct extension.
     */
    public function testGetFileExtension(): void
    {
        // Use reflection to access the protected method
        $reflectionClass = new \ReflectionClass(QrGeneratorService::class);
        $method = $reflectionClass->getMethod('getFileExtension');
        $method->setAccessible(true);

        // Test GD renderer
        $result = $method->invoke(null, QrGeneratorService::RENDERER_GD);
        $this->assertEquals('.png', $result);

        // Test Imagick renderer
        $result = $method->invoke(null, QrGeneratorService::RENDERER_IMAGICK);
        $this->assertEquals('.png', $result);

        // Test SVG renderer
        $result = $method->invoke(null, QrGeneratorService::RENDERER_SVG);
        $this->assertEquals('.svg', $result);

        // Test default case
        $result = $method->invoke(null, 'unknown');
        $this->assertEquals('.png', $result);
    }

    /**
     * Test that the QrGeneratorService::createWriter method creates the correct writer.
     */
    public function testCreateWriter(): void
    {
        // Use reflection to access the protected method
        $reflectionClass = new \ReflectionClass(QrGeneratorService::class);
        $method = $reflectionClass->getMethod('createWriter');
        $method->setAccessible(true);

        // Test GD renderer
        $writer = $method->invoke(null, QrGeneratorService::RENDERER_GD, 300);
        $this->assertInstanceOf(Writer::class, $writer);

        // Test Imagick renderer
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped('Imagick extension is not installed; skipping Imagick renderer test. Install ext-imagick to run this part.');
        }
        $writer = $method->invoke(null, QrGeneratorService::RENDERER_IMAGICK, 300);
        $this->assertInstanceOf(Writer::class, $writer);

        // Test SVG renderer
        $writer = $method->invoke(null, QrGeneratorService::RENDERER_SVG, 300);
        $this->assertInstanceOf(Writer::class, $writer);

        // Test invalid renderer
        $this->expectException(\RuntimeException::class);
        $method->invoke(null, 'invalid', 300);
    }

    /**
     * Test the main generateQr method with default parameters.
     */
    public function testGenerateQrWithDefaultParameters(): void
    {
        $invoice = $this->createInvoice();

        // Call the method with default parameters
        $baseUrl = 'https://example.com/verify';
        $result = QrGeneratorService::generateQr($invoice, $baseUrl);

        // Verify the result is a string (binary data)
        $this->assertIsString($result);
        // Verify it's not empty
        $this->assertNotEmpty($result);
    }

    /**
     * Test the generateQr method with file destination.
     */
    public function testGenerateQrWithFileDestination(): void
    {
        $invoice = $this->createInvoice();

        // Call the method with file destination
        $baseUrl = 'https://example.com/verify';
        $result = QrGeneratorService::generateQr(
            $invoice,
            $baseUrl,
            QrGeneratorService::DESTINATION_FILE
        );

        // Verify the result is a string (file path)
        $this->assertIsString($result);
        // Verify it's a file path
        $this->assertStringContainsString('/qr_', $result);
        $this->assertStringEndsWith('.png', $result);
        // Verify the file exists
        $this->assertFileExists($result);

        // Clean up
        if (file_exists($result)) {
            unlink($result);
        }
    }

    /**
     * Test the generateQr method with SVG renderer.
     */
    public function testGenerateQrWithSvgRenderer(): void
    {
        $invoice = $this->createInvoice();

        // Call the method with SVG renderer
        $baseUrl = 'https://example.com/verify';
        $result = QrGeneratorService::generateQr(
            $invoice,
            $baseUrl,
            QrGeneratorService::DESTINATION_STRING,
            300,
            QrGeneratorService::RENDERER_SVG
        );

        // Verify the result is a string (SVG data)
        $this->assertIsString($result);
        // Verify it contains SVG tags
        $this->assertStringContainsString('<svg', $result);
        $this->assertStringContainsString('</svg>', $result);
    }

    /**
     * Test the generateQr method with different resolutions.
     */
    public function testGenerateQrWithDifferentResolutions(): void
    {
        $invoice = $this->createInvoice();
        $baseUrl = 'https://example.com/verify';

        // Generate QR with small resolution
        $smallQr = QrGeneratorService::generateQr(
            $invoice,
            $baseUrl,
            QrGeneratorService::DESTINATION_STRING,
            100
        );

        // Generate QR with large resolution
        $largeQr = QrGeneratorService::generateQr(
            $invoice,
            $baseUrl,
            QrGeneratorService::DESTINATION_STRING,
            300
        );

        // Verify both are strings
        $this->assertIsString($smallQr);
        $this->assertIsString($largeQr);

        // The larger resolution should produce a larger file
        $this->assertGreaterThan(strlen($smallQr), strlen($largeQr));
    }

    private function createInvoice(string $seriesNumber = 'FACT-001', float|int $totalAmount = 121.0): InvoiceSubmission
    {
        $invoiceId = new InvoiceId();
        $invoiceId->issuerNif = '89890001K';
        $invoiceId->seriesNumber = $seriesNumber;
        $invoiceId->issueDate = '01-01-2024';

        $invoice = new InvoiceSubmission();
        $invoice->setInvoiceId($invoiceId);
        $invoice->totalAmount = $totalAmount;

        return $invoice;
    }

    private function buildQrContent(InvoiceRecord $record): string
    {
        $method = new \ReflectionMethod(QrGeneratorService::class, 'buildQrContent');
        $method->setAccessible(true);

        return $method->invoke(null, $record, Verifactu::QR_VERIFICATION_URL_TEST);
    }
}
