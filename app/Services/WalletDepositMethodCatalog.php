<?php

namespace App\Services;

use App\Models\PaymentMethod;
use App\Support\ArifPaySettings;
use App\Support\StarPaySettings;
use Illuminate\Support\Collection;

class WalletDepositMethodCatalog
{
    /**
     * @return Collection<int, PaymentMethod>
     */
    public function enabled(): Collection
    {
        return PaymentMethod::query()
            ->where('enabled', true)
            ->orderBy('name')
            ->get()
            ->filter(function (PaymentMethod $method): bool {
                if ($method->driver === 'sandbox' && ! app()->environment(['local', 'testing'])) {
                    return false;
                }

                if ($method->driver === 'chapa' && ! config('santim.chapa.secret')) {
                    return false;
                }

                if ($method->driver === 'starpay' && ! StarPaySettings::isConfigured()) {
                    return false;
                }

                if ($method->driver === 'arifpay' && ! ArifPaySettings::isConfigured()) {
                    return false;
                }

                return true;
            })
            ->values();
    }
}
