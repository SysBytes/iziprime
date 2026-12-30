<?php

declare(strict_types=1);

namespace App\Enums;

enum ShipmentStatus: string
{
    case Pendiente = 'pendiente';
    case Despachado = 'despachado';
    case EnTransito = 'en_transito';
    case EnAduana = 'en_aduana';
    case EnReparto = 'en_reparto';
    case Reenviado = 'reenviado';
    case Entregado = 'entregado';
    case Devuelto = 'devuelto';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return list<self>
     */
    public static function orderedWorkflowCases(): array
    {
        return [
            self::Pendiente,
            self::Despachado,
            self::EnTransito,
            self::EnAduana,
            self::EnReparto,
            self::Entregado,
            self::Reenviado,
            self::Devuelto,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function descriptionsMap(): array
    {
        $map = [];

        foreach (self::orderedWorkflowCases() as $case) {
            $map[$case->value] = $case->description();
        }

        return $map;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pendiente => 'Envío iziprime',
            self::Despachado => 'Consolidado',
            self::EnTransito => 'Aerolínea',
            self::EnAduana => 'Aduana',
            self::EnReparto => 'Bodega Bogotá',
            self::Reenviado => 'Reenviado',
            self::Entregado => 'Entregado',
            self::Devuelto => 'Devuelto',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Pendiente => 'Creación de envío.',
            self::Despachado => 'Pallet listo para entrega a la aerolínea.',
            self::EnTransito => 'Carga en manos del operador aéreo.',
            self::EnAduana => 'Proceso en ente aduanero, varía el tiempo de acuerdo a la operación.',
            self::EnReparto => 'Carga en preparación para enviar a última milla.',
            self::Reenviado => 'Guía en reenvío o reexpedición nacional.',
            self::Entregado => 'Paquete entregado al destinatario.',
            self::Devuelto => 'Guía devuelta o con novedad de entrega.',
        };
    }

    public function badgeVariant(): string
    {
        return match ($this) {
            self::Pendiente => 'secondary',
            self::Despachado => 'info',
            self::EnTransito => 'primary',
            self::EnAduana => 'warning',
            self::EnReparto => 'info',
            self::Reenviado => 'warning',
            self::Entregado => 'success',
            self::Devuelto => 'danger',
        };
    }
}
