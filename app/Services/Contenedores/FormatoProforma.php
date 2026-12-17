<?php

namespace App\Services\Contenedores;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class FormatoProforma
{
    // Posiciones y textos de las plantillas. Tarifas y volúmenes siempre provienen del período.
    private const PLANTILLAS = [
        'PERROS Y GATOS' => [
            'centro' => 'PERROS Y GATOS', 'hoja' => '{P}_PERROS_Y_GATO', 'neto' => 19,
            'filas' => [
                14 => ['GO001', 'GASTO OPERACIONAL (CONTENEDOR ESTANDAR)'],
            ],
        ],
        'CAMPOS DE CHILE' => [
            'centro' => 'LTS CAMPOS DE CHILE', 'hoja' => 'CAMPOS DE CHILE', 'neto' => 22,
            'filas' => [
                14 => ['CTN001', 'CONTENEDORES ESTANDAR'],
                15 => ['CTN002', 'CONTENEDORES DOBLES'],
                16 => ['ACE001', 'ACEITES'],
                17 => ['PAS001', 'PASTAS'],
                18 => ['CNT003', 'CONTENEDOR > 5000 CAJAS'],
            ],
        ],
        'EL PENON' => [
            'centro' => 'EL PEÑON', 'hoja' => 'Recepcion', 'neto' => 35,
            'filas' => [
                14 => ['ACE001', 'ACEITE'],
                15 => ['ACE002', 'ACEITE'],
                16 => ['ACE003', 'ACEITE'],
                17 => ['CNT001', 'CONTENEDOR ESTANDAR'],
                18 => ['CNT002', 'CONTENEDOR DOBLE'],
                19 => ['CNT003', 'CONTENEDOR >5000 CAJAS'],
                20 => ['CNT004', 'CONTENEDOR >10 ÍTEMS'],
                21 => ['PAS001', 'PASTAS'],
                22 => ['PAS002', 'PASTAS'],
                23 => ['AHL001', 'APOYO HAULER'],
                24 => ['AHL002', 'APOYO HAULER'],
                25 => ['ETI001', 'ETIQUETADO X CAJA'],
                26 => ['DESV001', 'DESVALIJADO'],
                27 => ['CNT010', 'CONTENEDOR COMPARTIDO CON MG'],
                28 => ['BRTR001', 'DESCARGA BH/TR'],
                29 => ['RMCT001', 'REMANEJO COBRADO COMO CONTENEDOR'],
                30 => ['REP001', 'ADICIONALES X PALLET'],
                31 => ['CNT000', 'DÍAS SIN ARRIBO DE CONTENEDOR (TURNOS)'],
            ],
        ],
        'QUILICURA' => [
            'centro' => 'LTS QUILICURA', 'hoja' => 'LTS_QUILICURA', 'neto' => 28,
            'filas' => [
                14 => ['GO001', 'CONTENEDORES ESTANDAR'],
                15 => ['GO002', 'CONTENEDORES ESTANDAR FERIADO'],
                16 => ['GO003', 'CONTENEDORES DOBLE (VOLUMEN DE CAJAS)'],
                17 => ['GO004', 'CONTENEDORES CARNES (CAJAS)'],
                18 => ['GO005', 'CONTENEDORES CARNES (CAJAS DOBLES)'],
                19 => ['GO006', 'REPALETIZADO POR PALLET'],
                20 => ['GO007', 'CONTENEDOR COMPENSACION'],
                21 => ['GO008', 'DESCARGA BH/TR'],
                22 => ['GO009', 'DESCARGA BH/TR (FERIADO/DOMINGO)'],
                23 => ['GO010', 'CONTENEDORES DOBLE'],
                24 => ['GO011', 'CONTENEDOR >4.000 CAJAS'],
                25 => ['G0000', 'DÍAS SIN ARRIBO DE CONTENEDOR (TURNOS)'],
            ],
        ],
        'LA VARA' => [
            'centro' => 'MAERSK LA VARA', 'hoja' => '{P}_MAERSK_LA_VARA', 'neto' => 18,
            'filas' => [
                14 => ['GO001', 'GASTO OPERACIONAL'],
            ],
        ],
        'MATTEL' => [
            'centro' => 'MAERSK MATTEL', 'hoja' => '{P}_MAERSK_MATTEL', 'neto' => 19,
            'filas' => [
                14 => ['MAERSK MATTEL', 'GASTO OPERACIONAL (Contenedor Estandar)'],
                15 => ['MAERSK MATTEL', 'GASTO OPERACIONAL (Contenedor Doble)'],
            ],
        ],
        'E-COMMERCE' => [
            'centro' => 'LTS QUILICURA', 'hoja' => 'Ecomerce', 'neto' => 31,
            'filas' => [
                14 => ['ACE001', 'ACEITE'],
                15 => ['ACE002', 'ACEITE'],
                16 => ['CNT001', 'CONTENEDOR ESTANDAR'],
                17 => ['CNT002', 'CONTENEDOR DOBLE'],
                18 => ['CNT003', 'CONTENEDOR >5000 CAJAS'],
                19 => ['CNT004', 'CONTENEDOR >10 ÍTEMS'],
                20 => ['PAS001', 'PASTAS'],
                21 => ['AHL001', 'APOYO HAULER'],
                22 => ['AHL002', 'APOYO HAULER'],
                23 => ['ETI001', 'ETIQUETADO X CAJA'],
                24 => ['DESV001', 'DESVALIJADO'],
                25 => ['CNT010', 'CONTENEDOR COMPARTIDO CON MG'],
                26 => ['BRTR001', 'DESCARGA BH/TR'],
                27 => ['REP001', 'ADICIONALES X PALLET'],
                28 => ['G0000', 'DÍAS SIN ARRIBO DE CONTENEDOR (TURNOS)'],
            ],
        ],
        'DHL GLOBAL' => [
            'centro' => 'DHL GLOBAL', 'hoja' => '{P}_DHL_GLOBAL', 'neto' => 19,
            'filas' => [
                14 => ['GO001', 'GASTO OPERACIONAL (CONTENEDOR ESTANDAR)'],
                15 => ['GO003', 'GASTO OPERACIONAL (CONTENEDOR DOBLE)'],
                16 => ['GO002', 'GASTO OPERACIONAL (CONTENEDOR ESTANDAR + REMANEJO DE MERCADERIA)'],
            ],
        ],
    ];

