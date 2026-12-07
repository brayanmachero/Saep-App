<?php

namespace App\Support;

/** Archivo vigente PDR: desde 07/12/2026 también recibe recuperaciones históricas. */
class PdrArchiveCatalog
{
    public const VERSION = '2026-12';
    public const START = '2026-12-01';

    public static function forms(): array
    {
        // Carpeta, fecha, CD, partes del nombre (después de la fecha), export preferido.
        return [
            '973785' => ['PDR Preliminares Accidentes SST', 'fecha_del_accidente', ['centro_de_trabajo', 'cd'], [['nombre_del_lesionado', 'nombre_trabajador']], null],
            '1179842' => ['SOP Carta de Compromiso', 'fecha', ['centro_de_distribucion', 'cd'], [['nombre_trabajador_observado']], '1772192'],
            '973784' => ['SOP Charlas SST', 'fecha_de_actividad_', ['lugar_de_la_capacitacion'], [['nombre_sop_relator', 'nombre_relator_'], ['titulo_actividad']], '1438365'],
            '997877' => ['PDR Declaraciones SST', 'fecha_y_hora1', ['centro_de_distribucion'], [['nombre_trabajador2']], null],
            '973787' => ['SOP Inspecciones SST', 'fecha_', ['centro_de_distribucion', 'cd'], [['atributo', 'inspeccion_efectuada_por_'], ['areas_inspeccionadas_']], '1783604'],
            '1200400' => ['PDR Investigación de Eventos SST', 'fecha_del_accidente', ['cd', 'centro_de_trabajo'], [['nombre_del_lesionado', 'nombre_trabajador'], ['tipo_de_incidente']], '1809065'],
            '1156826' => ['SOP Observaciones Conducta CCU', 'fecha', ['centro_de_distribucion', 'centro_de_distribucion1'], [['nombre_observador', 'nombre_del_observador'], ['nombre_trabajador_observado']], '1735214'],
            '1213824' => ['PDR Ch. Integral', 'fecha_de_actividad_', ['lugar_de_la_capacitacion'], [['nombre_relator', 'nombre_relator_'], ['titulo_actividad']], '1828877'],
            '1183405' => ['SOP Obs Reglas de ORO SAEP', 'fecha', ['centro_de_distribucion', 'cd'], [['nombre_observador', 'nombre_del_observador'], ['nombre_trabajador_observado']], '1777456'],
            '1179881' => ['SOP Retroalimentación Colaboradores', 'fecha', ['centro_de_distribucion', 'centro_de_distribucion1'], [['nombre_trabajador_observado']], '1772235'],
            '1121217' => ['CPHS Reuniones CPHS', 'fecha_y_hora_reunion', ['centro_de_trabajo'], [['centro_de_trabajo']], null],
            '973788' => ['PDR Visitas Terreno', 'fecha', ['centro_de_costo'], [['nombre', 'nombre_de_quien_realiza_el_re'], ['seccion_area_sector']], '1438369'],
            '1219247' => ['PDR Observaciones Conducta CCU', 'fecha', ['centro_de_distribucion1', 'centro_de_distribucion'], [['nombre_observador', 'nombre_del_observador'], ['nombre_trabajador_observado']], '1837614'],
            '1213825' => ['PDR Alerta de Seguridad', 'fecha', ['cd'], [['cd']], '1828908'],
            '1218848' => ['PDR Obs. Reglas de Oro SAEP', 'fecha', ['centro_de_distribucion'], [['nombre_observador'], ['nombre_trabajador_observado']], '1837043'],
            '1217758' => ['Entrega EPP', 'fecha', ['cd_colaborador'], [['nombre_sop_pdr_entrega'], ['nombre_colaborador']], null],
            '1218850' => ['PDR Inspección SST', 'fecha_', ['centro_de_distribucion', 'cd'], [['atributo', 'inspeccion_efectuada_por_'], ['areas_inspeccionadas_']], '1837045'],
        ];
    }

    public static function supports(string $form): bool
    {
        return isset(self::forms()[$form]);
    }

    public static function context(string $form, array $record, callable $value): array
    {
        if (!self::supports($form)) return [];
        // Autorización 07/12: todos los guardados van a las carpetas nuevas,
        // independientemente de la fecha de creación. No se mueve 0.ANTIGUOS.
        $out = ['pdr_archive_version' => self::VERSION];
        [$folder, $dateKey, $centerKeys, $parts] = self::forms()[$form];
        $pick = function (array $keys) use ($value): string {
            foreach ($keys as $key) {
                $text = trim($value($key));
                if ($text !== '' && $text !== '-') {
                    if (\Illuminate\Support\Str::isUuid($text)) {
                        throw new \RuntimeException('No se pudo resolver la etiqueta Kizeo del campo '.$key);
                    }
                    return $text;
                }
            }
            return 'Sin especificar';
        };
        // Las ramas manuales no deben reutilizar referencias ocultas de otro trabajador.
        if ($form === '973785' && mb_strtolower($value('trabajador_en_talana')) === 'no') {
            $centerKeys = ['cd']; $parts[0] = ['nombre_trabajador'];
        }
        if ($form === '1200400' && mb_strtolower($value('trabajador_esta_en_talana')) === 'no') {
            $centerKeys = ['centro_de_trabajo']; $parts[0] = ['nombre_trabajador'];
        }
        $date = self::date($value($dateKey));
        if (!$date) throw new \RuntimeException('Fecha de actividad ausente o inválida: '.$dateKey);
        $folderDate = $date;
        if ($form === '1213825') {
            // Alertas: año/mes según creación Kizeo; el nombre conserva la fecha del evento.
            $folderDate = self::date((string) ($record['create_time'] ?? ''));
            if (!$folderDate) throw new \RuntimeException('Fecha de creación Kizeo ausente o inválida para Alerta de Seguridad');
        }
        $out += ['pdr_fecha' => $date, 'pdr_anio' => substr($folderDate, 0, 4), 'pdr_mes' => substr($folderDate, 5, 2), 'pdr_cd' => $pick($centerKeys)];
        foreach ($parts as $i => $keys) $out['pdr_parte_'.($i + 1)] = $pick($keys);
        return $out;
    }

    private static function date(string $raw): ?string
    {
        $date = substr(trim($raw), 0, 10);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed && $parsed->format('Y-m-d') === $date ? $date : null;
    }
}
