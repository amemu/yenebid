<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            $rows = DB::table('system_settings')
                ->whereIn('key', ['starpay_secret_key', 'starpay_webhook_secret'])
                ->lockForUpdate()->get();
            foreach ($rows as $row) {
                if (is_string($row->value) && $row->value !== '' && ! str_starts_with($row->value, 'encrypted:')) {
                    DB::table('system_settings')->where('id', $row->id)->update([
                        'value' => 'encrypted:'.Crypt::encryptString($row->value),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Never turn protected credentials back into plaintext on rollback.
    }
};
