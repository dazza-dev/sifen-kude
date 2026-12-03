<?php

namespace DazzaDev\SifenKude\Support;

use DazzaDev\SifenKude\Exceptions\KudeException;
use DOMDocument;
use DOMNode;
use DOMXPath;

/**
 * Reads a signed rDE and returns the KuDE data, already formatted for display.
 */
class DocumentReader
{
    public const NAMESPACE = 'http://ekuatia.set.gov.py/sifen/xsd';

    public const SELF_INVOICE = 4;

    public const CREDIT_NOTE = 5;

    public const DEBIT_NOTE = 6;

    public const DELIVERY_NOTE = 7;

    private DOMXPath $xpath;

    private bool $guarani;

    public function __construct(DOMDocument $document)
    {
        $this->xpath = new DOMXPath($document);
        $this->xpath->registerNamespace('s', self::NAMESPACE);

        if ($this->value('/s:rDE/s:DE/@Id') === '') {
            throw new KudeException('The XML is not an rDE with a CDC.');
        }
        if ($this->value('/s:rDE/s:gCamFuFD/s:dCarQR') === '') {
            throw new KudeException('The XML has no QR (gCamFuFD/dCarQR); generate the KuDE from the signed XML.');
        }

        $this->guarani = in_array($this->value('//s:gOpeCom/s:cMoneOpe'), ['', 'PYG'], true);
    }

    /**
     * KuDE data
     */
    public function read(): array
    {
        $type = (int) $this->value('//s:gTimb/s:iTiDE');
        $cdc = $this->value('/s:rDE/s:DE/@Id');
        $qrUrl = $this->value('/s:rDE/s:gCamFuFD/s:dCarQR');

        return [
            'type' => $type,
            'title' => $this->value('//s:gTimb/s:dDesTiDE'),
            'number' => implode('-', [
                $this->value('//s:gTimb/s:dEst'),
                $this->value('//s:gTimb/s:dPunExp'),
                $this->value('//s:gTimb/s:dNumDoc'),
            ]),
            'serie' => $this->value('//s:gTimb/s:dSerieNum'),
            'cdc' => Format::cdc($cdc),
            'qr_url' => $qrUrl,
            'consult_url' => str_contains($qrUrl, '/consultas-test/')
                ? 'https://ekuatia.set.gov.py/consultas-test/'
                : 'https://ekuatia.set.gov.py/consultas/',
            'emission_date' => Format::date($this->value('//s:gDatGralOpe/s:dFeEmiDE')),
            'stamp' => [
                'number' => $this->value('//s:gTimb/s:dNumTim'),
                'start_date' => Format::date($this->value('//s:gTimb/s:dFeIniT')),
            ],
            'issuer' => $this->issuer(),
            'operation' => $this->operation(),
            'receiver' => $this->receiver(),
            'items' => $this->items($type),
            'has_iva' => $this->nodes('//s:gCamItem/s:gCamIVA') !== [],
            'totals' => $this->totals(),
            'note_reason' => $this->value('//s:gCamNCDE/s:dDesMotEmi'),
            'associated' => $this->associated(),
            'seller' => $type === self::SELF_INVOICE ? $this->seller() : null,
            'delivery' => $type === self::DELIVERY_NOTE ? $this->delivery() : null,
            'transport' => $this->transport(),
            'info' => array_values(array_filter([
                $this->value('//s:gOpeDE/s:dInfoFisc'),
                $this->value('//s:gOpeDE/s:dInfoEmi'),
                $this->value('/s:rDE/s:gCamFuFD/s:dInfAdic'),
            ])),
        ];
    }

