<?php

namespace Database\Seeders;

use App\Models\Content;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class CmsPagesSeeder extends Seeder
{
    public function run(): void
    {
        $supportEmail = (string) SystemSetting::get('support_email', 'support@5santim.com');
        $supportPhone = (string) SystemSetting::get('support_phone', '+251911000000');
        $office = (string) SystemSetting::get('office_address', 'Bole, Addis Ababa, Ethiopia');

        $terms = File::get(database_path('seeders/data/terms.html'));
        $terms = str_replace(
            [
                '[Date]',
                '[amount]',
                '[7]',
                '[email / phone]',
                '[Business address]',
                '[Phone number]',
                '[Email address]',
                '[License number]',
                '[city, e.g., Addis Ababa]',
                '[adjust if needed]',
                '[Optional: balance expires after [X] months of account inactivity.]',
            ],
            [
                now()->format('d M Y'),
                'as published on the Website',
                '7',
                $supportEmail.' / '.$supportPhone,
                $office,
                $supportPhone,
                $supportEmail,
                'Available on request',
                'Addis Ababa',
                '',
                '',
            ],
            $terms,
        );

        $help = File::get(database_path('seeders/data/help-center.html'));
        $helpAm = File::get(database_path('seeders/data/help-center.am.html'));
        $termsAm = File::get(database_path('seeders/data/terms.am.html'));
        $termsAm = str_replace(
            ['[Date]', '[amount]', '[7]', '[email / phone]', '[Business address]', '[Phone number]', '[Email address]', '[License number]', '[city, e.g., Addis Ababa]', '[adjust if needed]', '[Optional: balance expires after [X] months of account inactivity.]'],
            [now()->format('d M Y'), 'በድረ-ገጹ ላይ እንደታተመው', '7', e($supportEmail.' / '.$supportPhone), e($office), e($supportPhone), e($supportEmail), 'በጥያቄ ጊዜ ይገኛል', 'አዲስ አበባ', '', ''],
            $termsAm,
        );

        $pages = [
            [
                'group' => 'page',
                'slug' => 'how-it-works',
                'title' => 'How it works',
                'title_am' => 'እንዴት ይሰራል',
                'seo_title' => 'How 5Santim lowest unique bid auctions work',
                'seo_description' => 'Learn how to register, pay only the entry fee, place a sealed bid, and pay the winning amount at handover.',
                'seo_keywords' => 'how it works, 5Santim, lowest unique bid, sealed auction Ethiopia',
                'body' => 'Pay only the published entry fee to submit a sealed bid within the published range. Your sealed bid is not deducted from your wallet. If you win, pay the winning amount to an administrator when the item is handed over.',
                'body_am' => 'በታተመው ክልል ውስጥ የታሸገ ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይክፈሉ። የታሸገው መጠን ከቦርሳዎ አይቀነስም። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
                'seo_title_am' => 'የ5Santim ዝቅተኛ ልዩ ጨረታ እንዴት ይሰራል',
                'seo_description_am' => 'በ5Santim መመዝገብ፣ የመግቢያ ክፍያ መክፈል፣ የታሸገ ጨረታ ማቅረብ እና ካሸነፉ በርክክብ ጊዜ መክፈል ይማሩ።',
                'seo_keywords_am' => 'እንዴት ይሰራል፣ 5Santim፣ ዝቅተኛ ልዩ ጨረታ፣ የመግቢያ ክፍያ',
                'sort_order' => 1,
            ],
            [
                'group' => 'page',
                'slug' => 'help-center',
                'title' => 'Help Center',
                'title_am' => 'የእርዳታ ማዕከል',
                'seo_title' => '5Santim Help Center — wallet, bids, winners & support',
                'seo_description' => 'Detailed 5Santim help for wallet deposits, sealed bidding, results, item collection, refunds, account security, and contacting support.',
                'seo_keywords' => '5Santim help, wallet deposit, sealed bid help, auction support Ethiopia',
                'body' => $help,
                'body_am' => $helpAm,
                'seo_title_am' => 'የ5Santim የእርዳታ ማዕከል — ቦርሳ፣ ጨረታ፣ አሸናፊዎች እና ድጋፍ',
                'seo_description_am' => 'ስለ 5Santim ተቀማጭ፣ የታሸገ ጨረታ፣ ውጤት፣ ዕቃ መሰብሰብ፣ የአካውንት ደህንነት እና ድጋፍ ዝርዝር መመሪያ።',
                'seo_keywords_am' => '5Santim እርዳታ፣ የቦርሳ ተቀማጭ፣ የጨረታ ድጋፍ፣ ኢትዮጵያ',
                'sort_order' => 2,
            ],
            [
                'group' => 'page',
                'slug' => 'terms',
                'title' => 'Terms and conditions',
                'title_am' => 'የጨረታ ውሎች እና ሁኔታዎች',
                'seo_title' => '5Santim Auction Terms and Conditions',
                'seo_description' => 'Official 5Santim terms for lowest unique bid auctions, participation fees, no-refund policy, winner collection, fair play, and liability.',
                'seo_keywords' => '5Santim terms, auction terms Ethiopia, participation fee, no refund',
                'body' => $terms,
                'body_am' => $termsAm,
                'seo_title_am' => 'የ5Santim የጨረታ ውሎች እና ሁኔታዎች',
                'seo_description_am' => 'በ5Santim ዝቅተኛ ልዩ ጨረታዎች፣ የመሳተፊያ ክፍያዎች፣ በርክክብ ጊዜ የአሸናፊነት ክፍያ እና ፍትሃዊ ጨዋታ ላይ የሚመለከቱ ውሎች።',
                'seo_keywords_am' => '5Santim ውሎች፣ የጨረታ ውሎች፣ ኢትዮጵያ፣ የመሳተፊያ ክፍያ',
                'sort_order' => 3,
            ],
            [
                'group' => 'page',
                'slug' => 'privacy',
                'title' => 'Privacy policy',
                'title_am' => 'የግላዊነት መመሪያ',
                'seo_title' => '5Santim Privacy Policy',
                'seo_description' => 'How 5Santim collects and uses account, wallet, bid, and audit data to operate sealed auctions and settlement in Ethiopia.',
                'seo_keywords' => '5Santim privacy, data protection, auction privacy Ethiopia',
                'body' => '<article class="cms-prose"><p>5Santim stores account, wallet, bid, and audit records required to operate sealed auctions and financial settlement. Bid amounts stay confidential until results are published according to the auction policy.</p><p>We do not sell your personal data. We may share it with payment providers, authorities when legally required, and service providers who help us operate the Website. See the Terms for full privacy and data-protection clauses.</p></article>',
                'body_am' => '<article class="cms-prose"><p>5Santim የታሸጉ ጨረታዎችን እና የፋይናንስ ሂሳብ ለማስተዳደር የአካውንት፣ የቦርሳ፣ የጨረታ እና የኦዲት መዝገቦችን ያከማቻል። የጨረታ መጠኖች ውጤቱ እስኪታተም ድረስ ሚስጥራዊ ይቆያሉ።</p><p>የግል መረጃዎን አንሸጥም። በህግ ሲጠየቅ ለክፍያ አቅራቢዎች፣ ለባለስልጣናት እና ድረ-ገጹን ለሚያስተዳድሩ አገልግሎት ሰጪዎች ልናጋራ እንችላለን። ዝርዝሩን በውሎች ገጽ ያንብቡ።</p></article>',
                'seo_title_am' => 'የ5Santim የግላዊነት መመሪያ',
                'seo_description_am' => '5Santim የአካውንት፣ የቦርሳ፣ የጨረታ እና የኦዲት መረጃን እንዴት እንደሚሰበስብና እንደሚጠቀም ይወቁ።',
                'sort_order' => 4,
            ],
            [
                'group' => 'page',
                'slug' => 'contact',
                'title' => 'Contact us',
                'title_am' => 'ያግኙን',
                'seo_title' => 'Contact 5Santim',
                'seo_description' => 'Contact 5Santim for wallet help, auction questions, or pickup support in Addis Ababa via form, Telegram, or WhatsApp.',
                'seo_keywords' => 'contact 5Santim, auction support Addis Ababa',
                'body' => 'Reach 5Santim for wallet help, auction questions, or pickup support. Use the form, Telegram, or WhatsApp — we respond during business hours in Addis Ababa.',
                'body_am' => 'ስለ ቦርሳ፣ ጨረታ ወይም ዕቃ መሰብሰብ እርዳታ ለማግኘት 5Santimን ያግኙ። ቅጹን፣ Telegram ወይም WhatsAppን ይጠቀሙ፤ በአዲስ አበባ የሥራ ሰዓት እንመልሳለን።',
                'seo_title_am' => '5Santimን ያግኙ',
                'seo_description_am' => 'ስለ ቦርሳ፣ ጨረታ ወይም ዕቃ መሰብሰብ ድጋፍ ከ5Santim ጋር ይገናኙ።',
                'sort_order' => 5,
            ],
            [
                'group' => 'page',
                'slug' => 'home',
                'title' => 'Win with the lowest unique bid',
                'title_am' => 'በዝቅተኛው ልዩ ጨረታ ያሸንፉ',
                'seo_title' => '5Santim · Lowest unique bid auctions in Ethiopia',
                'seo_description' => 'Pay only the participation fee to place a sealed bid. Winners pay the winning amount at handover.',
                'seo_keywords' => '5Santim, lowest unique bid Ethiopia, sealed auction, ETB wallet',
                'body' => 'Pay only the published entry fee to submit a sealed bid. If you win, pay the winning amount to an administrator when the item is handed over.',
                'body_am' => 'የታሸገ ጨረታ ለማቅረብ የታተመውን የመግቢያ ክፍያ ብቻ ይክፈሉ። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
                'seo_title_am' => '5Santim · በኢትዮጵያ ዝቅተኛ ልዩ ጨረታዎች',
                'seo_description_am' => 'የታሸገ ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይክፈሉ። ካሸነፉ የማሸነፊያውን መጠን በርክክብ ጊዜ ይክፈሉ።',
                'seo_keywords_am' => '5Santim፣ ዝቅተኛ ልዩ ጨረታ፣ ኢትዮጵያ፣ ETB ቦርሳ',
                'sort_order' => 1,
            ],
            [
                'group' => 'seo',
                'slug' => 'auctions',
                'title' => 'Auctions listing',
                'title_am' => 'የጨረታ ዝርዝር',
                'seo_title' => 'Live & upcoming 5Santim auctions',
                'seo_description' => 'Browse live, upcoming, and completed 5Santim sealed auctions. Filter by category and sort by closing time or entry fee.',
                'seo_keywords' => 'live auctions Ethiopia, 5Santim auctions, upcoming sealed bids',
                'seo_title_am' => 'የ5Santim ቀጥታ እና የሚመጡ ጨረታዎች',
                'seo_description_am' => 'የ5Santim ቀጥታ፣ የሚመጡ እና የተጠናቀቁ ጨረታዎችን በምድብ ይመልከቱ።',
                'seo_keywords_am' => 'የጨረታ ዝርዝር፣ 5Santim፣ ኢትዮጵያ ጨረታ',
                'body' => 'Browse active, upcoming, and completed auctions. Open a listing to review the item, bid range, and entry fee before you join.',
                'body_am' => 'ቀጥታ፣ የሚመጡ እና የተጠናቀቁ ጨረታዎችን ይመልከቱ። ከመሳተፍዎ በፊት ዕቃውን፣ የጨረታ መጠን ክልሉን እና የመግቢያ ክፍያውን ለማየት ዝርዝሩን ይክፈቱ።',
                'sort_order' => 2,
            ],
            [
                'group' => 'seo',
                'slug' => 'winners',
                'title' => 'Winners',
                'title_am' => 'አሸናፊዎች',
                'seo_title' => '5Santim published winners',
                'seo_description' => 'See published 5Santim auction winners and recent lowest unique bid results.',
                'seo_keywords' => '5Santim winners, auction results Ethiopia',
                'seo_title_am' => 'የ5Santim የታተሙ አሸናፊዎች',
                'seo_description_am' => 'የ5Santim የታተሙ የጨረታ አሸናፊዎችንና የቅርብ ውጤቶችን ይመልከቱ።',
                'seo_keywords_am' => '5Santim አሸናፊዎች፣ የጨረታ ውጤቶች፣ ኢትዮጵያ',
                'body' => 'See published auction results and the winning amounts. Product names and winner details remain as recorded for each result.',
                'body_am' => 'የታተሙ የጨረታ ውጤቶችንና የማሸነፊያ መጠኖችን ይመልከቱ። የዕቃ ስሞችና የአሸናፊ ዝርዝሮች በተመዘገቡበት ቋንቋ ይታያሉ።',
                'sort_order' => 3,
            ],
            [
                'group' => 'seo',
                'slug' => 'login',
                'title' => 'Login',
                'title_am' => 'ግባ',
                'seo_title' => 'Sign in to 5Santim',
                'seo_description' => 'Sign in to your 5Santim account to manage your wallet, bids, and auctions.',
                'seo_keywords' => '5Santim login, auction account Ethiopia',
                'seo_title_am' => 'ወደ 5Santim አካውንትዎ ይግቡ',
                'seo_description_am' => 'ቦርሳዎን፣ ጨረታዎችዎን እና ውጤቶችዎን ለማስተዳደር ወደ 5Santim ይግቡ።',
                'body' => 'Login SEO record.',
                'sort_order' => 4,
            ],
            [
                'group' => 'seo',
                'slug' => 'register',
                'title' => 'Register',
                'title_am' => 'ይመዝገቡ',
                'seo_title' => 'Create your 5Santim account',
                'seo_description' => 'Register for 5Santim with your Ethiopian mobile number and start participating in sealed lowest unique bid auctions.',
                'seo_keywords' => '5Santim register, create auction account Ethiopia',
                'seo_title_am' => 'የ5Santim አካውንት ይፍጠሩ',
                'seo_description_am' => 'በኢትዮጵያ ሞባይል ቁጥርዎ በ5Santim ይመዝገቡ እና በዝቅተኛ ልዩ ጨረታዎች ይሳተፉ።',
                'body' => 'Register SEO record.',
                'sort_order' => 5,
            ],
        ];

        foreach ($pages as $page) {
            Content::query()->updateOrCreate(
                ['slug' => $page['slug']],
                $page + [
                    'og_image' => null,
                    'is_published' => true,
                ],
            );
        }

        SystemSetting::put('platform_name', '5Santim', 'string', 'general', 'Platform name');
        SystemSetting::put(
            'seo_default_title',
            '5Santim · Lowest unique bid auctions',
            'string',
            'seo',
            'Default SEO title',
        );
        SystemSetting::put(
            'seo_default_description',
            '5Santim sealed lowest unique bid auctions in Ethiopia. Fund your ETB wallet, pay the entry fee, and win with the lowest unique bid.',
            'string',
            'seo',
            'Default SEO description',
        );
        SystemSetting::put(
            'seo_default_keywords',
            '5Santim, lowest unique bid, auction Ethiopia, sealed bid, ETB wallet',
            'string',
            'seo',
            'Default SEO keywords',
        );
        SystemSetting::put(
            'seo_default_image',
            asset('images/brand/5santim-logo-color-400w.png'),
            'string',
            'seo',
            'Default Open Graph image URL',
        );
    }
}
