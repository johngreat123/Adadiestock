<?php

namespace App\Support;

use App\Models\Setting;

/**
 * How the app looks for everyone in the shop, set by the developer in
 * More → Support → Look & layout: product cards, card shape and style,
 * font and text size. (Light/dark stays each person's own choice.)
 */
final class Layout
{
    public const OPTIONS = [
        'product_view' => ['grid', 'large', 'compact', 'list'],
        'corners' => ['round', 'soft', 'square'],
        'card_style' => ['shadow', 'outline', 'flat'],
        'font' => ['inter', 'system', 'rounded', 'serif'],
        'text_size' => ['small', 'normal', 'large', 'xlarge'],
    ];

    public const DEFAULTS = [
        'product_view' => 'grid',
        'corners' => 'round',
        'card_style' => 'shadow',
        'font' => 'inter',
        'text_size' => 'normal',
    ];

    /** @return array<string, string> */
    public static function current(): array
    {
        try {
            $saved = (array) (Setting::get('layout') ?? []);
        } catch (\Throwable) {
            $saved = [];
        }
        $out = self::DEFAULTS;
        foreach (self::OPTIONS as $key => $allowed) {
            if (isset($saved[$key]) && in_array($saved[$key], $allowed, true)) {
                $out[$key] = $saved[$key];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        $rules = [];
        foreach (self::OPTIONS as $key => $allowed) {
            $rules[$key] = ['required', 'string', \Illuminate\Validation\Rule::in($allowed)];
        }

        return $rules;
    }
}
