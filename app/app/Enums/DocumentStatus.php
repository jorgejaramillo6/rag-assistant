<?php

namespace App\Enums;

enum DocumentStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En cola',
            self::Processing => 'Procesando',
            self::Ready => 'Listo',
            self::Failed => 'Error',
        };
    }

    public function isFinished(): bool
    {
        return match ($this) {
            self::Pending, self::Processing => false,
            self::Ready, self::Failed => true,
        };
    }
}