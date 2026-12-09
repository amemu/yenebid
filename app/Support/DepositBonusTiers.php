<?php

namespace App\Support;

use Brick\Math\BigDecimal;

final class DepositBonusTiers
{
    /**
     * @param  list<array{minimum: string, maximum: ?string, percentage: string}>  $tiers
     * @return list<array{minimum: string, maximum: ?string, percentage: string}>
     */
    public static function sorted(array $tiers): array
    {
        usort($tiers, fn (array $left, array $right): int => BigDecimal::of($left['minimum'])
            ->compareTo(BigDecimal::of($right['minimum'])));

        return array_values($tiers);
    }

    /**
     * Tier bounds are inclusive. If adjacent tiers share a boundary, the tier
     * with the higher minimum wins because matches are checked descending.
     *
     * @param  list<array{minimum: string, maximum: ?string, percentage: string}>  $tiers
     * @return array{minimum: string, maximum: ?string, percentage: string}|null
     */
    public static function forAmount(array $tiers, string $amount): ?array
    {
        $amount = BigDecimal::of($amount);
        $tiers = self::sorted($tiers);

        foreach (array_reverse($tiers) as $tier) {
            $minimum = BigDecimal::of($tier['minimum']);
            $maximum = filled($tier['maximum'] ?? null)
                ? BigDecimal::of((string) $tier['maximum'])
                : null;

            if ($amount->isLessThan($minimum)) {
                continue;
            }

            if ($maximum === null || $amount->isLessThanOrEqualTo($maximum)) {
                return $tier;
            }
        }

        return null;
    }
}
