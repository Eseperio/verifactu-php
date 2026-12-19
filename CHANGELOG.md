# Changelog

## [Unreleased]

### AEAT 2026 compatibility (v1.2.1, 23/02/2026)

- **[NL/PN] Netherlands country code**: The AEAT updated the internal denomination for
  Netherlands from 'Holanda' to 'Países Bajos' (AEAT v1.2.1, 23/02/2026). The ISO 3166-1
  alpha-2 code **'NL'** remains the correct value for `OtherID::$countryCode`. No migration
  needed; existing integrations using `'NL'` for Netherlands continue to work. See updated
  documentation in `OtherID::$countryCode`.

- **[QR] URL parameters**: The QR URL now has the four parameters that the AEAT requires (`nif`, `numserie`,
  `fecha` and `importe`). Before, it had `num` instead of `numserie`, no `importe`, and an extra `huella`.
  QR codes can only be generated for `InvoiceSubmission` records.

- **[FechaFinVeriFactu]** Support for the optional `FechaFinVeriFactu` field (AEAT validation
  31.1.3) has been added:
  - New property `$fechaFinVeriFactu` on `InvoiceRecord` (available on both `InvoiceSubmission`
    and `InvoiceCancellation`). Accepted format: `DD-MM-YYYY` representing December 31st of
    the current or previous year (e.g. `'31-12-2025'`).
  - `InvoiceSerializer::wrapXmlWithRegFactuStructure()` accepts a new optional `$fechaFinVeriFactu`
    parameter and serialises `<sf:RemisionVoluntaria><sf:FechaFinVeriFactu>` when set.
  - `VerifactuService::registerInvoice()` and `cancelInvoice()` automatically pass the value
    from the record to the wrapper.

- Add setters for all complex properties. For collection properties, `add` method is provided. If properties are more
  than 3, it expects an object as parameter, otherwise it expects properties as parameters.
- Added models for all dependant schemas.
- Added support for choosing which engine to use for QrCode generation.
- Added support for changing the size of the QrCode.
- QrGeneratorService now can either return qr as string or save it to a file.
- No longer encode the QrCode as base64 by default, you should do it by yourself if you need it.
