<?php

namespace App\Enums;

enum AttendanceMethod: string
{
    case Nfc = 'nfc';
    case Qr = 'qr';
    case Free = 'free';
    case Admin = 'admin';

    // Valori legacy mantenuti per leggere lo storico già esistente.
    case App = 'app';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Nfc => 'NFC',
            self::Qr => 'QR',
            self::Free => 'Libera',
            self::Admin, self::Manual => 'Admin',
            self::App => 'App (legacy)',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Nfc => 'info',
            self::Qr => 'success',
            self::Free => 'warning',
            self::Admin, self::Manual => 'gray',
            self::App => 'primary',
        };
    }
}