    /**
     * Issuer data (D1)
     */
    private function issuer(): array
    {
        return [
            'name' => $this->value('//s:gEmis/s:dNomEmi'),
            'fantasy_name' => $this->value('//s:gEmis/s:dNomFanEmi'),
            'ruc' => $this->value('//s:gEmis/s:dRucEm').'-'.$this->value('//s:gEmis/s:dDVEmi'),
            'address' => $this->join([$this->value('//s:gEmis/s:dDirEmi'), $this->value('//s:gEmis/s:dNumCas')], ' Nº '),
            'city' => $this->value('//s:gEmis/s:dDesCiuEmi'),
            'phone' => $this->value('//s:gEmis/s:dTelEmi'),
            'email' => $this->value('//s:gEmis/s:dEmailE'),
            'activities' => array_map(
                fn (DOMNode $node) => $this->value('s:dDesActEco', $node),
                $this->nodes('//s:gEmis/s:gActEco')
            ),
        ];
    }

    /**
     * Operation data: condition, currency and transaction type
     */
    private function operation(): array
    {
        return [
            'condition' => $this->value('//s:gCamCond/s:dDCondOpe'),
            'credit' => $this->value('//s:gCamCond/s:iCondOpe') === '2',
            'installments' => $this->value('//s:gPagCred/s:dCuotas'),
            'term' => $this->value('//s:gPagCred/s:dPlazoCre'),
            'currency' => $this->value('//s:gOpeCom/s:cMoneOpe'),
            'exchange_rate' => Format::number($this->value('//s:gOpeCom/s:dTiCam')),
            'transaction_type' => $this->value('//s:gOpeCom/s:dDesTipTra'),
        ];
    }

    /**
     * Receiver data (D2)
     */
    private function receiver(): array
    {
        $ruc = $this->value('//s:gDatRec/s:dRucRec');

        return [
            'name' => $this->value('//s:gDatRec/s:dNomRec'),
            'document_label' => $ruc !== '' ? 'RUC' : ($this->value('//s:gDatRec/s:dDTipIDRec') ?: 'Documento de identidad'),
            'document' => $ruc !== ''
                ? $ruc.'-'.$this->value('//s:gDatRec/s:dDVRec')
                : $this->value('//s:gDatRec/s:dNumIDRec'),
            'address' => $this->join([$this->value('//s:gDatRec/s:dDirRec'), $this->value('//s:gDatRec/s:dNumCasRec')], ' Nº '),
            'city' => $this->value('//s:gDatRec/s:dDesCiuRec'),
            'phone' => $this->value('//s:gDatRec/s:dTelRec') ?: $this->value('//s:gDatRec/s:dCelRec'),
            'email' => $this->value('//s:gDatRec/s:dEmailRec'),
        ];
    }

    /**
     * Items with the sale value split into exempt, 5% and 10% columns
     */
    private function items(int $type): array
    {
        $items = [];
        foreach ($this->nodes('//s:gDtipDE/s:gCamItem') as $node) {
            $total = (float) $this->value('s:gValorItem/s:gValorRestaItem/s:dTotOpeItem', $node);
            $affectation = $this->value('s:gCamIVA/s:iAfecIVA', $node);
            $rate = $this->value('s:gCamIVA/s:dTasaIVA', $node);

            $taxed = match ($affectation) {
                '1' => $total,
                '4' => $total * (float) $this->value('s:gCamIVA/s:dPropIVA', $node) / 100,
                default => 0.0,
            };

            $items[] = [
                'code' => $this->value('s:dCodInt', $node),
                'description' => $this->value('s:dDesProSer', $node),
                'unit' => $this->value('s:dDesUniMed', $node),
                'quantity' => Format::number($this->value('s:dCantProSer', $node)),
                'unit_price' => $type === self::DELIVERY_NOTE ? '' : $this->amount($this->value('s:gValorItem/s:dPUniProSer', $node)),
                'discount' => $this->amount($this->nonZero($this->value('s:gValorItem/s:gValorRestaItem/s:dDescItem', $node))),
                'total' => $this->amount((string) $total),
                'exempt' => $this->amount((string) ($total - $taxed)),
                'rate5' => $this->amount((string) ($rate === '5' ? $taxed : 0)),
                'rate10' => $this->amount((string) ($rate === '10' ? $taxed : 0)),
                'info' => $this->value('s:dInfItem', $node),
            ];
        }

        return $items;
    }

