<?php

declare(strict_types=1);

namespace eseperio\verifactu\services;

use eseperio\verifactu\models\EventRecord;
use eseperio\verifactu\models\InvoiceResponse;

/**
 * Service responsible for submitting system events (RegistroEvento)
 * to the AEAT Verifactu event endpoint.
 */
class EventDispatcherService
{
    /**
     * Dispatches an event to AEAT, signing and sending the event XML,
     * then parsing the response.
     *
     * @param array $config (Required: wsdl, certPath, certPassword)
     * @return InvoiceResponse
     * @throws \SoapFault
     */
    public static function dispatch(EventRecord $event, array $config)
    {
        // 1. Validate event
        $validation = $event->validate();

        if (!empty($validation)) {
            throw new \InvalidArgumentException('EventRecord validation failed: ' . print_r($validation, true));
        }

        // 2. Serialize event to XML
        $xml = self::buildEventXml($event);

        // 3. Sign XML
        $signedXml = XmlSignerService::signXml($xml, $config['certPath'], $config['certPassword']);

        // 4. Create SOAP client usando PEM temporal compatible
        $soapPemPath = CertificateManagerService::createSoapCompatiblePemTemp($config['certPath'], $config['certPassword']);
        $client = SoapClientFactoryService::createSoapClient($config['wsdl'], $soapPemPath, $config['certPassword']);

        // 5. Call AEAT web service for event submission
        $params = ['RegistroEvento' => $signedXml];
        $responseXml = $client->__soapCall('EventosSIF', [$params]);

        // 6. Parse AEAT response (same as for invoice responses)
        return ResponseParserService::parseInvoiceResponse($responseXml);
    }

    /**
     * Serializes an EventRecord to AEAT-compliant RegistroEvento XML.
     *
     * @return string XML string
     */
    protected static function buildEventXml(EventRecord $event): string|false
    {
        $doc = new \DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;

        // Root node <RegistroEvento>
        $registroEvento = $doc->createElement('RegistroEvento');

        // <IDVersion>
        $registroEvento->appendChild(self::createTextElement($doc, 'IDVersion', $event->versionId));

        // <Evento> (required, array)
        if (!empty($event->eventData) && is_array($event->eventData)) {
            $evento = $doc->createElement('Evento');

            foreach ($event->eventData as $key => $value) {
                // Si el valor es un array anidado, expandir (ejemplo para subnodos)
                if (is_array($value)) {
                    $subNode = $doc->createElement($key);

                    foreach ($value as $subKey => $subValue) {
                        $subNode->appendChild(self::createTextElement($doc, $subKey, $subValue));
                    }
                    $evento->appendChild($subNode);
                } else {
                    $evento->appendChild(self::createTextElement($doc, $key, $value));
                }
            }
            $registroEvento->appendChild($evento);
        }

        $doc->appendChild($registroEvento);

        return $doc->saveXML();
    }

    /**
     * Creates an element with a text value.
     * The $value argument of DOMDocument::createElement() is not escaped: a value with "&" ends up empty or altered.
     */
    private static function createTextElement(\DOMDocument $doc, string $name, string $value): \DOMElement
    {
        $element = $doc->createElement($name);
        $element->textContent = $value;

        return $element;
    }
}
