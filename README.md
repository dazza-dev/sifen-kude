# SIFEN KuDE 🇵🇾

Paquete para generar el KuDE (representación gráfica en PDF con código QR) de los documentos electrónicos del SIFEN (Paraguay) a partir del XML firmado.

Soporta Factura, Autofactura, Nota de crédito, Nota de débito y Nota de remisión, en formato A4 y cinta de papel (80 mm).

## Instalación

```bash
composer require dazza-dev/sifen-kude
```

Requiere la extensión `gd`.

## Uso

```php
use DazzaDev\SifenKude\Kude;

$kude = new Kude($signedXml); // rDE firmado con gCamFuFD/dCarQR (string o DOMDocument)

$pdf = $kude->render();                    // A4, string PDF
$kude->setFormat(Kude::TICKET)->save('/ruta/kude.pdf'); // cinta de 80 mm
$kude->setFormat(Kude::SUMMARY)->render();  // cinta resumen: sin detalle de ítems ni impuestos (MT §13.7)
$kude->setLogo('/ruta/logo.png');          // logo del emisor (PNG, JPEG o GIF local)
$html = $kude->toHtml();                   // HTML usado para el PDF
```

Se genera desde el XML firmado, no desde los datos de origen, para poder imprimir también documentos recibidos.

## Contenido (MT §13)

- Encabezado: emisor, RUC, timbrado, fecha de inicio de vigencia, tipo y número de documento.
- Datos generales y del receptor: fecha y hora de emisión, condición de venta, cuotas o plazo, moneda, tipo de cambio, tipo de transacción.
- Ítems con valor de venta en exentas, 5% y 10%; subtotales, total, total en guaraníes y liquidación de IVA.
- Según el tipo: documentos asociados, motivo de la nota, vendedor de la autofactura (sin columnas de IVA), datos del traslado, vehículos y transportista de la nota de remisión.
- QR del campo `dCarQR`, URL de consulta y CDC en grupos de 4.
- `dInfoFisc`, `dInfoEmi` y `dInfAdic` como información de interés del emisor.

El contenido del XML se escapa al armar el HTML y dompdf no accede a recursos remotos.

## Tests

```bash
composer test
composer analyse
```

Los fixtures de `tests/Fixtures` son XML firmados con un certificado autofirmado y generados con `sifen-py`.

## Contribuciones

Contribuciones son bienvenidas. Si encuentras algún error o tienes ideas para mejoras, por favor abre un issue o envía un pull request. Asegúrate de seguir las guías de contribución.

## Autor

SIFEN KuDE fue creado por [DAZZA](https://github.com/dazza-dev).

## Licencia

Este proyecto está licenciado bajo la [Licencia MIT](https://opensource.org/licenses/MIT).
