<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();

        DB::table('auction_settlements as settlements')
            ->join('auction_results as results', function ($join): void {
                $join->on('results.id', '=', 'settlements.auction_result_id')
                    ->on('results.auction_id', '=', 'settlements.auction_id')
                    ->on('results.winner_user_id', '=', 'settlements.user_id');
            })
            ->join('auction_items as auctions', 'auctions.id', '=', 'settlements.auction_id')
            ->whereNotNull('results.published_at')
            ->where('settlements.status', 'pending')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('deliveries')
                    ->whereColumn('deliveries.settlement_id', 'settlements.id');
            })
            ->select([
                'settlements.id as settlement_id',
                'settlements.auction_id',
                'settlements.user_id',
                'auctions.collection_terms',
            ])
            ->orderBy('settlements.id')
            ->chunkById(250, function ($settlements) use ($now): void {
                $deliveries = $settlements->map(fn ($settlement): array => [
                    'auction_id' => $settlement->auction_id,
                    'user_id' => $settlement->user_id,
                    'settlement_id' => $settlement->settlement_id,
                    'status' => 'pending',
                    'method' => 'collection',
                    'instructions' => $settlement->collection_terms,
                    'status_changed_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();

                if ($deliveries !== []) {
                    DB::table('deliveries')->insert($deliveries);
                }
            }, 'settlements.id', 'settlement_id');
    }

    public function down(): void
    {
        // Generated delivery rows are operational records and are intentionally retained.
    }
};
