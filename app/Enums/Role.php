<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Pembeli = 'pembeli';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Pembeli => 'Pembeli',
        };
    }

    public function chip(): string
    {
        return match ($this) {
            self::Admin => 'chip-success',
            self::Pembeli => 'chip-neutral',
        };
    }

    /** Route name of this role's landing page after login. */
    public function homeRoute(): string
    {
        return match ($this) {
            self::Admin => 'admin.dashboard',
            self::Pembeli => 'buyer.dashboard',
        };
    }
}
