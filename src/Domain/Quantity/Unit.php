<?php

namespace App\Domain\Quantity;

enum Unit: string
{
    case GRAM = 'g';
    case KILOGRAM = 'kg';
    case MILLILITRE = 'ml';
    case LITRE = 'l';
    case PIECE = 'piece';

    public function dimension(): string
    {
        return match ($this) {
            self::GRAM, self::KILOGRAM => 'mass',
            self::MILLILITRE, self::LITRE => 'volume',
            self::PIECE => 'count',
        };
    }

    public function baseUnit(): self
    {
        return match ($this) {
            self::GRAM, self::KILOGRAM => self::GRAM,
            self::MILLILITRE, self::LITRE => self::MILLILITRE,
            self::PIECE => self::PIECE,
        };
    }

    public function factorToBase(): int
    {
        return match ($this) {
            self::KILOGRAM, self::LITRE => 1000,
            self::GRAM, self::MILLILITRE, self::PIECE => 1,
        };
    }
}