    public static function plantilla(string $grupo, string $prefijo): array
    {
        $grupo = Str::upper(Str::ascii(trim($grupo)));
        foreach (self::PLANTILLAS as $clave => $plantilla) {
            if ($grupo === $clave || str_contains(" $grupo ", " $clave ")) {
                $plantilla['hoja'] = str_replace('{P}', $prefijo, $plantilla['hoja']);
                $plantilla['grupo'] = $clave;

                return $plantilla;
            }
        }

        return [];
    }

    public static function posicion(array $plantilla, string $codigo, string $item): ?int
    {
        $grupo = $plantilla['grupo'] ?? '';
        if ($grupo === 'MATTEL') {
            return ['CNT001' => 14, 'CNT002' => 15][$codigo] ?? null;
        }
        if (in_array($grupo, ['DHL GLOBAL', 'PERROS Y GATOS', 'LA VARA'], true)) {
            $item = ['CNT001' => 'GO001', 'CNT002' => 'GO003'][$codigo] ?? $item;
        } elseif ($grupo === 'CAMPOS DE CHILE') {
            $item = ['CNT001' => 'CTN001', 'CNT002' => 'CTN002'][$codigo] ?? $item;
        } elseif ($codigo === 'CNT000' && in_array($grupo, ['QUILICURA', 'E-COMMERCE'], true)) {
            $item = 'G0000';
        }
        foreach ($plantilla['filas'] ?? [] as $fila => [$etiqueta]) {
            if ($etiqueta === $item) {
                return $fila;
            }
        }

        return null;
    }

    public static function cabecera(Libro $libro, Worksheet $hoja, array $f, array $plantilla, string $cliente, int $total): void
    {
        $mes = CarbonImmutable::parse($f['periodo'].'-01')->locale('es');
        $hoja->getStyle('B3:F13')->getFont()->setName('Calibri')->setSize(10);
        $hoja->mergeCells('B3:C3');
        $libro->fila($hoja, 3, ['PROFORMA '.mb_strtoupper($mes->translatedFormat('F Y')), null, null, 'Fecha emisión', now()->format('d-m-Y')], 2);
        $libro->fila($hoja, 4, ['Proforma', $f['prefijo'].$mes->format('Y')], 5);
        $libro->fila($hoja, 7, ['Datos del cliente', null, null, 'Datos de empresa'], 2);
        $libro->fila($hoja, 8, ['NOMBRE CLIENTE', $cliente === 'WM' ? 'WALMART' : $cliente, null,
            'NOMBRE', 'SERVICIOS DE ASESORIAS A EMPRESAS LIMITADA [SAEP]'], 2);
        $libro->fila($hoja, 9, ['CENTRO DE DISTRIBUCIÓN', $plantilla['centro'] ?? $f['centro'], null, 'RUT', '77742320-7'], 2);
        $libro->fila($hoja, 10, ['ÁREA', 'RECEPCIÓN'], 2);
        $hoja->getStyle('B3')->getFont()->setSize(15)->setBold(true);
        $hoja->getStyle('B7:F7')->getFont()->setBold(true)->setUnderline(true);
        $hoja->getStyle('F8')->getAlignment()->setShrinkToFit(true);
        $hoja->getRowDimension(3)->setRowHeight(24);
        $hoja->getRowDimension(9)->setRowHeight(28);
        $hoja->getStyle('B9:C9')->getAlignment()->setWrapText(true);
        $libro->titulo($hoja, 'B11:F11', "Vista previa · $total registros · ".$f['estado'].' · '.$f['desde'].' al '.$f['hasta'], '0B776F');
        $libro->encabezado($hoja, ['ITEM', 'DESCRIPCIÓN', 'Cantidad', 'Precio unitario', 'Total'], 13, 2);
        $libro->banda($hoja, 'B13:F13', '8EA9DB');
        $hoja->getStyle('B13:F13')->getFont()->getColor()->setRGB('101828');
        $hoja->getStyle('B13:F13')->getAlignment()->setHorizontal('center');
    }

    public static function terminar(Worksheet $hoja, int $n, int $neto, int $total): void
    {
        $hoja->getStyle("B14:F$n")->getFont()->setSize(10);
        $hoja->getStyle("B14:B$n")->getAlignment()->setHorizontal('center');
        $hoja->getStyle("D14:D$n")->getAlignment()->setHorizontal('center');
        $hoja->getStyle("E$neto:F$total")->getFont()->setBold(true)->setSize(12);
        $hoja->getStyle("B13:F$n")->getBorders()->getOutline()->setBorderStyle('thin');
        for ($i = 14; $i <= $n; ++$i) {
            if (mb_strlen((string) $hoja->getCell("C$i")->getValue()) > 35) {
                $hoja->getRowDimension($i)->setRowHeight(32);
            }
        }
        $hoja->getPageSetup()->setPrintArea("B2:F$total")->setOrientation('portrait')->setFitToWidth(1)->setFitToHeight(1);
        $hoja->setShowGridlines(false);
    }
}
