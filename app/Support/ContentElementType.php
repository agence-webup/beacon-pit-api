<?php

namespace App\Support;

/**
 * Types graphiques d'un {@see ContentElement} (colonne element_type).
 *
 * Les paramètres spécifiques vivent dans la colonne JSON {@see ContentElement::$data}.
 */
final class ContentElementType
{
    public const Text = 'text';

    public const Icon = 'icon';

    public const Rectangle = 'rectangle';

    public const Image = 'image';

    public const Line = 'line';

    public const Pixel = 'pixel';

    public const Group = 'group';

    public const PixelArt = 'pixel-art';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::Text,
            self::Icon,
            self::Image,
            self::Rectangle,
            self::Line,
            self::Pixel,
            self::Group,
            self::PixelArt,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Text => __('Texte'),
            self::Icon => __('Icône'),
            self::Image => __('Image'),
            self::Rectangle => __('Rectangle'),
            self::Line => __('Ligne'),
            self::Pixel => __('Pixel'),
            self::Group => __('Groupe'),
            self::PixelArt => __('Pixel art'),
        ];
    }

    public static function label(string $type): string
    {
        return self::labels()[$type] ?? $type;
    }
}
