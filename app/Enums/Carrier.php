<?php

declare(strict_types=1);

namespace App\Enums;

enum Carrier: string
{
    case FedEx = 'FedEx';
    case UPS = 'UPS';
    case DHL = 'DHL';
    case USPS = 'USPS';
    case AmazonLogistics = 'Amazon Logistics';
    case OnTrac = 'OnTrac / LaserShip';
    case Other = 'Otra';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public function label(): string
    {
        return match ($this) {
            self::FedEx => 'FedEx',
            self::UPS => 'UPS',
            self::DHL => 'DHL Express',
            self::USPS => 'USPS (Correo Postal EE. UU.)',
            self::AmazonLogistics => 'Amazon Logistics (TBA)',
            self::OnTrac => 'OnTrac / LaserShip',
            self::Other => 'Otra transportadora',
        };
    }
}
