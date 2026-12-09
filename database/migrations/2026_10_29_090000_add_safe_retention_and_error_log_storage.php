<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auction_items', function (Blueprint $table): void {
            $table->softDeletes();
            $table->timestamp('retention_archived_at')->nullable()->index();
        });
        Schema::table('bids', function (Blueprint $table): void {
            $table->timestamp('retention_archived_at')->nullable()->index();
        });
        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->timestamp('retention_archived_at')->nullable()->index();
        });
        Schema::table('auction_result_details', function (Blueprint $table): void {
            $table->timestamp('retention_archived_at')->nullable()->index();
        });
        foreach (['auction_images', 'auction_participants', 'auction_results', 'auction_settlements', 'refunds', 'deliveries'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->timestamp('retention_archived_at')->nullable()->index();
            });
        }

        Schema::create('application_error_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('exception_class', 255);
            $table->string('severity', 32)->index();
            $table->string('module', 100)->nullable()->index();
            $table->string('provider', 100)->nullable()->index();
            $table->string('payment_reference', 120)->nullable()->index();
            $table->unsignedBigInteger('participant_id')->nullable()->index();
            $table->string('request_url', 2048)->nullable();
            $table->text('message');
            $table->longText('stack_trace')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_error_logs');

        Schema::table('auction_result_details', function (Blueprint $table): void {
            $table->dropColumn('retention_archived_at');
        });
        Schema::table('payment_transactions', function (Blueprint $table): void {
            $table->dropColumn('retention_archived_at');
        });
        Schema::table('bids', function (Blueprint $table): void {
            $table->dropColumn('retention_archived_at');
        });
        foreach (['deliveries', 'refunds', 'auction_settlements', 'auction_results', 'auction_participants', 'auction_images'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('retention_archived_at');
            });
        }
        Schema::table('auction_items', function (Blueprint $table): void {
            $table->dropColumn(['deleted_at', 'retention_archived_at']);
        });
    }
};
