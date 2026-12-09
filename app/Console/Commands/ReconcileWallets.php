<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use App\Services\WalletService;
use Illuminate\Console\Command;

class ReconcileWallets extends Command
{
    protected $signature = 'wallets:reconcile';

    protected $description = 'Compare cached wallet balances with the posted ledger';

    public function handle(WalletService $wallets): int
    {
        $mismatches = 0;

        Wallet::query()->orderBy('id')->each(function (Wallet $wallet) use ($wallets, &$mismatches): void {
            $result = $wallets->reconcile($wallet);
            if (! $result['balanced']) {
                $mismatches++;
                $this->error("Wallet {$wallet->id} cash cached {$result['cached_balance']} ledger {$result['ledger_balance']}; bonus cached {$result['cached_bonus_balance']} ledger {$result['ledger_bonus_balance']}");
            }
        });

        if ($mismatches === 0) {
            $this->info('All wallets match the ledger.');

            return self::SUCCESS;
        }

        $this->error("{$mismatches} wallet(s) do not match the ledger.");

        return self::FAILURE;
    }
}
