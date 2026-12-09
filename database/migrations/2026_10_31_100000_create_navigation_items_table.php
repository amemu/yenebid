<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('navigation_items', function (Blueprint $table): void {
            $table->id();
            $table->string('label_en', 80);
            $table->string('label_am', 80);
            $table->text('url');
            $table->unsignedInteger('sort_order')->default(0)->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        $now = now();
        DB::table('navigation_items')->insert([
            ['label_en' => 'Home', 'label_am' => 'ዋና ገጽ', 'url' => '/', 'sort_order' => 1, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'Live', 'label_am' => 'የቀጥታ', 'url' => '/auctions?status=live', 'sort_order' => 2, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'Upcoming', 'label_am' => 'በቅርቡ', 'url' => '/auctions?status=upcoming', 'sort_order' => 3, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'How it works', 'label_am' => 'እንዴት ይሰራል', 'url' => '/how-it-works', 'sort_order' => 4, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'Winners', 'label_am' => 'አሸናፊዎች', 'url' => '/winners', 'sort_order' => 5, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'Bonus', 'label_am' => 'ቦነስ', 'url' => '/bonus', 'sort_order' => 6, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['label_en' => 'Contact', 'label_am' => 'አግኙን', 'url' => '/contact', 'sort_order' => 7, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('navigation_items');
    }
};
