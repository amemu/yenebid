<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $slug = 'faq-do-i-pay-bid-amount';
        if (DB::table('contents')->where('slug', $slug)->exists()) {
            return;
        }

        DB::table('contents')->insert([
            'group' => 'faq',
            'slug' => $slug,
            'title' => 'Do I pay the bid amount?',
            'title_am' => 'የጨረታውን መጠን እከፍላለሁ?',
            'body' => 'No. You only pay the entry fee to place a bid. If you win, you pay your winning bid amount when the item is handed over.',
            'body_am' => 'አይ። ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይከፍላሉ። ካሸነፉ የማሸነፊያ ጨረታ መጠኑን ዕቃውን በሚረከቡበት ጊዜ ይከፍላሉ።',
            'sort_order' => 4,
            'is_published' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('contents')->where('slug', 'faq-do-i-pay-bid-amount')->delete();
    }
};
