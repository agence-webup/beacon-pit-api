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

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::Text,
            self::Icon,
            self::Rectangle,
            self::Image,
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::Text => 'Texte',
            self::Icon => 'Icône',
            self::Rectangle => 'Rectangle',
            self::Image => 'Image',
        ];
    }

    public static function label(string $type): string
    {
        return self::labels()[$type] ?? $type;
    }
}