    /**
     * Subtotals, totals and VAT settlement (F), or null when the DE has none
     */
    private function totals(): ?array
    {
        if ($this->nodes('//s:gTotSub') === []) {
            return null;
        }

        $total = $this->value('//s:gTotSub/s:dTotGralOpe');
        $totalGs = $this->value('//s:gTotSub/s:dTotalGs') ?: ($this->guarani ? $total : '');

        return [
            'exempt' => $this->amount((string) ((float) $this->value('//s:gTotSub/s:dSubExe') + (float) $this->value('//s:gTotSub/s:dSubExo'))),
            'rate5' => $this->amount($this->value('//s:gTotSub/s:dSub5')),
            'rate10' => $this->amount($this->value('//s:gTotSub/s:dSub10')),
            'subtotal' => $this->amount($this->value('//s:gTotSub/s:dTotOpe')),
            'discount' => $this->amount($this->nonZero($this->value('//s:gTotSub/s:dDescTotal'))),
            'advance' => $this->amount($this->nonZero($this->value('//s:gTotSub/s:dAnticipo'))),
            'rounding' => $this->amount($this->nonZero($this->value('//s:gTotSub/s:dRedon'))),
            'total' => $this->amount($total),
            'total_gs' => Format::amount($totalGs),
            'iva5' => Format::amount($this->value('//s:gTotSub/s:dIVA5') ?: '0', $this->guarani),
            'iva10' => Format::amount($this->value('//s:gTotSub/s:dIVA10') ?: '0', $this->guarani),
            'iva' => Format::amount($this->value('//s:gTotSub/s:dTotIVA') ?: '0', $this->guarani),
        ];
    }

    /**
     * Associated documents (H): electronic by CDC or printed by stamp and number
     */
    private function associated(): array
    {
        return array_map(function (DOMNode $node) {
            $cdc = $this->value('s:dCdCDERef', $node);

            return [
                'type' => $this->value('s:dDesTipDocAso', $node),
                'cdc' => $cdc !== '' ? Format::cdc($cdc) : '',
                'stamp' => $this->value('s:dNTimDI', $node),
                'number' => $this->join([
                    $this->value('s:dEstDocAso', $node),
                    $this->value('s:dPExpDocAso', $node),
                    $this->value('s:dNumDocAso', $node),
                ], '-'),
                'document_type' => $this->value('s:dDTipoDocAso', $node),
                'date' => Format::date($this->value('s:dFecEmiDI', $node)),
                'certificate_type' => $this->value('s:dDesTipCons', $node),
                'certificate_number' => $this->value('s:dNumCons', $node),
                'control_number' => $this->value('s:dNumControl', $node),
                'retention_number' => $this->value('s:dNumComRet', $node),
            ];
        }, $this->nodes('//s:gCamDEAsoc'));
    }

    /**
     * Seller of a self-invoice (gCamAE)
     */
    private function seller(): array
    {
        return [
            'nature' => $this->value('//s:gCamAE/s:dDesNatVen'),
            'name' => $this->value('//s:gCamAE/s:dNomVen'),
            'document_label' => $this->value('//s:gCamAE/s:dDTipIDVen'),
            'document' => $this->value('//s:gCamAE/s:dNumIDVen'),
            'address' => $this->join([$this->value('//s:gCamAE/s:dDirVen'), $this->value('//s:gCamAE/s:dNumCasVen')], ' Nº '),
            'city' => $this->value('//s:gCamAE/s:dDesCiuVen'),
            'transaction_place' => $this->join([$this->value('//s:gCamAE/s:dDirProv'), $this->value('//s:gCamAE/s:dDesCiuProv')], ', '),
        ];
    }

