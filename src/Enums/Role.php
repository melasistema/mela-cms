<?php

namespace Melasistema\MelaCms\Enums;

use Melasistema\MelaCms\Labels;

enum Role: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Editor = 'editor';

    public function label(): string
    {
        return Labels::get('roles.'.$this->value);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
