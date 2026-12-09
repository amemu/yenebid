<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('name');
            $table->string('phone', 32)->nullable()->unique()->after('email');
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->string('status')->default('pending')->index()->after('password');
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->boolean('two_factor_enabled')->default(false);
            $table->string('two_factor_code')->nullable();
            $table->timestamp('two_factor_expires_at')->nullable();
            $table->string('identity_status')->default('unverified')->index();
            $table->string('suspension_reason')->nullable();
            $table->timestamp('last_login_at')->nullable();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('group')->default('general');
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['role_id', 'user_id']);
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('country')->default('Ethiopia');
            $table->timestamp('terms_accepted_at')->nullable();
            $table->timestamp('privacy_accepted_at')->nullable();
            $table->string('identity_document_path')->nullable();
            $table->timestamp('identity_submitted_at')->nullable();
            $table->timestamp('identity_reviewed_at')->nullable();
            $table->string('identity_rejection_reason')->nullable();
            $table->string('avatar_path')->nullable();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('type');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('currency', 3)->default('ETB');
            $table->decimal('available_balance', 18, 2)->default(0);
            $table->decimal('reserved_balance', 18, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('auction_items', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description');
            $table->string('condition');
            $table->string('location')->nullable();
            $table->decimal('estimated_value', 18, 2)->nullable();
            $table->decimal('min_bid', 18, 2);
            $table->decimal('max_bid', 18, 2);
            $table->unsignedTinyInteger('bid_precision')->default(2);
            $table->decimal('participation_fee', 18, 2);
            $table->decimal('bid_fee', 18, 2)->default(0);
            $table->timestamp('opens_at')->index();
            $table->timestamp('closes_at')->index();
            $table->unsignedInteger('winner_payment_hours')->default(72);
            $table->unsignedInteger('grace_hours')->default(24);
            $table->text('collection_terms')->nullable();
            $table->text('terms');
            $table->string('status')->default('draft')->index();
            $table->string('auction_type')->default('lowest_unique_bid');
            $table->string('bids_per_user')->default('multiple');
            $table->boolean('allow_repeated_amounts')->default(true);
            $table->boolean('allow_bid_withdrawal')->default(false);
            $table->string('result_publication')->default('admin_approval');
            $table->string('no_winner_policy')->default('refund_participation_fee');
            $table->string('cancellation_policy')->default('refund_participation_fee');
            $table->string('default_consequence')->default('forfeit_win');
            $table->boolean('reauction_on_default')->default(false);
            $table->boolean('alternate_winner_allowed')->default(false);
            $table->boolean('is_featured')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('auction_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auction_items')->cascadeOnDelete();
            $table->string('path');
            $table->string('disk')->default('public');
            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('driver');
            $table->boolean('enabled')->default(false);
            $table->decimal('fee_percent', 8, 4)->default(0);
            $table->decimal('fee_flat', 18, 2)->default(0);
            $table->text('instructions')->nullable();
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_method_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->decimal('fee', 18, 2)->default(0);
            $table->decimal('charged_amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('status')->index();
            $table->string('provider_reference')->nullable()->unique();
            $table->string('idempotency_key')->unique();
            $table->string('checkout_token')->nullable();
            $table->json('payload')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('event_key')->unique();
            $table->string('status')->default('received');
            $table->json('payload')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('bids', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('auction_id')->constrained('auction_items')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedTinyInteger('precision');
            $table->string('status')->default('accepted')->index();
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamp('submitted_at')->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('invalidated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invalidated_at')->nullable();
            $table->text('invalidation_reason')->nullable();
            $table->timestamps();
            $table->index(['auction_id', 'amount_minor']);
            $table->index(['auction_id', 'user_id']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('wallet_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('type')->index();
            $table->string('direction');
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3);
            $table->string('status')->default('posted');
            $table->decimal('balance_after', 18, 2);
            $table->foreignId('auction_id')->nullable()->constrained('auction_items')->nullOnDelete();
            $table->foreignId('bid_id')->nullable()->constrained('bids')->nullOnDelete();
            $table->foreignId('payment_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_reference')->nullable();
            $table->string('idempotency_key')->unique();
            $table->string('description');
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'type']);
        });

        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_transaction_id')->constrained()->restrictOnDelete();
            $table->foreignId('ledger_account_id')->constrained()->restrictOnDelete();
            $table->foreignId('wallet_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('debit', 18, 2)->default(0);
            $table->decimal('credit', 18, 2)->default(0);
            $table->string('currency', 3);
            $table->timestamps();
            $table->index(['ledger_account_id', 'wallet_id']);
        });

        Schema::create('auction_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auction_items')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status')->default('active')->index();
            $table->decimal('fee_amount', 18, 2);
            $table->string('idempotency_key')->unique();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('joined_at');
            $table->timestamps();
            $table->unique(['auction_id', 'user_id']);
        });

        Schema::create('auction_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->unique()->constrained('auction_items')->restrictOnDelete();
            $table->string('status')->index();
            $table->foreignId('winner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('winning_bid_id')->nullable()->constrained('bids')->nullOnDelete();
            $table->decimal('winning_amount', 18, 2)->nullable();
            $table->string('algorithm_version');
            $table->string('dataset_hash');
            $table->unsignedInteger('eligible_bid_count')->default(0);
            $table->timestamp('calculated_at');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamp('payment_due_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('auction_result_details', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_result_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedInteger('frequency');
            $table->boolean('is_unique');
            $table->foreignId('bid_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_winning')->default(false);
            $table->timestamps();
            $table->index(['auction_result_id', 'amount_minor']);
        });

        Schema::create('auction_settlements', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('auction_id')->unique()->constrained('auction_items')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('auction_result_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('status')->index();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->string('idempotency_key')->nullable()->unique();
            $table->text('default_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('auction_id')->nullable()->constrained('auction_items')->nullOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('auction_participants')->nullOnDelete();
            $table->foreignId('wallet_transaction_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('currency', 3)->default('ETB');
            $table->string('reason');
            $table->string('status')->default('posted');
            $table->string('idempotency_key')->unique();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auction_items')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('settlement_id')->constrained('auction_settlements')->restrictOnDelete();
            $table->string('status')->default('pending')->index();
            $table->string('method')->nullable();
            $table->text('instructions')->nullable();
            $table->text('admin_notes')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type')->index();
            $table->string('title');
            $table->text('body');
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'read_at']);
        });

        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id')->constrained()->cascadeOnDelete();
            $table->string('channel');
            $table->string('status');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->string('status')->default('open')->index();
            $table->string('priority')->default('normal');
            $table->timestamps();
        });

        Schema::create('support_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('type')->default('string');
            $table->string('group')->default('general');
            $table->string('label');
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action')->index();
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('contents', function (Blueprint $table) {
            $table->id();
            $table->string('group')->index();
            $table->string('slug')->unique();
            $table->string('title');
            $table->longText('body');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('account_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action')->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('ledger_accounts')->insert([
            ['code' => 'gateway_clearing', 'name' => 'Payment gateway clearing', 'type' => 'asset', 'description' => 'Funds confirmed by the payment provider and not yet withdrawn.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'customer_funds', 'name' => 'Customer wallet funds', 'type' => 'liability', 'description' => 'Balances owed to wallet holders. This is not platform revenue.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'participation_revenue', 'name' => 'Participation fee revenue', 'type' => 'revenue', 'description' => 'Participation fees retained under the published auction policy.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'bid_fee_revenue', 'name' => 'Bid submission fee revenue', 'type' => 'revenue', 'description' => 'Optional per-bid charges.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'settlement_holding', 'name' => 'Auction settlement holding', 'type' => 'liability', 'description' => 'Winning payments collected and held until collection or delivery.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'adjustments', 'name' => 'Administrative adjustments', 'type' => 'equity', 'description' => 'Offset account for authorized manual corrections.', 'created_at' => $now, 'updated_at' => $now],
            ['code' => 'promotional_expense', 'name' => 'Promotional credits', 'type' => 'expense', 'description' => 'Promotional wallet credits, when enabled.', 'created_at' => $now, 'updated_at' => $now],
        ]);

        $roles = [
            ['name' => 'Administrator', 'slug' => 'admin', 'description' => 'Full platform administration'],
            ['name' => 'Finance', 'slug' => 'finance', 'description' => 'Wallets, deposits, settlements, and reports'],
            ['name' => 'Support', 'slug' => 'support', 'description' => 'Customer support tickets'],
            ['name' => 'Participant', 'slug' => 'participant', 'description' => 'Registered auction participant'],
        ];
        foreach ($roles as $role) {
            DB::table('roles')->insert($role + ['created_at' => $now, 'updated_at' => $now]);
        }

        $permissions = [
            ['name' => 'Manage users', 'slug' => 'users.manage', 'group' => 'people'],
            ['name' => 'Manage roles', 'slug' => 'roles.manage', 'group' => 'people'],
            ['name' => 'Manage auctions', 'slug' => 'auctions.manage', 'group' => 'auctions'],
            ['name' => 'Review results', 'slug' => 'results.review', 'group' => 'auctions'],
            ['name' => 'View bids', 'slug' => 'bids.view', 'group' => 'auctions'],
            ['name' => 'Invalidate bids', 'slug' => 'bids.invalidate', 'group' => 'auctions'],
            ['name' => 'Manage wallets', 'slug' => 'wallets.manage', 'group' => 'finance'],
            ['name' => 'Adjust wallets', 'slug' => 'wallets.adjust', 'group' => 'finance'],
            ['name' => 'Verify payments', 'slug' => 'payments.verify', 'group' => 'finance'],
            ['name' => 'Manage settlements', 'slug' => 'settlements.manage', 'group' => 'finance'],
            ['name' => 'Manage refunds', 'slug' => 'refunds.manage', 'group' => 'finance'],
            ['name' => 'View reports', 'slug' => 'reports.view', 'group' => 'finance'],
            ['name' => 'Manage deliveries', 'slug' => 'deliveries.manage', 'group' => 'operations'],
            ['name' => 'Manage tickets', 'slug' => 'tickets.manage', 'group' => 'operations'],
            ['name' => 'Manage content', 'slug' => 'content.manage', 'group' => 'system'],
            ['name' => 'Manage settings', 'slug' => 'settings.manage', 'group' => 'system'],
            ['name' => 'View audit logs', 'slug' => 'audit.view', 'group' => 'system'],
        ];
        foreach ($permissions as $permission) {
            DB::table('permissions')->insert($permission + ['created_at' => $now, 'updated_at' => $now]);
        }

        $adminRoleId = DB::table('roles')->where('slug', 'admin')->value('id');
        $financeRoleId = DB::table('roles')->where('slug', 'finance')->value('id');
        $supportRoleId = DB::table('roles')->where('slug', 'support')->value('id');
        $permissionIds = DB::table('permissions')->pluck('id', 'slug');

        foreach ($permissionIds as $id) {
            DB::table('permission_role')->insert(['permission_id' => $id, 'role_id' => $adminRoleId]);
        }
        foreach (['wallets.manage', 'wallets.adjust', 'payments.verify', 'settlements.manage', 'refunds.manage', 'reports.view', 'audit.view'] as $slug) {
            DB::table('permission_role')->insert(['permission_id' => $permissionIds[$slug], 'role_id' => $financeRoleId]);
        }
        foreach (['tickets.manage', 'users.manage'] as $slug) {
            DB::table('permission_role')->insert(['permission_id' => $permissionIds[$slug], 'role_id' => $supportRoleId]);
        }

        DB::table('payment_methods')->insert([
            [
                'code' => 'sandbox',
                'name' => 'Sandbox checkout',
                'driver' => 'sandbox',
                'enabled' => true,
                'fee_percent' => 0,
                'fee_flat' => 0,
                'instructions' => 'Development checkout. Wallet credit happens only after the server confirms this payment. Disable this method before production.',
                'config' => json_encode(['environment' => 'local']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'chapa',
                'name' => 'Chapa',
                'driver' => 'chapa',
                'enabled' => false,
                'fee_percent' => 0,
                'fee_flat' => 0,
                'instructions' => 'Enable after CHAPA_SECRET_KEY is set and the merchant account is approved.',
                'config' => json_encode([]),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'manual',
                'name' => 'Bank transfer',
                'driver' => 'manual',
                'enabled' => true,
                'fee_percent' => 0,
                'fee_flat' => 0,
                'instructions' => 'Transfer the exact amount and submit the bank reference. An administrator must verify the transfer before the wallet is credited.',
                'config' => json_encode(['account_name' => '5Santim Auctions', 'bank' => 'Configure the receiving account in system settings']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'code' => 'starpay',
                'name' => 'StarPay',
                'driver' => 'starpay',
                'enabled' => false,
                'fee_percent' => 0,
                'fee_flat' => 0,
                'instructions' => 'Direct Telebirr, CBE Birr, and other StarPay wallets. Participants pick a wallet in the Fund wallet modal. Configure STARPAY_SECRET_KEY and STARPAY_WEBHOOK_SECRET before enabling.',
                'config' => json_encode(['mode' => 'direct']),
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE wallets ADD CONSTRAINT wallets_balance_nonnegative CHECK (available_balance >= 0 AND reserved_balance >= 0)');
            DB::statement('ALTER TABLE auction_items ADD CONSTRAINT auction_items_bid_range CHECK (min_bid <= max_bid AND participation_fee >= 0 AND bid_fee >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_activities');
        Schema::dropIfExists('contents');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('support_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('auction_settlements');
        Schema::dropIfExists('auction_result_details');
        Schema::dropIfExists('auction_results');
        Schema::dropIfExists('auction_participants');
        Schema::dropIfExists('ledger_entries');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('bids');
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('payment_transactions');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('auction_images');
        Schema::dropIfExists('auction_items');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('ledger_accounts');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('user_profiles');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'username', 'phone', 'phone_verified_at', 'status', 'two_factor_secret',
                'two_factor_confirmed_at', 'two_factor_enabled', 'two_factor_code',
                'two_factor_expires_at', 'identity_status', 'suspension_reason', 'last_login_at',
            ]);
        });
    }
};
