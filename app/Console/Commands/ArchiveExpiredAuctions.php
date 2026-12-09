<?php

namespace App\Console\Commands;

use App\Models\Auction;
use App\Models\AuctionResultDetail;
use App\Models\Bid;
use App\Models\Delivery;
use App\Models\PaymentTransaction;
use App\Models\Refund;
use App\Models\AuctionParticipant;
use App\Models\AuctionResult;
use App\Models\AuctionSettlement;
use App\Models\AuctionImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArchiveExpiredAuctions extends Command
{
    protected $signature = 'auctions:retention-archive';

    protected $description = 'Mark eligible auctions older than five years as retention archived without deleting audit or financial data';

    public function handle(): int
    {
        $cutoff = now()->subYears(5);
        $archived = 0;
        $skipped = 0;

        try {
            $oldAuctionCount = Auction::withTrashed()
                ->whereNull('retention_archived_at')
                ->where('closes_at', '<', $cutoff)
                ->count();
            $eligibleAuctionCount = Auction::withTrashed()
                ->whereNull('retention_archived_at')
                ->whereIn('status', ['completed', 'completed_no_winner', 'cancelled', 'archived'])
                ->where('closes_at', '<', $cutoff)
                ->whereDoesntHave('settlement', fn ($query) => $query->whereNotIn('status', ['paid', 'defaulted']))
                ->count();
            $skippedAuctions = max(0, $oldAuctionCount - $eligibleAuctionCount);

            Auction::withTrashed()
                ->whereNull('retention_archived_at')
                ->whereIn('status', ['completed', 'completed_no_winner', 'cancelled', 'archived'])
                ->where('closes_at', '<', $cutoff)
                ->whereDoesntHave('settlement', fn ($query) => $query->whereNotIn('status', ['paid', 'defaulted']))
                ->orderBy('id')
                ->chunkById(200, function ($auctions) use (&$archived): void {
                    foreach ($auctions as $auction) {
                        $archived += Auction::withTrashed()
                            ->whereKey($auction->id)
                            ->whereNull('retention_archived_at')
                            ->update(['retention_archived_at' => now()]);
                    }
                });

            $eligibleAuctionIds = Auction::withTrashed()->select('id')
                ->whereIn('status', ['completed', 'completed_no_winner', 'cancelled', 'archived'])
                ->where('closes_at', '<', $cutoff)
                ->whereDoesntHave('settlement', fn ($query) => $query->whereNotIn('status', ['paid', 'defaulted']));
            $archivedBids = 0;
            Bid::query()
                ->whereNull('retention_archived_at')
                ->where('submitted_at', '<', $cutoff)
                ->whereIn('auction_id', $eligibleAuctionIds)
                ->orderBy('id')
                ->chunkById(500, function ($bids) use (&$archivedBids): void {
                    foreach ($bids as $bid) {
                        $archivedBids += Bid::query()
                            ->whereKey($bid->id)
                            ->whereNull('retention_archived_at')
                            ->update(['retention_archived_at' => now()]);
                    }
                });

            $archivedPayments = 0;
            PaymentTransaction::query()
                ->whereNull('retention_archived_at')
                ->where('created_at', '<', $cutoff)
                ->whereIn('status', ['succeeded', 'failed', 'discrepancy', 'deleted'])
                ->orderBy('id')
                ->chunkById(500, function ($payments) use (&$archivedPayments): void {
                    foreach ($payments as $payment) {
                        $archivedPayments += PaymentTransaction::query()
                            ->whereKey($payment->id)
                            ->whereNull('retention_archived_at')
                            ->whereIn('status', ['succeeded', 'failed', 'discrepancy', 'deleted'])
                            ->update(['retention_archived_at' => now()]);
                    }
                });

            $archivedDetails = 0;
            AuctionResultDetail::query()
                ->whereNull('retention_archived_at')
                ->where('created_at', '<', $cutoff)
                ->whereHas('result', fn ($query) => $query->whereIn('auction_id', $eligibleAuctionIds))
                ->orderBy('id')
                ->chunkById(500, function ($details) use (&$archivedDetails): void {
                    foreach ($details as $detail) {
                        $archivedDetails += AuctionResultDetail::query()
                            ->whereKey($detail->id)
                            ->whereNull('retention_archived_at')
                            ->update(['retention_archived_at' => now()]);
                    }
                });

            $archivedRelated = [];
            foreach ([
                'images' => AuctionImage::class,
                'participants' => AuctionParticipant::class,
                'results' => AuctionResult::class,
                'settlements' => AuctionSettlement::class,
                'refunds' => Refund::class,
                'deliveries' => Delivery::class,
            ] as $label => $model) {
                $archivedRelated[$label] = 0;
                $model::query()
                    ->whereNull('retention_archived_at')
                    ->whereIn('auction_id', $eligibleAuctionIds)
                    ->orderBy('id')
                    ->chunkById(500, function ($records) use (&$archivedRelated, $label, $model): void {
                        $archivedRelated[$label] += $model::query()
                            ->whereKey($records->modelKeys())
                            ->whereNull('retention_archived_at')
                            ->update(['retention_archived_at' => now()]);
                    });
            }

            $skippedPayments = PaymentTransaction::query()
                ->where('created_at', '<', $cutoff)
                ->whereNotIn('status', ['succeeded', 'failed', 'discrepancy', 'deleted'])
                ->count();
            $skipped = $skippedAuctions + $skippedPayments;
        } catch (Throwable $exception) {
            Log::channel('retention')->error('Auction archival failed', [
                'at' => now()->toIso8601String(),
                'archived' => $archived,
                'skipped' => $skipped,
                'error' => class_basename($exception),
            ]);
            $this->error('Auction archival failed; the failure was logged.');

            return self::FAILURE;
        }

        Log::channel('retention')->info('Auction archival completed', [
            'at' => now()->toIso8601String(),
            'processed' => $archived + ($archivedBids ?? 0) + ($archivedPayments ?? 0) + ($archivedDetails ?? 0) + array_sum($archivedRelated ?? []),
            'archived' => [
                'auctions' => $archived,
                'bids' => $archivedBids ?? 0,
                'payments' => $archivedPayments ?? 0,
                'result_details' => $archivedDetails ?? 0,
                'related_records' => $archivedRelated ?? [],
            ],
            'deleted' => 0,
            'skipped' => $skipped,
            'skipped_by_type' => [
                'auctions' => $skippedAuctions ?? 0,
                'unresolved_payments' => $skippedPayments ?? 0,
            ],
            'errors' => 0,
            'cutoff' => $cutoff->toIso8601String(),
            'note' => 'Archive timestamps were added; payment, wallet ledger, and audit contents were retained unchanged.',
        ]);
        $this->info('Archived eligible auctions, bids, resolved payments, and result details; all records and wallet balances were retained.');

        return self::SUCCESS;
    }
}
