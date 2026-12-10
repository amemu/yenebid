<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    protected $fillable = ['code', 'name', 'type', 'description'];

    public static function byCode(string $code): self
    {
        $account = static::query()->where('code', $code)->first();
        if ($account) {
            return $account;
        }

        if (isset(self::chart()[$code])) {
            self::ensureChart();

            return static::query()->where('code', $code)->firstOrFail();
        }

        return static::query()->where('code', $code)->firstOrFail();
    }

    public static function ensureChart(): void
    {
        foreach (self::chart() as $code => $account) {
            static::query()->firstOrCreate(['code' => $code], $account);
        }
    }

    /**
     * @return array<string, array{name: string, type: string, description: string}>
     */
    public static function chart(): array
    {
        return [
            'gateway_clearing' => [
                'name' => 'Payment gateway clearing',
                'type' => 'asset',
                'description' => 'Funds confirmed by the payment provider and not yet withdrawn.',
            ],
            'customer_funds' => [
                'name' => 'Customer wallet funds',
                'type' => 'liability',
                'description' => 'Balances owed to wallet holders. This is not platform revenue.',
            ],
            'participation_revenue' => [
                'name' => 'Participation fee revenue',
                'type' => 'revenue',
                'description' => 'Participation fees retained under the published auction policy.',
            ],
            'bid_fee_revenue' => [
                'name' => 'Bid submission fee revenue',
                'type' => 'revenue',
                'description' => 'Optional per-bid charges.',
            ],
            'settlement_holding' => [
                'name' => 'Auction settlement holding',
                'type' => 'liability',
                'description' => 'Winning payments collected and held until collection or delivery.',
            ],
            'adjustments' => [
                'name' => 'Administrative adjustments',
                'type' => 'equity',
                'description' => 'Offset account for authorized manual corrections.',
            ],
            'promotional_expense' => [
                'name' => 'Promotional credits',
                'type' => 'expense',
                'description' => 'Promotional wallet credits, when enabled.',
            ],
            'bonus_funds' => [
                'name' => 'Bonus wallet funds',
                'type' => 'liability',
                'description' => 'Unspent promotional balance owed for bidding use.',
            ],
        ];
    }
}
