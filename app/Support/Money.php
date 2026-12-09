<?php

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final class Money
{
    public static function parse(string $amount, int $precision = 2): BigDecimal
    {
        $normalized = trim($amount);

        if ($normalized === '' || ! preg_match('/^\d+(\.\d+)?$/', $normalized)) {
            throw new InvalidArgumentException('Enter a positive amount using digits and an optional decimal point.');
        }

        return BigDecimal::of($normalized)->toScale($precision, RoundingMode::Unnecessary);
    }

    public static function of(mixed $amount, int $precision = 2): BigDecimal
    {
        return BigDecimal::of((string) $amount)->toScale($precision, RoundingMode::Unnecessary);
    }

    public static function minor(BigDecimal $amount, int $precision): string
    {
        return (string) $amount->multipliedBy(BigDecimal::of(10)->power($precision))->toScale(0, RoundingMode::Unnecessary);
    }

    public static function format(mixed $amount): string
    {
        return (string) BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp);
    }
}
