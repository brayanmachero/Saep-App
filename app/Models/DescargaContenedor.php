<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

class DescargaContenedor extends Model
{
    use SoftDeletes;

    protected $table = 'descarga_contenedores';

    protected $fillable = [
        'carga_id',
        'estado',
        'origen',
        'operacion',
        'centro_costo_id',
        'bodega',
        'supervisor_id',
        'supervisor_nombre',
        'facturacion_mes',
        'fecha',
        'contenedor',
        'equipo_descarga',
        'hora_cita',
        'hora_inicio_descarga',
        'hora_termino_descarga',
        'item',
        'cajas',
        'pallets',
        'producto',
        'fact_codigo',
        'tarifa_id',
        'tarifa_cliente_snapshot',
        'tarifa_proceso_snapshot',
        'costo_unitario_snapshot',
        'pago_colaborador_snapshot',
        'requiere_revision_tarifa',
        'observacion',
        'observacion_interna',
        'observacion_cliente',
        'turno',
        'feriado',
        'unidad_cobro_snapshot',
        'unidad_pago_snapshot',
        'pago_unitario_snapshot',
        'cobro_total_snapshot',
        'raw_row',
        'creado_por',
        'validado_por',
        'validado_at',
        'liquidado_por',
        'liquidado_at',
    ];

    protected $casts = [
        'fecha' => 'date',
        'raw_row' => 'array',
        'validado_at' => 'datetime',
        'liquidado_at' => 'datetime',
        'pallets' => 'decimal:2',
        'pago_unitario_snapshot' => 'decimal:2',
        'cobro_total_snapshot' => 'decimal:2',
        'feriado' => 'boolean',
        'costo_unitario_snapshot' => 'decimal:2',
        'pago_colaborador_snapshot' => 'decimal:2',
        'requiere_revision_tarifa' => 'boolean',
    ];

    public function carga()
    {
        return $this->belongsTo(DescargaContenedorCarga::class, 'carga_id');
    }

    public function centroCosto()
    {
        return $this->belongsTo(CentroCosto::class, 'centro_costo_id');
    }

    public function tarifa()
    {
        return $this->belongsTo(DescargaContenedorTarifa::class, 'tarifa_id');
    }

