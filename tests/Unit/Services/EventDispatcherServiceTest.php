<?php

namespace eseperio\verifactu\tests\Unit\Services;

use eseperio\verifactu\models\EventRecord;
use eseperio\verifactu\services\EventDispatcherService;
use PHPUnit\Framework\TestCase;

class EventDispatcherServiceTest extends TestCase
{
    /**
     * Values with XML special characters must reach the XML unchanged.
     */
    public function testSpecialCharactersAreKept(): void
    {
        $name = 'Pérez & Hijos <S.L.> &amp; "Cía"';
        $event = new EventRecord();
        $event->versionId = '1.0';
        $event->eventData = [
            'ObligadoEmision' => ['NombreRazon' => $name],
            'OtrosDatosDelEvento' => $name,
        ];

        $method = new \ReflectionMethod(EventDispatcherService::class, 'buildEventXml');
        $method->setAccessible(true);
        $dom = new \DOMDocument();
        $dom->loadXML($method->invoke(null, $event));

        $this->assertSame('1.0', $dom->getElementsByTagName('IDVersion')->item(0)->textContent);
        $this->assertSame($name, $dom->getElementsByTagName('NombreRazon')->item(0)->textContent);
        $this->assertSame($name, $dom->getElementsByTagName('OtrosDatosDelEvento')->item(0)->textContent);
    }
}
