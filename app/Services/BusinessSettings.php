<?php

namespace App\Services;

use App\Models\BusinessSetting;

/** Key/value business profile used on receipts and reports. */
class BusinessSettings
{
    public const DEFAULTS = [
        'business_name' => 'Laundry Shop',
        'business_phone' => '',
        'business_address' => '',
        'business_email' => '',
        'receipt_footer' => 'Thank you for your business!',
    ];

    public function get(string $key, ?string $default = null): ?string
    {
        $value = BusinessSetting::where('key', $key)->value('value');

        return $value ?? $default ?? (self::DEFAULTS[$key] ?? null);
    }

    /** @return array<string, string> */
    public function all(): array
    {
        $stored = BusinessSetting::pluck('value', 'key')->all();

        return array_merge(self::DEFAULTS, array_filter($stored, fn ($v) => $v !== null));
    }

    public function set(string $key, ?string $value): void
    {
        BusinessSetting::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    /** @param array<string, ?string> $values */
    public function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                $this->set($key, $value);
            }
        }
    }
}
