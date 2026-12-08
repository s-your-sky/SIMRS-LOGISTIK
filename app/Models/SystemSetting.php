<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'setting_key',
    'setting_group',
    'setting_label',
    'setting_value',
    'value_type',
    'description',
])]
class SystemSetting extends Model
{
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = self::query()->where('setting_key', $key)->first();
        if ($setting === null) {
            return $default;
        }

        return match ($setting->value_type) {
            'int' => (int) $setting->setting_value,
            'bool' => filter_var($setting->setting_value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode((string) $setting->setting_value, true) ?? $default,
            default => $setting->setting_value,
        };
    }
}
