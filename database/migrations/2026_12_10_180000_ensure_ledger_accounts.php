<?php

use App\Models\LedgerAccount;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        LedgerAccount::ensureChart();
    }

    public function down(): void
    {
        // Chart of accounts is required by wallet posting.
    }
};
