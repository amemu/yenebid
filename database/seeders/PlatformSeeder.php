<?php

namespace Database\Seeders;

use App\Models\Auction;
use App\Models\AuctionImage;
use App\Models\AuctionParticipant;
use App\Models\AuctionResult;
use App\Models\AuctionResultDetail;
use App\Models\AuctionSettlement;
use App\Models\Bid;
use App\Models\Category;
use App\Models\Content;
use App\Models\Delivery;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\WalletService;
use App\Services\WinnerCalculator;
use App\Support\Money;
use App\Support\Reference;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class PlatformSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->updateOrCreate(
            ['phone' => '+251911645867'],
            [
                'name' => 'YeneBid Administrator',
                'username' => null,
                'email' => null,
                'password' => Hash::make('123456'),
                'status' => 'active',
                'email_verified_at' => null,
                'phone_verified_at' => now(),
                'identity_status' => 'verified',
            ],
        );

        UserProfile::query()->updateOrCreate(
            ['user_id' => $admin->id],
            [
                'address' => 'Bole, Addis Ababa',
                'city' => 'Addis Ababa',
                'country' => 'Ethiopia',
                'terms_accepted_at' => now(),
                'privacy_accepted_at' => now(),
            ],
        );

        $adminRole = Role::query()->where('slug', 'admin')->firstOrFail();
        $participantRole = Role::query()->where('slug', 'participant')->firstOrFail();
        $admin->roles()->syncWithoutDetaching([$adminRole->id, $participantRole->id]);

        $this->seedSystemAdmins($adminRole);

        $demo = User::query()->updateOrCreate(
            ['phone' => '+251911000002'],
            [
                'name' => 'Demo Participant',
                'username' => null,
                'email' => null,
                'password' => Hash::make('password'),
                'status' => 'active',
                'email_verified_at' => null,
                'phone_verified_at' => now(),
                'identity_status' => 'verified',
            ],
        );

        UserProfile::query()->updateOrCreate(
            ['user_id' => $demo->id],
            [
                'address' => 'Kazanchis, Addis Ababa',
                'city' => 'Addis Ababa',
                'country' => 'Ethiopia',
                'terms_accepted_at' => now(),
                'privacy_accepted_at' => now(),
            ],
        );
        $demo->roles()->syncWithoutDetaching([$participantRole->id]);

        SystemSetting::put('require_phone_verification', true, 'bool', 'eligibility', 'Require phone OTP verification');
        SystemSetting::put('require_identity_verification', false, 'bool', 'eligibility', 'Require identity verification');
        SystemSetting::put('telegram_phone_auth', false, 'bool', 'telegram', 'Allow register with Telegram phone number');
        SystemSetting::put('telegram_login_widget', false, 'bool', 'telegram', 'Enable Telegram Login Widget on login/register');
        SystemSetting::put('telegram_bot_username', '', 'string', 'telegram', 'Telegram bot username (without @)');
        SystemSetting::put('telegram_bot_token', '', 'string', 'telegram', 'Telegram bot token (Login Widget verification)');
        SystemSetting::put('support_email', 'support@yenebid.test', 'string', 'support', 'Support email');
        SystemSetting::put('support_phone', '+251911000000', 'string', 'support', 'Support phone');
        SystemSetting::put('bank_transfer_instructions', 'Transfer to the YeneBid merchant account and keep the bank reference for verification.', 'string', 'payments', 'Bank transfer instructions');
        SystemSetting::put('platform_name', 'YeneBid', 'string', 'general', 'Platform name');
        SystemSetting::put('default_currency', 'ETB', 'string', 'general', 'Default currency');
        SystemSetting::put('contact_telegram', 'https://t.me/santim', 'string', 'contact', 'Telegram chat link');
        SystemSetting::put('contact_whatsapp', 'https://wa.me/251911000000', 'string', 'contact', 'WhatsApp chat link');
        SystemSetting::put('office_address', 'Bole, Addis Ababa, Ethiopia', 'string', 'contact', 'Office address');
        SystemSetting::put('office_map_embed', '', 'string', 'contact', 'Office map embed HTML (optional iframe)');
        SystemSetting::put('telegram_widget_enabled', true, 'bool', 'telegram', 'Show Telegram sticky chat button');
        SystemSetting::put('telegram_widget_url', 'https://t.me/santim', 'string', 'telegram', 'Telegram sticky button URL');
        SystemSetting::put('telegram_widget_label', 'Chat on Telegram', 'string', 'telegram', 'Telegram sticky button label');

        $categories = [
            ['name' => 'Electronics', 'slug' => 'electronics', 'description' => 'Phones, laptops, and accessories.', 'sort_order' => 1],
            ['name' => 'Home & Living', 'slug' => 'home-living', 'description' => 'Furniture and household goods.', 'sort_order' => 2],
            ['name' => 'Fashion', 'slug' => 'fashion', 'description' => 'Apparel and lifestyle items.', 'sort_order' => 3],
            ['name' => 'Experiences', 'slug' => 'experiences', 'description' => 'Travel and event packages.', 'sort_order' => 4],
        ];

        foreach ($categories as $category) {
            Category::query()->updateOrCreate(
                ['slug' => $category['slug']],
                $category + ['is_active' => true],
            );
        }

        $pages = [
            [
                'group' => 'page',
                'slug' => 'how-it-works',
                'title' => 'How it works',
                'body' => 'Pay only the published entry fee to submit a sealed bid within the published range. Your sealed bid is not deducted from your wallet. If you win, pay the winning amount at item handover.',
                'sort_order' => 1,
            ],
            [
                'group' => 'page',
                'slug' => 'help-center',
                'title' => 'Help Center',
                'body' => 'Updated by CmsPagesSeeder.',
                'sort_order' => 2,
            ],
            [
                'group' => 'page',
                'slug' => 'terms',
                'title' => 'Terms and conditions',
                'body' => 'Updated by CmsPagesSeeder.',
                'sort_order' => 3,
            ],
            [
                'group' => 'page',
                'slug' => 'privacy',
                'title' => 'Privacy policy',
                'body' => 'Updated by CmsPagesSeeder.',
                'sort_order' => 4,
            ],
            [
                'group' => 'page',
                'slug' => 'contact',
                'title' => 'Contact us',
                'body' => 'Reach YeneBid for wallet help, auction questions, or pickup support. Use the form, Telegram, or WhatsApp — we respond during business hours in Addis Ababa.',
                'sort_order' => 5,
            ],
            [
                'group' => 'how',
                'slug' => 'how-register',
                'title' => 'Register and verify',
                'body' => 'Create an account with your Ethiopian mobile number and verify by OTP before bidding.',
                'sort_order' => 1,
            ],
            [
                'group' => 'how',
                'slug' => 'how-entry-fee',
                'title' => 'Pay the entry fee',
                'body' => 'Fund your wallet and pay the auction entry fee set by the administrator to join.',
                'sort_order' => 2,
            ],
            [
                'group' => 'how',
                'slug' => 'how-sealed-bid',
                'title' => 'Submit a sealed bid',
                'body' => 'Enter an amount between the published minimum and maximum. Only the entry fee is deducted when you submit it; your sealed bid amount stays out of your wallet.',
                'sort_order' => 3,
            ],
            [
                'group' => 'how',
                'slug' => 'how-win',
                'title' => 'Lowest unique bid wins',
                'body' => 'After closing, the lowest amount that appears exactly once wins. If you win, pay that amount to an administrator when the item is handed over.',
                'sort_order' => 4,
            ],
            [
                'group' => 'faq',
                'slug' => 'faq-what-is-lub',
                'title' => 'What is a lowest unique bid?',
                'body' => 'It is the lowest bid amount that appears exactly once among all eligible submissions. Repeated amounts are duplicated and cannot win.',
                'sort_order' => 1,
            ],
            [
                'group' => 'faq',
                'slug' => 'faq-multiple-bids',
                'title' => 'Can I submit more than one bid?',
                'body' => 'Each auction sets its own bid limit. Where multiple bids are allowed, you pay the entry fee for each bid; the sealed bid amounts are not deducted from your wallet.',
                'sort_order' => 2,
            ],
            [
                'group' => 'faq',
                'slug' => 'faq-wallet',
                'title' => 'When is my wallet credited?',
                'body' => 'Only after server-side verification of a successful payment. Pending and failed deposits never increase available balance.',
                'sort_order' => 3,
            ],
            [
                'group' => 'faq',
                'slug' => 'faq-do-i-pay-bid-amount',
                'title' => 'Do I pay the bid amount?',
                'body' => 'No. You only pay the entry fee to place a bid. If you win, you pay your winning bid amount when the item is handed over.',
                'sort_order' => 4,
            ],
        ];

        foreach ($pages as $page) {
            Content::query()->updateOrCreate(
                ['slug' => $page['slug']],
                $page + ['is_published' => true],
            );
        }

        $electronics = Category::query()->where('slug', 'electronics')->firstOrFail();
        $home = Category::query()->where('slug', 'home-living')->firstOrFail();

        $electronicsLive = [
            [
                'title' => 'Flagship smartphone sealed auction',
                'slug' => 'flagship-smartphone-sealed-auction',
                'description' => 'Factory-sealed flagship smartphone. Winner pays only the lowest unique bid through the YeneBid wallet after results are published.',
                'estimated_value' => '45000.00',
                'min_bid' => '1.00',
                'max_bid' => '500.00',
                'closes_at' => now()->addDays(3),
                'is_featured' => true,
                'image' => 'images/catalog/phone.svg',
            ],
            [
                'title' => 'Noise-cancelling headphones',
                'slug' => 'noise-cancelling-headphones',
                'description' => 'Premium wireless headphones with active noise cancellation. Sealed lowest unique bid auction.',
                'estimated_value' => '12000.00',
                'min_bid' => '1.00',
                'max_bid' => '250.00',
                'closes_at' => now()->addDays(2),
                'is_featured' => true,
                'image' => 'images/catalog/placeholder.svg',
            ],
            [
                'title' => 'Ultrabook laptop 14"',
                'slug' => 'ultrabook-laptop-14',
                'description' => 'Lightweight productivity laptop. Join free and submit sealed bids within the published range.',
                'estimated_value' => '65000.00',
                'min_bid' => '1.00',
                'max_bid' => '800.00',
                'closes_at' => now()->addDays(4),
                'is_featured' => true,
                'image' => 'images/catalog/placeholder.svg',
            ],
            [
                'title' => '4K action camera kit',
                'slug' => '4k-action-camera-kit',
                'description' => 'Waterproof action camera with mounts. Lowest unique bid wins after the countdown.',
                'estimated_value' => '18000.00',
                'min_bid' => '1.00',
                'max_bid' => '350.00',
                'closes_at' => now()->addDays(5),
                'is_featured' => false,
                'image' => 'images/catalog/placeholder.svg',
            ],
            [
                'title' => 'Smartwatch sport edition',
                'slug' => 'smartwatch-sport-edition',
                'description' => 'GPS smartwatch with health sensors. Pay the entry fee, then submit a sealed bid within the published range.',
                'estimated_value' => '15000.00',
                'min_bid' => '1.00',
                'max_bid' => '300.00',
                'closes_at' => now()->addHours(30),
                'is_featured' => true,
                'image' => 'images/catalog/placeholder.svg',
            ],
        ];

        foreach ($electronicsLive as $item) {
            $image = $item['image'];
            unset($item['image']);
            $this->seedAuction($item + [
                'category_id' => $electronics->id,
                'condition' => 'new',
                'location' => 'Addis Ababa',
                'participation_fee' => '75.00',
                'opens_at' => now()->subHour(),
                'status' => 'live',
                'created_by' => $admin->id,
            ], $image);
        }

        $this->seedAuction([
            'title' => 'Designer lounge chair',
            'slug' => 'designer-lounge-chair',
            'category_id' => $home->id,
            'description' => 'Mid-century inspired lounge chair available for local collection in Addis Ababa.',
            'condition' => 'like_new',
            'location' => 'Addis Ababa',
            'estimated_value' => '18000.00',
            'min_bid' => '1.00',
            'max_bid' => '300.00',
            'participation_fee' => '75.00',
            'opens_at' => now()->addDay(),
            'closes_at' => now()->addDays(5),
            'status' => 'scheduled',
            'is_featured' => true,
            'created_by' => $admin->id,
        ], 'images/catalog/chair.svg');

        $this->seedAuction([
            'title' => 'Weekend stay voucher',
            'slug' => 'weekend-stay-voucher',
            'category_id' => Category::query()->where('slug', 'experiences')->value('id'),
            'description' => 'Two-night stay voucher for a partner property. Delivery is digital after winner settlement.',
            'condition' => 'new',
            'location' => 'Ethiopia',
            'estimated_value' => '12000.00',
            'min_bid' => '1.00',
            'max_bid' => '250.00',
            'participation_fee' => '75.00',
            'opens_at' => now()->subDays(2),
            'closes_at' => now()->addHours(6),
            'status' => 'live',
            'is_featured' => false,
            'created_by' => $admin->id,
        ], 'images/catalog/stay.svg');

        $participants = $this->seedParticipants($participantRole);
        $this->seedCompletedAuctions($admin, $participants, $electronics, $home);
        $this->seedLiveAuctionActivity($participants);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedAuction(array $attributes, string $imagePath): Auction
    {
        $defaults = [
            'bid_precision' => 2,
            'bid_fee' => '0.00',
            'winner_payment_hours' => 72,
            'grace_hours' => 24,
            'collection_terms' => 'Collect within 7 days of winner payment confirmation, or arrange delivery as agreed with support.',
            'terms' => 'Pay only the entry fee to join and submit a sealed bid between the published minimum and maximum. The sealed amount is not deducted from your wallet. If you win, pay the winning amount to an administrator at handover.',
            'auction_type' => 'lowest_unique_bid',
            'bids_per_user' => 'multiple',
            'allow_repeated_amounts' => false,
            'allow_bid_withdrawal' => false,
            'result_publication' => 'admin_approval',
            'no_winner_policy' => 'retain_participation_fee',
            'cancellation_policy' => 'retain_participation_fee',
            'default_consequence' => 'forfeit_win',
            'reauction_on_default' => false,
            'alternate_winner_allowed' => false,
            'published_at' => now(),
        ];

        $auction = Auction::query()->firstOrNew(['slug' => $attributes['slug']]);
        if (! $auction->exists) {
            $auction->reference = Reference::make('AUC');
        }
        $auction->fill(array_merge($defaults, $attributes));
        $auction->save();

        AuctionImage::query()->updateOrCreate(
            ['auction_id' => $auction->id, 'path' => $imagePath],
            [
                'disk' => 'public',
                'is_primary' => true,
                'sort_order' => 0,
            ],
        );

        return $auction->fresh();
    }

    /**
     * @return list<User>
     */
    private function seedParticipants(Role $participantRole): array
    {
        $profiles = [
            ['first_name' => 'Abebe', 'last_name' => 'Tesfaye', 'phone' => '+251911000011', 'city' => 'Addis Ababa'],
            ['first_name' => 'Sara', 'last_name' => 'Bekele', 'phone' => '+251911000012', 'city' => 'Adama'],
            ['first_name' => 'Yonas', 'last_name' => 'Hailu', 'phone' => '+251911000013', 'city' => 'Bahir Dar'],
            ['first_name' => 'Hiwot', 'last_name' => 'Alemu', 'phone' => '+251911000014', 'city' => 'Hawassa'],
            ['first_name' => 'Daniel', 'last_name' => 'Girma', 'phone' => '+251911000015', 'city' => 'Mekelle'],
            ['first_name' => 'Marta', 'last_name' => 'Assefa', 'phone' => '+251911000016', 'city' => 'Dire Dawa'],
        ];

        $users = [];
        $wallets = app(WalletService::class);

        foreach ($profiles as $profile) {
            $user = User::query()->updateOrCreate(
                ['phone' => $profile['phone']],
                [
                    'first_name' => $profile['first_name'],
                    'last_name' => $profile['last_name'],
                    'name' => trim($profile['first_name'].' '.$profile['last_name']),
                    'username' => null,
                    'email' => null,
                    'password' => Hash::make('password'),
                    'status' => 'active',
                    'phone_verified_at' => now(),
                    'identity_status' => 'verified',
                ],
            );

            UserProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'address' => $profile['city'].', Ethiopia',
                    'city' => $profile['city'],
                    'country' => 'Ethiopia',
                    'terms_accepted_at' => now(),
                ],
            );

            $user->roles()->syncWithoutDetaching([$participantRole->id]);
            $wallet = $wallets->provision($user);
            if ((float) $wallet->available_balance < 1000) {
                $wallets->credit(
                    $wallet,
                    '5000.00',
                    'deposit',
                    'seed-wallet:'.$user->id,
                    ['description' => 'Seed wallet funding', 'initiated_by' => $user->id],
                );
            }

            $users[] = $user->fresh();
        }

        return $users;
    }

    /**
     * @param  list<User>  $participants
     */
    private function seedCompletedAuctions(User $admin, array $participants, Category $electronics, Category $home): void
    {
        $catalog = [
            [
                'title' => 'Completed tablet auction',
                'slug' => 'completed-tablet-auction',
                'category_id' => $electronics->id,
                'description' => 'Published tablet auction with sealed bids and a confirmed winner.',
                'estimated_value' => '22000.00',
                'max_bid' => '400.00',
                'image' => 'images/catalog/placeholder.svg',
                'amounts' => ['12.00', '12.00', '18.00', '25.00', '25.00', '40.00'],
                'winner_index' => 2,
            ],
            [
                'title' => 'Completed speaker set',
                'slug' => 'completed-speaker-set',
                'category_id' => $electronics->id,
                'description' => 'Bluetooth speaker pair. Result published for participants.',
                'estimated_value' => '9000.00',
                'max_bid' => '200.00',
                'image' => 'images/catalog/placeholder.svg',
                'amounts' => ['7.00', '9.00', '9.00', '14.00', '14.00', '30.00'],
                'winner_index' => 0,
            ],
            [
                'title' => 'Completed desk lamp',
                'slug' => 'completed-desk-lamp',
                'category_id' => $home->id,
                'description' => 'Designer desk lamp collected after settlement.',
                'estimated_value' => '4500.00',
                'max_bid' => '150.00',
                'image' => 'images/catalog/chair.svg',
                'amounts' => ['5.00', '5.00', '11.00', '16.00', '16.00', '22.00'],
                'winner_index' => 2,
            ],
            [
                'title' => 'Completed kitchen mixer',
                'slug' => 'completed-kitchen-mixer',
                'category_id' => $home->id,
                'description' => 'Stand mixer auction closed with a unique low bid.',
                'estimated_value' => '16000.00',
                'max_bid' => '350.00',
                'image' => 'images/catalog/placeholder.svg',
                'amounts' => ['21.00', '21.00', '28.00', '33.00', '33.00', '45.00'],
                'winner_index' => 2,
            ],
            [
                'title' => 'Completed wireless earbuds',
                'slug' => 'completed-wireless-earbuds',
                'category_id' => $electronics->id,
                'description' => 'Noise-isolating earbuds. Winner list published.',
                'estimated_value' => '7500.00',
                'max_bid' => '180.00',
                'image' => 'images/catalog/placeholder.svg',
                'amounts' => ['3.00', '6.00', '6.00', '10.00', '10.00', '19.00'],
                'winner_index' => 0,
            ],
            [
                'title' => 'Completed camping tent',
                'slug' => 'completed-camping-tent',
                'category_id' => Category::query()->where('slug', 'experiences')->value('id') ?: $home->id,
                'description' => 'Four-person tent. Completed auction with bidder and winner lists.',
                'estimated_value' => '11000.00',
                'max_bid' => '260.00',
                'image' => 'images/catalog/stay.svg',
                'amounts' => ['8.00', '8.00', '13.00', '17.00', '17.00', '29.00'],
                'winner_index' => 2,
            ],
        ];

        foreach ($catalog as $index => $item) {
            $amounts = $item['amounts'];
            $winnerIndex = $item['winner_index'];
            $image = $item['image'];
            unset($item['amounts'], $item['winner_index'], $item['image']);

            $auction = $this->seedAuction($item + [
                'condition' => 'new',
                'location' => 'Addis Ababa',
                'min_bid' => '1.00',
                'participation_fee' => '75.00',
                'opens_at' => now()->subDays(14 - $index),
                'closes_at' => now()->subDays(7 - $index)->subHours(2),
                'status' => 'completed',
                'result_publication' => 'auto',
                'is_featured' => false,
                'created_by' => $admin->id,
                'pickup_location' => 'Bole collection desk',
                'pickup_instructions' => 'Bring phone OTP ID and Bid ID.',
            ], $image);

            $result = AuctionResult::query()->where('auction_id', $auction->id)->first();

            if (! $result) {
                $bids = [];
                foreach ($participants as $bidderIndex => $user) {
                    $amount = $amounts[$bidderIndex];
                    $parsed = Money::of($amount, 2);
                    $this->joinAuction($auction, $user, 'seed-join-completed:'.$auction->id.':'.$user->id);

                    $bids[] = Bid::query()->create([
                        'reference' => Reference::make('BID'),
                        'auction_id' => $auction->id,
                        'user_id' => $user->id,
                        'amount' => (string) $parsed,
                        'amount_minor' => (int) Money::minor($parsed, 2),
                        'precision' => 2,
                        'status' => 'accepted',
                        'idempotency_key' => 'seed-bid-completed:'.$auction->id.':'.$user->id,
                        'submitted_at' => $auction->closes_at->copy()->subHours(6 - $bidderIndex),
                        'ip_address' => '127.0.0.1',
                    ]);
                }

                $winningBid = $bids[$winnerIndex];
                $groups = collect($bids)->groupBy(fn (Bid $bid) => (string) $bid->amount_minor);
                $hash = hash('sha256', collect($bids)->map(fn (Bid $bid) => $bid->id.':'.$bid->amount_minor.':'.$bid->user_id)->implode('|'));

                $result = AuctionResult::query()->create([
                    'auction_id' => $auction->id,
                    'status' => 'published',
                    'winner_user_id' => $winningBid->user_id,
                    'winning_bid_id' => $winningBid->id,
                    'winning_amount' => (string) $winningBid->amount,
                    'algorithm_version' => WinnerCalculator::VERSION,
                    'dataset_hash' => $hash,
                    'eligible_bid_count' => count($bids),
                    'calculated_at' => $auction->closes_at->copy()->addMinute(),
                    'approved_by' => $admin->id,
                    'approved_at' => $auction->closes_at->copy()->addMinutes(5),
                    'published_at' => $auction->closes_at->copy()->addMinutes(10),
                    'payment_due_at' => $auction->closes_at->copy()->addDays(3),
                    'notes' => 'Lowest unique bid selected.',
                ]);

                foreach ($groups as $minor => $group) {
                    $sample = $group->first();
                    $isUnique = $group->count() === 1;
                    AuctionResultDetail::query()->create([
                        'auction_result_id' => $result->id,
                        'amount' => (string) $sample->amount,
                        'amount_minor' => (int) $minor,
                        'frequency' => $group->count(),
                        'is_unique' => $isUnique,
                        'bid_id' => $isUnique ? $sample->id : null,
                        'user_id' => $isUnique ? $sample->user_id : null,
                        'is_winning' => (int) $sample->id === (int) $winningBid->id,
                    ]);
                }
            }

            if (! $result->winner_user_id) {
                continue;
            }

            $settlement = AuctionSettlement::query()->updateOrCreate(
                ['auction_id' => $auction->id],
                [
                    'reference' => Reference::make('SET'),
                    'user_id' => $result->winner_user_id,
                    'auction_result_id' => $result->id,
                    'amount' => (string) $result->winning_amount,
                    'currency' => 'ETB',
                    'status' => 'paid',
                    'due_at' => $result->payment_due_at,
                    'paid_at' => $auction->closes_at->copy()->addDay(),
                    'idempotency_key' => 'seed-settle:'.$auction->id,
                ],
            );

            $deliveryStatuses = ['pending', 'preparing', 'ready', 'shipped', 'delivered', 'collected'];
            Delivery::query()->updateOrCreate(
                ['settlement_id' => $settlement->id],
                [
                    'auction_id' => $auction->id,
                    'user_id' => $result->winner_user_id,
                    'status' => $deliveryStatuses[$index % count($deliveryStatuses)],
                    'method' => $index % 2 === 0 ? 'collection' : 'delivery',
                    'instructions' => $auction->collection_terms,
                    'admin_notes' => 'Seed fulfillment record #'.($index + 1),
                    'status_changed_at' => $auction->closes_at->copy()->addDays(2),
                ],
            );
        }
    }

    private function seedSystemAdmins(Role $adminRole): void
    {
        $staff = [
            ['name' => 'Ops Admin', 'first_name' => 'Ops', 'last_name' => 'Admin', 'phone' => '+251911000101'],
            ['name' => 'Finance Admin', 'first_name' => 'Finance', 'last_name' => 'Admin', 'phone' => '+251911000102'],
        ];

        foreach ($staff as $profile) {
            $user = User::query()->updateOrCreate(
                ['phone' => $profile['phone']],
                [
                    'name' => $profile['name'],
                    'first_name' => $profile['first_name'],
                    'last_name' => $profile['last_name'],
                    'username' => null,
                    'email' => null,
                    'password' => Hash::make('123456'),
                    'status' => 'active',
                    'phone_verified_at' => now(),
                    'identity_status' => 'verified',
                ],
            );

            UserProfile::query()->updateOrCreate(
                ['user_id' => $user->id],
                [
                    'address' => 'Addis Ababa, Ethiopia',
                    'city' => 'Addis Ababa',
                    'country' => 'Ethiopia',
                    'terms_accepted_at' => now(),
                ],
            );

            $user->roles()->syncWithoutDetaching([$adminRole->id]);
        }
    }

    /**
     * @param  list<User>  $participants
     */
    private function seedLiveAuctionActivity(array $participants): void
    {
        $live = Auction::query()->where('status', 'live')->orderBy('id')->limit(6)->get();
        $amountSets = [
            ['15.00', '20.00', '20.00', '27.00', '35.00', '35.00'],
            ['4.00', '8.00', '8.00', '12.00', '18.00', '18.00'],
            ['10.00', '10.00', '16.00', '22.00', '22.00', '40.00'],
            ['6.00', '9.00', '9.00', '13.00', '21.00', '21.00'],
            ['2.00', '5.00', '5.00', '11.00', '17.00', '17.00'],
            ['19.00', '19.00', '24.00', '31.00', '31.00', '50.00'],
        ];

        foreach ($live as $auctionIndex => $auction) {
            $amounts = $amountSets[$auctionIndex] ?? $amountSets[0];
            foreach ($participants as $bidderIndex => $user) {
                $this->joinAuction($auction, $user, 'seed-join-live:'.$auction->id.':'.$user->id);
                $amount = $amounts[$bidderIndex];
                $parsed = Money::of($amount, 2);

                Bid::query()->firstOrCreate(
                    [
                        'auction_id' => $auction->id,
                        'user_id' => $user->id,
                        'status' => 'accepted',
                    ],
                    [
                        'reference' => Reference::make('BID'),
                        'amount' => (string) $parsed,
                        'amount_minor' => (int) Money::minor($parsed, 2),
                        'precision' => 2,
                        'idempotency_key' => 'seed-bid-live:'.$auction->id.':'.$user->id,
                        'submitted_at' => now()->subMinutes(30 - $bidderIndex),
                        'ip_address' => '127.0.0.1',
                    ],
                );
            }
        }
    }

    private function joinAuction(Auction $auction, User $user, string $idempotencyKey): void
    {
        AuctionParticipant::query()->firstOrCreate(
            [
                'auction_id' => $auction->id,
                'user_id' => $user->id,
            ],
            [
                'status' => 'active',
                'fee_amount' => (string) $auction->participation_fee,
                'idempotency_key' => $idempotencyKey,
                'joined_at' => now()->subDays(1),
            ],
        );
    }
}