    public function supervisor()
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }

    public function creadoPor()
    {
        return $this->belongsTo(User::class, 'creado_por');
    }

    public function validadoPor()
    {
        return $this->belongsTo(User::class, 'validado_por');
    }

    public function liquidadoPor()
    {
        return $this->belongsTo(User::class, 'liquidado_por');
    }

    public function participantes()
    {
        return $this->hasMany(DescargaContenedorParticipante::class, 'descarga_contenedor_id');
    }

    public function evidencias()
    {
        return $this->hasMany(ArchivoAdjunto::class, 'entidad_id')
            ->where('entidad_tipo', 'descarga_contenedor')
            ->orderByDesc('id');
    }

    public function trabajadores()
    {
        return $this->belongsToMany(User::class, 'descarga_contenedor_participantes', 'descarga_contenedor_id', 'user_id')
            ->withPivot([
                'nombre_snapshot',
                'rut_snapshot',
                'cargo_snapshot',
                'centro_costo_id_snapshot',
                'centro_costo_snapshot',
                'rol_en_descarga',
                'porcentaje_participacion',
                'monto_calculado',
            ])
            ->withTimestamps();
    }

    public function trabajadoresTalana()
    {
        return $this->belongsToMany(TalanaTrabajador::class, 'descarga_contenedor_participantes', 'descarga_contenedor_id', 'talana_trabajador_id')
            ->withPivot([
                'nombre_snapshot',
                'rut_snapshot',
                'cargo_snapshot',
                'centro_costo_id_snapshot',
                'centro_costo_snapshot',
                'rol_en_descarga',
                'porcentaje_participacion',
                'monto_calculado',
            ])
            ->withTimestamps();
    }

    public function getEstadoBadgeAttribute(): array
    {
        return match ($this->estado) {
            'validado' => ['label' => 'Validado', 'class' => 'badge-success'],
            'cerrado' => ['label' => 'Cerrado', 'class' => 'badge-info'],
            'liquidado' => ['label' => 'Liquidado', 'class' => 'badge-secondary'],
            default => ['label' => 'Borrador', 'class' => 'badge-warning'],
        };
    }

    public static function cuotaEnCentesimas(int $personas): int
    {
        return $personas > 0 ? intdiv(10000, $personas) : 0;
    }

    private static function esRepartoIgual(Collection $porcentajes): bool
    {
        $cuota = self::cuotaEnCentesimas($porcentajes->count());

        return $cuota > 0 && $porcentajes->every(fn ($p) => (int) round((float) $p * 100) === $cuota);
    }

    // En partes iguales el porcentaje es informativo. El resto en pesos no se asigna.
    public static function montosParticipantes(?float $pagoTotal, Collection $porcentajes): Collection
    {
        if ($pagoTotal === null) {
            return $porcentajes->map(fn () => null);
        }

        if ($porcentajes->count() > 1 && self::esRepartoIgual($porcentajes)) {
            $pesos = intdiv((int) $pagoTotal, $porcentajes->count());

            return $porcentajes->map(fn () => $pesos);
        }

        return $porcentajes->map(fn ($p) => round($pagoTotal * (float) $p / 100, 2));
    }

    private function distribucionValida(): bool
    {
        $porcentajes = $this->participantes->pluck('porcentaje_participacion');

        return self::esRepartoIgual($porcentajes)
            || $porcentajes->sum(fn ($p) => (int) round((float) $p * 100)) === 10000;
    }

    public function validationBlockers()
    {
        $this->loadMissing('participantes');

        $participantesCount = $this->participantes->count();

        return collect([
            blank($this->fecha) ? 'falta fecha' : null,
            blank($this->contenedor) ? 'falta contenedor' : null,
            blank($this->centro_costo_id) && blank($this->bodega) ? 'falta centro o bodega' : null,
            blank($this->fact_codigo) ? 'falta código FACT' : null,
            !$this->tarifa_id ? 'falta tarifa asociada' : null,
            $this->requiere_revision_tarifa ? 'tarifa pendiente de revisión' : null,
            !$this->requiere_revision_tarifa && $this->pago_colaborador_snapshot === null ? 'falta pago colaborador' : null,
            $this->participantes->isEmpty() ? 'falta equipo de trabajadores' : null,
            $participantesCount > 0 && !$this->distribucionValida() ? 'porcentajes no suman 100%' : null,
        ])->filter()->values();
    }

    public function listoParaValidar(): bool
    {
        return $this->estado === 'borrador' && $this->validationBlockers()->isEmpty();
    }

    public function validationNextAction(): ?array
    {
        $blockers = $this->validationBlockers();

        if ($blockers->isEmpty()) {
            return null;
        }

        if ($blockers->intersect([
            'falta tarifa asociada',
            'falta pago colaborador',
            'tarifa pendiente de revisión',
        ])->isNotEmpty()) {
            return [
                'label' => 'Completar tarifa FACT',
                'detail' => 'Selecciona la tarifa FACT correcta. El pago de colaboradores se completa automáticamente desde esa tarifa.',
                'anchor' => '#tarifa_picker',
            ];
        }

        if ($blockers->intersect([
            'falta equipo de trabajadores',
            'porcentajes no suman 100%',
        ])->isNotEmpty()) {
            return [
                'label' => 'Completar equipo',
                'detail' => 'Usa Repartir igual o asigna porcentajes manuales que sumen 100%.',
                'anchor' => '#participantes_picker',
            ];
        }

        if ($blockers->contains('falta código FACT')) {
            return [
                'label' => 'Informar código FACT',
                'detail' => 'Busca y selecciona la tarifa FACT correspondiente a la descarga.',
                'anchor' => '#tarifa_picker',
            ];
        }

        return [
            'label' => 'Completar registro',
            'detail' => 'Completa los datos pendientes antes de solicitar la validación.',
            'anchor' => '',
        ];
    }

    public function validationChecklist(): array
    {
        $this->loadMissing('participantes');

        $participantesCount = $this->participantes->count();
        $porcentajeTotal = round((float) $this->participantes->sum('porcentaje_participacion'), 2);
        $tarifaConfirmada = filled($this->tarifa_id) && !$this->requiere_revision_tarifa;

        return [
            [
                'key' => 'fecha',
                'label' => 'Fecha registrada',
                'detail' => $this->fecha?->format('d/m/Y') ?? 'Pendiente',
                'done' => filled($this->fecha),
            ],
            [
                'key' => 'contenedor',
                'label' => 'Contenedor identificado',
                'detail' => filled($this->contenedor) ? $this->contenedor : 'Pendiente',
                'done' => filled($this->contenedor),
            ],
            [
                'key' => 'centro',
                'label' => 'Centro o bodega definido',
                'detail' => $this->centroCosto?->nombre ?: ($this->bodega ?: 'Pendiente'),
                'done' => filled($this->centro_costo_id) || filled($this->bodega),
            ],
            [
                'key' => 'fact',
                'label' => 'Código FACT informado',
                'detail' => filled($this->fact_codigo) ? $this->fact_codigo : 'Pendiente',
                'done' => filled($this->fact_codigo),
            ],
            [
                'key' => 'tarifa',
                'label' => 'Tarifa FACT confirmada',
                'detail' => $this->requiere_revision_tarifa
                    ? 'Revisión pendiente'
                    : ($this->tarifa_id ? 'Asociada' : 'Pendiente'),
                'done' => $tarifaConfirmada,
            ],
            [
                'key' => 'pago',
                'label' => 'Pago colaborador definido',
                'detail' => $this->pago_colaborador_snapshot !== null && !$this->requiere_revision_tarifa
                    ? 'Congelado en el registro'
                    : 'Pendiente',
                'done' => $this->pago_colaborador_snapshot !== null && !$this->requiere_revision_tarifa,
                'restricted' => 'costs',
            ],
            [
                'key' => 'equipo',
                'label' => 'Equipo asignado',
                'detail' => $participantesCount > 0
                    ? $participantesCount . ' participante' . ($participantesCount === 1 ? '' : 's')
                    : 'Pendiente',
                'done' => $participantesCount > 0,
            ],
            [
                'key' => 'porcentajes',
                'label' => 'Distribución del equipo',
                'detail' => $participantesCount > 0
                    ? number_format($porcentajeTotal, 2, ',', '.') . '%'
                    : 'Pendiente',
                'done' => $this->distribucionValida(),
            ],
        ];
    }

    public function validationProgressPercent(bool $includeRestricted = true): int
    {
        $items = collect($this->validationChecklist())
            ->filter(fn (array $item) => $includeRestricted || empty($item['restricted']));

        if ($items->isEmpty()) {
            return 0;
        }

        return (int) round($items->where('done', true)->count() * 100 / $items->count());
    }
}