    /**
     * Delivery note data (gCamNRE)
     */
    private function delivery(): array
    {
        return [
            'reason' => $this->value('//s:gCamNRE/s:dDesMotEmiNR'),
            'responsible' => $this->value('//s:gCamNRE/s:dDesRespEmiNR'),
            'km' => Format::number($this->value('//s:gCamNRE/s:dKmR')),
            'invoice_date' => Format::date($this->value('//s:gCamNRE/s:dFecEm')),
        ];
    }

    /**
     * Transport data (gTransp), or null when the DE has none
     */
    private function transport(): ?array
    {
        if ($this->nodes('//s:gTransp') === []) {
            return null;
        }

        $place = fn (DOMNode $node, string $suffix) => [
            'address' => $this->join([
                $this->value("s:dDirLoc{$suffix}", $node),
                $this->value("s:dNumCas{$suffix}", $node),
            ], ' Nº '),
            'city' => $this->join([
                $this->value("s:dDesCiu{$suffix}", $node),
                $this->value("s:dDesDep{$suffix}", $node),
            ], ', '),
        ];

        $departure = $this->nodes('//s:gTransp/s:gCamSal')[0] ?? null;
        $carrier = $this->nodes('//s:gTransp/s:gCamTrans')[0] ?? null;

        return [
            'type' => $this->value('//s:gTransp/s:dDesTipTrans'),
            'modality' => $this->value('//s:gTransp/s:dDesModTrans'),
            'start_date' => Format::date($this->value('//s:gTransp/s:dIniTras')),
            'end_date' => Format::date($this->value('//s:gTransp/s:dFinTras')),
            'destination_country' => $this->value('//s:gTransp/s:dDesPaisDest'),
            'departure' => $departure === null ? null : $place($departure, 'Sal'),
            'deliveries' => array_map(fn (DOMNode $node) => $place($node, 'Ent'), $this->nodes('//s:gTransp/s:gCamEnt')),
            'vehicles' => array_map(fn (DOMNode $node) => [
                'type' => $this->value('s:dTiVehTras', $node),
                'brand' => $this->value('s:dMarVeh', $node),
                'identification' => $this->value('s:dNroIDVeh', $node),
                'plate' => $this->value('s:dNroMatVeh', $node),
                'flight' => $this->value('s:dNroVuelo', $node),
            ], $this->nodes('//s:gTransp/s:gVehTras')),
            'carrier' => $carrier === null ? null : [
                'name' => $this->value('s:dNomTrans', $carrier),
                'document' => $this->value('s:dRucTrans', $carrier) !== ''
                    ? 'RUC '.$this->value('s:dRucTrans', $carrier).'-'.$this->value('s:dDVTrans', $carrier)
                    : $this->join([$this->value('s:dDTipIDTrans', $carrier), $this->value('s:dNumIDTrans', $carrier)], ' '),
                'driver' => $this->value('s:dNomChof', $carrier),
                'driver_document' => $this->value('s:dNumIDChof', $carrier),
                'address' => $this->value('s:dDomFisc', $carrier),
            ],
        ];
    }

    /**
     * Amount in the operation currency
     */
    private function amount(?string $value): string
    {
        return Format::amount($value, $this->guarani);
    }

    /**
     * The value, or null when it is zero
     */
    private function nonZero(string $value): ?string
    {
        return (float) $value == 0.0 ? null : $value;
    }

    /**
     * Join the non-empty parts
     *
     * @param  string[]  $parts
     */
    private function join(array $parts, string $separator): string
    {
        return implode($separator, array_filter($parts, fn (string $part) => $part !== '' && $part !== '0'));
    }

    /**
     * Trimmed string value of an XPath expression
     */
    private function value(string $query, ?DOMNode $context = null): string
    {
        return trim((string) $this->xpath->evaluate("string({$query})", $context));
    }

    /**
     * Nodes matched by an XPath expression
     *
     * @return DOMNode[]
     */
    private function nodes(string $query): array
    {
        return iterator_to_array($this->xpath->query($query) ?: [], false);
    }
}
