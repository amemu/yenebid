<?php

namespace Database\Seeders;

use App\Models\Content;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class CmsTranslationSeeder extends Seeder
{
    public function run(): void
    {
        $terms = Content::query()->firstOrCreate(
            ['slug' => 'terms'],
            [
                'group' => 'page',
                'title' => 'Terms and conditions',
                'body' => $this->englishTerms(),
                'seo_title' => '5Santim Auction Terms and Conditions',
                'sort_order' => 3,
                'is_published' => true,
            ],
        );
        $this->fillMissing($terms, [
            'title_am' => 'የጨረታ ውሎች እና ሁኔታዎች',
            'body_am' => $this->translatedTerms(),
            'seo_title_am' => 'የ5Santim የጨረታ ውሎች እና ሁኔታዎች',
            'seo_description_am' => 'በ5Santim ዝቅተኛ ልዩ ጨረታዎች፣ የመግቢያ ክፍያዎች፣ በርክክብ ጊዜ የአሸናፊነት ክፍያ እና ፍትሃዊ ጨዋታ ላይ የሚመለከቱ ውሎች።',
            'seo_keywords_am' => '5Santim ውሎች፣ የጨረታ ውሎች፣ ኢትዮጵያ፣ የመሳተፊያ ክፍያ',
        ]);

        $help = Content::query()->firstOrCreate(
            ['slug' => 'help-center'],
            [
                'group' => 'page',
                'title' => 'Help Center',
                'body' => File::get(database_path('seeders/data/help-center.html')),
                'seo_title' => '5Santim Help Center — wallet, bids, winners & support',
                'sort_order' => 2,
                'is_published' => true,
            ],
        );
        $this->fillMissing($help, [
            'title_am' => 'የእርዳታ ማዕከል',
            'body_am' => File::get(database_path('seeders/data/help-center.am.html')),
            'seo_title_am' => 'የ5Santim የእርዳታ ማዕከል — ቦርሳ፣ ጨረታ፣ አሸናፊዎች እና ድጋፍ',
            'seo_description_am' => 'ስለ 5Santim ተቀማጭ፣ የታሸገ ጨረታ፣ ውጤት፣ ዕቃ መሰብሰብ፣ የአካውንት ደህንነት እና ድጋፍ ዝርዝር መመሪያ።',
            'seo_keywords_am' => '5Santim እርዳታ፣ የቦርሳ ተቀማጭ፣ የጨረታ ድጋፍ፣ ኢትዮጵያ',
        ]);

        $home = Content::query()->firstOrCreate(
            ['slug' => 'home'],
            [
                'group' => 'page',
                'title' => 'Win with the lowest unique bid',
                'body' => 'Pay only the published entry fee to submit a sealed bid. If you win, pay the winning amount to an administrator when the item is handed over.',
                'sort_order' => 1,
                'is_published' => true,
            ],
        );
        $this->fillMissing($home, [
            'title_am' => 'በዝቅተኛው ልዩ ጨረታ ያሸንፉ',
            'body_am' => 'የታሸገ ጨረታ ለማቅረብ የታተመውን የመግቢያ ክፍያ ብቻ ይክፈሉ። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
            'seo_title_am' => '5Santim · በኢትዮጵያ ዝቅተኛ ልዩ ጨረታዎች',
            'seo_description_am' => 'በ5Santim የመግቢያ ክፍያውን ብቻ ይክፈሉ። ካሸነፉ የማሸነፊያ መጠኑን በርክክብ ጊዜ ይክፈሉ።',
            'seo_keywords_am' => '5Santim፣ ዝቅተኛ ልዩ ጨረታ፣ ኢትዮጵያ፣ ETB ቦርሳ',
        ]);

        $this->seedSteps();
        $this->seedFaqTranslations();
        $this->seedBonusContent();
    }

    private function englishTerms(): string
    {
        $terms = File::get(database_path('seeders/data/terms.html'));
        $supportEmail = (string) SystemSetting::get('support_email', 'support@5santim.com');
        $supportPhone = (string) SystemSetting::get('support_phone', '+251911000000');
        $office = (string) SystemSetting::get('office_address', 'Bole, Addis Ababa, Ethiopia');

        return str_replace(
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
                e($supportEmail.' / '.$supportPhone),
                e($office),
                e($supportPhone),
                e($supportEmail),
                'Available on request',
                'Addis Ababa',
                '',
                '',
            ],
            $terms,
        );
    }

    private function translatedTerms(): string
    {
        $terms = File::get(database_path('seeders/data/terms.am.html'));
        $supportEmail = (string) SystemSetting::get('support_email', 'support@5santim.com');
        $supportPhone = (string) SystemSetting::get('support_phone', '+251911000000');
        $office = (string) SystemSetting::get('office_address', 'Bole, Addis Ababa, Ethiopia');

        return str_replace(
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
                e($supportEmail.' / '.$supportPhone),
                e($office),
                e($supportPhone),
                e($supportEmail),
                'Available on request',
                'Addis Ababa',
                '',
                '',
            ],
            $terms,
        );
    }

    private function seedSteps(): void
    {
        $steps = [
            [
                'slug' => 'how-register',
                'title' => 'Register and verify',
                'body' => 'Create an account with your Ethiopian mobile number and verify by OTP before bidding.',
                'title_am' => 'ይመዝገቡ እና ያረጋግጡ',
                'body_am' => 'በኢትዮጵያ ሞባይል ቁጥርዎ አካውንት ይፍጠሩ፤ ጨረታ ከማቅረብዎ በፊት በOTP ያረጋግጡ።',
            ],
            [
                'slug' => 'how-entry-fee',
                'title' => 'Pay the entry fee',
                'body' => 'Fund your wallet and pay the auction entry fee set by the administrator to join.',
                'title_am' => 'የመግቢያ ክፍያውን ይክፈሉ',
                'body_am' => 'ቦርሳዎን ይሙሉ እና ለመቀላቀል በአስተዳዳሪው የተወሰነውን የጨረታ መግቢያ ክፍያ ይክፈሉ።',
            ],
            [
                'slug' => 'how-sealed-bid',
                'title' => 'Submit a sealed bid',
                'body' => 'Enter an amount between the published minimum and maximum. Only the entry fee is deducted when you submit it; your sealed bid amount stays out of your wallet.',
                'title_am' => 'የታሸገ ጨረታ ያቅርቡ',
                'body_am' => 'በታተመው ዝቅተኛ እና ከፍተኛ መጠን መካከል ያለ መጠን ያስገቡ። ጨረታውን ሲያቀርቡ የመግቢያ ክፍያው ብቻ ከቦርሳዎ ይቀነሳል፤ የታሸገው መጠን አይቀነስም።',
            ],
            [
                'slug' => 'how-win',
                'title' => 'Lowest unique bid wins',
                'body' => 'After closing, the lowest amount that appears exactly once wins. If you win, pay that amount to an administrator when the item is handed over.',
                'title_am' => 'ዝቅተኛው ልዩ ጨረታ ያሸንፋል',
                'body_am' => 'ጨረታው ከተዘጋ በኋላ አንድ ጊዜ ብቻ የቀረበው ዝቅተኛ መጠን ያሸንፋል። ካሸነፉ ዕቃውን ሲረከቡ ያንን መጠን ለአስተዳዳሪ ይክፈሉ።',
            ],
        ];

        foreach ($steps as $index => $step) {
            $content = Content::query()->firstOrCreate(
                ['slug' => $step['slug']],
                [
                    'group' => 'how',
                    'title' => $step['title'],
                    'body' => $step['body'],
                    'sort_order' => $index + 1,
                    'is_published' => true,
                ],
            );
            $this->fillMissing($content, [
                'title_am' => $step['title_am'],
                'body_am' => $step['body_am'],
            ]);
        }
    }

    private function seedBonusContent(): void
    {
        $bonusPage = Content::query()->firstOrCreate(
            ['slug' => 'bonus'],
            [
                'group' => 'page',
                'title' => 'Bonuses and rewards',
                'body' => 'Explore welcome, loyalty, and qualifying deposit bonuses. Bonus balances are separate from cash and can be used for bidding only.',
                'seo_title' => '5Santim bonuses and rewards',
                'seo_description' => 'See current 5Santim welcome, loyalty, and deposit bonus rules.',
                'sort_order' => 6,
                'is_published' => true,
            ],
        );
        $this->fillMissing($bonusPage, [
            'title_am' => 'ቦነሶች እና ሽልማቶች',
            'body_am' => 'የእንኳን ደህና መጡ፣ የታማኝነት እና ብቁ የተቀማጭ ቦነሶችን ይመልከቱ። የቦነስ ሂሳብ ከጥሬ ሂሳብ የተለየ ሲሆን ለጨረታ ብቻ ይጠቅማል።',
            'cta_label_en' => 'Open wallet',
            'cta_label_am' => 'ቦርሳዎን ይክፈቱ',
            'seo_title' => '5Santim bonuses and rewards',
            'seo_description' => 'Learn about current 5Santim welcome, loyalty, and deposit bonus rules.',
            'seo_title_am' => 'የ5Santim ቦነሶች እና ሽልማቶች',
            'seo_description_am' => 'የ5Santim የእንኳን ደህና መጡ፣ የታማኝነት እና የተቀማጭ ቦነስ ደንቦችን ይመልከቱ።',
        ]);

        $faqs = [
            ['bonus-faq-withdraw', 'Can I withdraw bonus funds?', 'No. Bonus funds are non-withdrawable and can only be used for eligible auction entry fees and bids.', 'ቦነስ ገንዘብ ማውጣት እችላለሁ?', 'አይቻልም። ቦነስ ገንዘብ ሊወጣ አይችልም፤ ለብቁ የጨረታ መግቢያ ክፍያዎች እና ጨረታዎች ብቻ ይጠቅማል።'],
            ['bonus-faq-wagering', 'Are there extra wagering requirements?', 'No extra wagering requirement applies. Use the bonus according to the campaign rules and expiry date.', 'ተጨማሪ የውርርድ መስፈርት አለ?', 'ተጨማሪ የውርርድ መስፈርት የለም። ቦነሱን በዘመቻው ደንቦች እና በሚያበቃበት ቀን መሰረት ይጠቀሙ።'],
            ['bonus-faq-credit', 'When is a bonus credited?', 'Welcome and loyalty rewards follow their published rules. Deposit rewards are issued only after a deposit is confirmed successful.', 'ቦነስ መቼ ይገባል?', 'የእንኳን ደህና መጡ እና የታማኝነት ሽልማቶች በታተሙት ደንቦች መሰረት ይሰጣሉ። የተቀማጭ ሽልማት የሚሰጠው ተቀማጩ በትክክል ከተረጋገጠ በኋላ ብቻ ነው።'],
            ['bonus-faq-expiry', 'What happens when a bonus expires?', 'Only unused bonus funds expire. Winnings from a bonus-funded bid are not taken back.', 'ቦነስ ሲያበቃ ምን ይሆናል?', 'ጥቅም ላይ ያልዋለው ቦነስ ብቻ ጊዜው ሲያበቃ ይወገዳል። በቦነስ የተደገፈ ጨረታ የተገኘ አሸናፊነት አይመለስም።'],
        ];

        foreach ($faqs as $index => [$slug, $title, $body, $titleAm, $bodyAm]) {
            $faq = Content::query()->firstOrCreate(
                ['slug' => $slug],
                ['group' => 'bonus_faq', 'title' => $title, 'body' => $body, 'sort_order' => $index + 1, 'is_published' => true],
            );
            $this->fillMissing($faq, ['title_am' => $titleAm, 'body_am' => $bodyAm]);
        }

        $terms = Content::query()->firstOrCreate(
            ['slug' => 'bonus-safeguards'],
            [
                'group' => 'bonus_terms',
                'title' => 'Bonus terms and safeguards',
                'body' => "Only active campaigns within their published dates are shown. Each campaign has its own qualifying rules.\nBonus funds are separate from cash, cannot be withdrawn, and are used for eligible bidding only.\nBonus funds are spent before cash, starting with the amount that expires soonest.\nPending or failed deposits do not earn deposit bonuses. Bonus credits, use, expiry, and admin changes are recorded in the financial ledger and audit history.\nReferral rewards are not included in the current bonus program.",
                'sort_order' => 1,
                'is_published' => true,
            ],
        );
        $this->fillMissing($terms, [
            'title_am' => 'የቦነስ ውሎች እና ጥበቃዎች',
            'body_am' => "በታተሙት የዘመቻ ቀናት ውስጥ ያሉ ንቁ ዘመቻዎች ብቻ ይታያሉ። እያንዳንዱ ዘመቻ የራሱ የብቁነት ደንቦች አሉት።\nየቦነስ ገንዘብ ከጥሬ ገንዘብ የተለየ ነው፣ ሊወጣ አይችልም፣ እና ለብቁ ጨረታዎች ብቻ ይጠቅማል።\nቦነስ ከጥሬ ሂሳብ በፊት ይጠቀማል፤ በቅርቡ የሚያበቃው ቦነስ ቀድሞ ይወጣል።\nበሂደት ላይ ያሉ ወይም ያልተሳኩ ተቀማጮች የተቀማጭ ቦነስ አያስገኙም። የቦነስ ክሬዲት፣ አጠቃቀም፣ ጊዜ ማብቂያ እና የአስተዳዳሪ ለውጦች በፋይናንስ መዝገብ እና በኦዲት ታሪክ ይመዘገባሉ።\nበአሁኑ የቦነስ ፕሮግራም ውስጥ የሪፈራል ሽልማቶች አልተካተቱም።",
        ]);
    }

    private function seedFaqTranslations(): void
    {
        $translations = [
            'faq-what-is-lub' => [
                'title_am' => 'ዝቅተኛ ልዩ ጨረታ ምንድን ነው?',
                'body_am' => 'ከሁሉም ብቁ ጨረታዎች መካከል አንድ ጊዜ ብቻ የቀረበው ዝቅተኛ መጠን ነው። ተደጋጋሚ መጠኖች አያሸንፉም።',
            ],
            'faq-multiple-bids' => [
                'title_am' => 'ከአንድ በላይ ጨረታ ማቅረብ እችላለሁ?',
                'body_am' => 'እያንዳንዱ ጨረታ የራሱን ገደብ ይወስናል። ብዙ ጨረታዎች ከተፈቀዱ ለእያንዳንዱ የመግቢያ ክፍያ ይከፈላል፤ የታሸጉት የጨረታ መጠኖች ከቦርሳ አይቀነሱም።',
            ],
            'faq-wallet' => [
                'title_am' => 'ቦርሳዬ መቼ ይሞላል?',
                'body_am' => 'ክፍያው በሰርቨሩ ከተረጋገጠ በኋላ ብቻ ነው። በሂደት ላይ ያሉ ወይም ያልተሳኩ ተቀማጮች ያለውን ቀሪ ሂሳብ አይጨምሩም።',
            ],
            'faq-do-i-pay-bid-amount' => [
                'title_am' => 'የጨረታውን መጠን እከፍላለሁ?',
                'body_am' => 'አይ። ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይከፍላሉ። ካሸነፉ የማሸነፊያ ጨረታ መጠኑን ዕቃውን በሚረከቡበት ጊዜ ይከፍላሉ።',
            ],
        ];

        foreach ($translations as $slug => $attributes) {
            $content = Content::query()->where('slug', $slug)->first();
            if ($content) {
                $this->fillMissing($content, $attributes);
            }
        }
    }

    private function fillMissing(Content $content, array $values): void
    {
        $updates = [];
        foreach ($values as $key => $value) {
            if (blank($content->{$key}) && filled($value)) {
                $updates[$key] = $value;
            }
        }

        if ($updates !== []) {
            $content->forceFill($updates)->save();
        }
    }
}
