<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table): void {
            $table->decimal('bonus_balance', 18, 2)->default(0)->after('available_balance');
        });
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->decimal('bonus_amount', 18, 2)->default(0)->after('amount');
        });

        Schema::create('bonus_programs', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 24)->unique();
            $table->boolean('enabled')->default(false);
            $table->decimal('amount', 18, 2)->default(0);
            $table->string('title_en', 160);
            $table->string('title_am', 160)->nullable();
            $table->text('description_en')->nullable();
            $table->text('description_am')->nullable();
            $table->text('terms_en')->nullable();
            $table->text('terms_am')->nullable();
            $table->string('banner_path')->nullable();
            $table->timestamp('campaign_start_at')->nullable();
            $table->timestamp('campaign_end_at')->nullable();
            $table->unsignedSmallInteger('expiry_days')->nullable();
            $table->boolean('welcome_after_phone_verification')->default(true);
            $table->unsignedInteger('loyalty_required_bids')->default(5);
            $table->boolean('loyalty_repeats')->default(false);
            $table->unsignedInteger('loyalty_max_awards_per_user')->nullable();
            $table->boolean('loyalty_exclude_bonus_funded_bids')->default(false);
            $table->decimal('deposit_minimum', 18, 2)->default(100);
            $table->decimal('deposit_percentage', 7, 2)->nullable();
            $table->decimal('deposit_cap', 18, 2)->nullable();
            $table->boolean('deposit_first_only')->default(false);
            $table->unsignedInteger('deposit_max_awards_per_user')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bonus_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('bonus_program_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained('wallet_transactions')->restrictOnDelete();
            $table->foreignId('expiry_wallet_transaction_id')->nullable()->constrained('wallet_transactions')->restrictOnDelete();
            $table->string('type', 24);
            $table->decimal('amount', 18, 2);
            $table->decimal('amount_remaining', 18, 2);
            $table->decimal('amount_used', 18, 2)->default(0);
            $table->decimal('amount_expired', 18, 2)->default(0);
            $table->decimal('amount_reversed', 18, 2)->default(0);
            $table->string('source_type', 40)->nullable();
            $table->string('source_id', 191)->nullable();
            $table->string('status', 20)->default('credited')->index();
            $table->string('idempotency_key', 191)->unique();
            $table->string('phone_hash', 64)->nullable()->unique();
            $table->string('fingerprint_hash', 64)->nullable()->unique();
            $table->json('metadata')->nullable();
            $table->timestamp('credited_at');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamp('reminder_3d_sent_at')->nullable();
            $table->timestamp('reminder_1d_sent_at')->nullable();
            $table->timestamp('used_at')->nullable();
            $table->text('admin_note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'type', 'status']);
            $table->index(['type', 'source_type', 'source_id']);
            $table->index(['wallet_id', 'status', 'expires_at']);
            $table->index(['user_id', 'credited_at']);
        });

        Schema::create('bonus_expiry_runs', function (Blueprint $table): void {
            $table->id();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('expired_count')->default(0);
            $table->decimal('expired_amount', 18, 2)->default(0);
            $table->string('status', 20)->default('running');
            $table->text('message')->nullable();
            $table->timestamps();
        });

        DB::table('ledger_accounts')->insertOrIgnore([
            'code' => 'bonus_funds',
            'name' => 'Bonus wallet funds',
            'type' => 'liability',
            'description' => 'Unspent promotional balance owed for bidding use.',
            'created_at' => now('UTC'),
            'updated_at' => now('UTC'),
        ]);

        $programs = [
            [
                'type' => 'welcome',
                'enabled' => false,
                'amount' => '10.00',
                'title_en' => 'Welcome Bonus',
                'title_am' => 'የእንኳን ደህና መጡ ቦነስ',
                'description_en' => 'A one-time bonus for new verified participants.',
                'description_am' => 'ለአዲስ የተረጋገጡ ተሳታፊዎች የአንድ ጊዜ ቦነስ።',
                'expiry_days' => 30,
                'welcome_after_phone_verification' => true,
                'display_order' => 1,
                'created_at' => now('UTC'),
                'updated_at' => now('UTC'),
            ],
            [
                'type' => 'loyalty',
                'enabled' => false,
                'amount' => '10.00',
                'title_en' => 'Loyalty Bonus',
                'title_am' => 'የታማኝነት ቦነስ',
                'description_en' => 'Earn a bonus after the required number of valid bids.',
                'description_am' => 'የሚያስፈልገውን ትክክለኛ የጨረታ ብዛት ሲያሟሉ ቦነስ ያግኙ።',
                'expiry_days' => 30,
                'loyalty_required_bids' => 5,
                'loyalty_repeats' => false,
                'loyalty_max_awards_per_user' => 1,
                'display_order' => 2,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'type' => 'deposit',
                'enabled' => false,
                'amount' => '10.00',
                'title_en' => 'Deposit Bonus',
                'title_am' => 'የተቀማጭ ቦነስ',
                'description_en' => 'Receive a bonus after a qualifying confirmed deposit.',
                'description_am' => 'ብቁ የሆነ ተቀማጭ ሂሳብ ከተረጋገጠ በኋላ ቦነስ ያግኙ።',
                'expiry_days' => 30,
                'deposit_minimum' => '100.00',
                'deposit_first_only' => false,
                'display_order' => 3,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ];
        foreach ($programs as $program) {
            DB::table('bonus_programs')->insert($program + [
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bonus_expiry_runs');
        Schema::dropIfExists('bonus_transactions');
        Schema::dropIfExists('bonus_programs');
        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropColumn('bonus_amount');
        });
        Schema::table('wallets', function (Blueprint $table): void {
            $table->dropColumn('bonus_balance');
        });
    }
};
