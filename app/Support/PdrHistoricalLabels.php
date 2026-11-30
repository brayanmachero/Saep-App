<?php

namespace App\Support;

use App\Services\KizeoService;

class PdrHistoricalLabels
{
    private array $lists = [];

    private const UUID = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

    public function __construct(private KizeoService $api) {}

    public function resolve(string $key, string $value): string
    {
        $list = match ($key) {
            'tipo_de_contacto', 'contacto' => '466395',
            'parte_cuerpo_afectada', 'parte_especifica_del_cuerpo_a', 'cuerpo' => '466402',
            default => null,
        };
        if (! $list || ! preg_match(self::UUID, $value)) {
            return $value;
        }
        if (! isset($this->lists[$list])) {
            $this->lists[$list] = collect($this->api->getListItems($list))->pluck('label', 'id')->all();
        }

        return preg_replace_callback(self::UUID, fn ($m) => $this->lists[$list][$m[0]] ?? $m[0], $value);
    }

    public static function display(string $value): string
    {
        return preg_replace(self::UUID, 'Categoría histórica sin etiqueta', $value);
    }
}
