<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->string('title_am', 180)->nullable();
            $table->longText('body_am')->nullable();
            $table->string('seo_title_am', 180)->nullable();
            $table->string('seo_description_am', 500)->nullable();
            $table->string('seo_keywords_am', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contents', function (Blueprint $table): void {
            $table->dropColumn([
                'title_am',
                'body_am',
                'seo_title_am',
                'seo_description_am',
                'seo_keywords_am',
            ]);
        });
    }
};
