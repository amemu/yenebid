<?php

use App\Models\Content;
use App\Models\SystemSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        $termsAmContent = $this->translatedTermsContent();
        $home = Content::query()->where('slug', 'home')->first();
        if ($home && ($home->title === 'Home' || $home->body === 'Homepage SEO record. Body is not shown publicly.')) {
            $home->forceFill([
                'group' => 'page',
                'title' => 'Win with the lowest unique bid',
                'title_am' => 'በዝቅተኛው ልዩ ጨረታ ያሸንፉ',
                'body' => 'Pay only the published entry fee to submit a sealed bid. If you win, pay the winning amount to an administrator when the item is handed over.',
                'body_am' => 'የታሸገ ጨረታ ለማቅረብ የታተመውን የመግቢያ ክፍያ ብቻ ይክፈሉ። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
                'seo_description' => 'Pay only the participation fee to place a sealed bid. Winners pay the winning amount at handover.',
                'seo_title_am' => '5Santim · በኢትዮጵያ ዝቅተኛ ልዩ ጨረታዎች',
                'seo_description_am' => 'የታሸገ ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይክፈሉ። ካሸነፉ የማሸነፊያውን መጠን በርክክብ ጊዜ ይክፈሉ።',
            ])->save();
        }

        $this->fillMissingTranslations([
            'home' => [
                'title_am' => 'በዝቅተኛው ልዩ ጨረታ ያሸንፉ',
                'body_am' => 'የታሸገ ጨረታ ለማቅረብ የታተመውን የመግቢያ ክፍያ ብቻ ይክፈሉ። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
            ],
            'how-it-works' => [
                'title_am' => 'እንዴት ይሰራል',
                'body_am' => 'በታተመው ክልል ውስጥ የታሸገ ጨረታ ለማቅረብ የመግቢያ ክፍያውን ብቻ ይክፈሉ። የታሸገው መጠን ከቦርሳዎ አይቀነስም። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
                'seo_title_am' => 'የ5Santim ዝቅተኛ ልዩ ጨረታ እንዴት ይሰራል',
                'seo_description_am' => 'በ5Santim መመዝገብ፣ የመግቢያ ክፍያ መክፈል፣ የታሸገ ጨረታ ማቅረብ እና ካሸነፉ በርክክብ ጊዜ መክፈል ይማሩ።',
            ],
            'help-center' => [
                'title_am' => 'የእርዳታ ማዕከል',
                'body_am' => File::get(database_path('seeders/data/help-center.am.html')),
                'seo_title_am' => 'የ5Santim የእርዳታ ማዕከል — ቦርሳ፣ ጨረታ፣ አሸናፊዎች እና ድጋፍ',
            ],
            'terms' => [
                'title_am' => 'የጨረታ ውሎች እና ሁኔታዎች',
                'body_am' => $termsAmContent,
                'seo_title_am' => 'የ5Santim የጨረታ ውሎች እና ሁኔታዎች',
            ],
            'privacy' => [
                'title_am' => 'የግላዊነት መመሪያ',
                'body_am' => '<article class="cms-prose"><p>5Santim የታሸጉ ጨረታዎችን እና የፋይናንስ ሂሳብ ለማስተዳደር የአካውንት፣ የቦርሳ፣ የጨረታ እና የኦዲት መዝገቦችን ያከማቻል። የጨረታ መጠኖች ውጤቱ እስኪታተም ድረስ ሚስጥራዊ ይቆያሉ።</p><p>የግል መረጃዎን አንሸጥም። በህግ ሲጠየቅ ለክፍያ አቅራቢዎች፣ ለባለስልጣናት እና ድረ-ገጹን ለሚያስተዳድሩ አገልግሎት ሰጪዎች ልናጋራ እንችላለን። ዝርዝሩን በውሎች ገጽ ያንብቡ።</p></article>',
                'seo_title_am' => 'የ5Santim የግላዊነት መመሪያ',
            ],
            'contact' => [
                'title_am' => 'ያግኙን',
                'body_am' => 'ስለ ቦርሳ፣ ጨረታ ወይም ዕቃ መሰብሰብ እርዳታ ለማግኘት 5Santimን ያግኙ። ቅጹን፣ Telegram ወይም WhatsAppን ይጠቀሙ፤ በአዲስ አበባ የሥራ ሰዓት እንመልሳለን።',
                'seo_title_am' => '5Santimን ያግኙ',
            ],
            'auctions' => [
                'title_am' => 'የጨረታ ዝርዝር',
                'body' => 'Browse active, upcoming, and completed auctions. Open a listing to review the item, bid range, and entry fee before you join.',
                'body_am' => 'ቀጥታ፣ የሚመጡ እና የተጠናቀቁ ጨረታዎችን ይመልከቱ። ከመሳተፍዎ በፊት ዕቃውን፣ የጨረታ መጠን ክልሉን እና የመግቢያ ክፍያውን ለማየት ዝርዝሩን ይክፈቱ።',
                'seo_title_am' => 'የ5Santim ቀጥታ እና የሚመጡ ጨረታዎች',
                'seo_description_am' => 'የ5Santim ቀጥታ፣ የሚመጡ እና የተጠናቀቁ ጨረታዎችን በምድብ ይመልከቱ።',
            ],
            'winners' => [
                'title_am' => 'አሸናፊዎች',
                'body' => 'See published auction results and the winning amounts. Product names and winner details remain as recorded for each result.',
                'body_am' => 'የታተሙ የጨረታ ውጤቶችንና የማሸነፊያ መጠኖችን ይመልከቱ። የዕቃ ስሞችና የአሸናፊ ዝርዝሮች በተመዘገቡበት ቋንቋ ይታያሉ።',
                'seo_title_am' => 'የ5Santim የታተሙ አሸናፊዎች',
                'seo_description_am' => 'የ5Santim የታተሙ የጨረታ አሸናፊዎችንና የቅርብ ውጤቶችን ይመልከቱ።',
            ],
            'login' => [
                'title_am' => 'ግባ',
                'seo_title_am' => 'ወደ 5Santim አካውንትዎ ይግቡ',
                'seo_description_am' => 'ቦርሳዎን፣ ጨረታዎችዎን እና ው შედეგዎን ለማስተዳደር ወደ 5Santim ይግቡ။',
            ],
            'register' => [
                'title_am' => 'ይመዝገቡ',
                'seo_title_am' => 'የ5Santim አካውንት ይፍጠሩ',
                'seo_description_am' => 'በኢትዮጵያ ሞባይል ቁጥርዎ በ5Santim ይመዝገቡ እና በዝቅተኛ ልዩ ጨረታዎች ይሳተፉ።',
            ],
            'faq-what-is-lub' => [
                'title_am' => 'ዝቅተኛ ልዩ ጨረታ ምንድን ነው?',
                'body_am' => 'ከሁሉም ብቁ ጨረታዎች መካከል አንድ ጊዜ ብቻ የቀረበው ዝቅተኛ መጠን ነው። ተደጋጋሚ መጠኖች አያሸንፉም።',
            ],
            'faq-multiple-bids' => [
                'title_am' => 'ከአንድ በላይ ጨረታ ማቅረብ እችላለሁ?',
                'body_am' => 'እያንዳንዱ ጨረታ የራሱን ገደብ ይወስናል። ብዙ ጨረታዎች ከተፈቀዱ ለእያንዳንዱ የመግቢያ ክፍያ ይከፈላል፤ የታሸጉት መጠኖች ከቦርሳ አይቀነሱም።',
            ],
            'faq-wallet' => [
                'title_am' => 'ቦርሳዬ መቼ ይሞላል?',
                'body_am' => 'ክፍያው በሰርቨሩ ከተረጋገጠ በኋላ ብቻ ነው። በሂደት ላይ ያሉ ወይም ያልተሳኩ ተቀማጮች ያለውን ቀሪ ሂሳብ አይጨምሩም።',
            ],
        ]);

        Content::query()->where('slug', 'login')->update([
            'seo_description_am' => 'ቦርሳዎን፣ ጨረታዎችዎን እና ውጤቶችዎን ለማስተዳደር ወደ 5Santim ይግቡ።',
        ]);

        foreach ([
            'auctions' => 'Auctions index SEO record.',
            'winners' => 'Winners SEO record.',
        ] as $slug => $oldBody) {
            $page = Content::query()->where('slug', $slug)->first();
            if ($page && $page->body === $oldBody) {
                $page->body = [
                    'auctions' => 'Browse active, upcoming, and completed auctions. Open a listing to review the item, bid range, and entry fee before you join.',
                    'winners' => 'See published auction results and the winning amounts. Product names and winner details remain as recorded for each result.',
                ][$slug];
                $page->save();
            }
        }

        $this->updateLegacyPolicyPages();
        $this->updateHelpCenterIfStale();
    }

    private function fillMissingTranslations(array $bySlug): void
    {
        foreach ($bySlug as $slug => $fields) {
            $page = Content::query()->where('slug', $slug)->first();
            if (! $page) {
                continue;
            }

            foreach ($fields as $field => $value) {
                if (blank($page->{$field})) {
                    $page->{$field} = $value;
                }
            }
            $page->save();
        }
    }

    private function updateLegacyPolicyPages(): void
    {
        $updates = [
            'how-it-works' => [
                'old' => 'Entry fees and sealed bids are deducted from your wallet.',
                'new' => 'Only the entry fee is deducted when you submit a bid. The winning amount is paid at item handover.',
                'old_am' => 'የመግቢያ ክፍያ እና የታሸገ ጨረታ ከቦርሳዎ ይቀነሳሉ።',
                'new_am' => 'ጨረታውን ሲያቀርቡ የመግቢያ ክፍያው ብቻ ከቦርሳዎ ይቀነሳል። ካሸነፉ የማሸነፊያውን መጠን ዕቃውን ሲረከቡ ይከፍላሉ።',
            ],
            'how-sealed-bid' => [
                'old' => 'Enter an amount between the published minimum and maximum. It is deducted from your wallet and kept sealed.',
                'new' => 'Enter an amount between the published minimum and maximum. Only the entry fee is deducted; the sealed bid amount is not taken from your wallet.',
                'old_am' => 'በታተመው ዝቅተኛ እና ከፍተኛ መጠን መካከል ያለ መጠን ያስገቡ። ከቦርሳዎ ይቀነሳል እና የጨረታ ውጤት እስኪታወቅ ድረስ ተደብቆ ይቆያል።',
                'new_am' => 'በታተመው ዝቅተኛ እና ከፍተኛ መጠን መካከል ያለ መጠን ያስገቡ። የመግቢያ ክፍያው ብቻ ከቦርሳዎ ይቀነሳል፤ የታሸገው መጠን አይቀነስም።',
            ],
            'how-win' => [
                'old' => 'After closing, the lowest amount that appears exactly once wins. Your prepaid sealed bid covers the win.',
                'new' => 'After closing, the lowest amount that appears exactly once wins. If you win, pay the winning amount to an administrator at handover.',
                'old_am' => 'ጨረታው ከተዘጋ በኋላ አንድ ጊዜ ብቻ የቀረበው ዝቅተኛ መጠን ያሸንፋል። አስቀድመው ያስገቡት የታሸገ ጨረታ የማሸነፊያ መጠኑን ይሸፍናል።',
                'new_am' => 'ጨረታው ከተዘጋ በኋላ አንድ ጊዜ ብቻ የቀረበው ዝቅተኛ መጠን ያሸንፋል። ካሸነፉ ዕቃውን ሲረከቡ የማሸነፊያውን መጠን ለአስተዳዳሪ ይክፈሉ።',
            ],
            'faq-multiple-bids' => [
                'old' => 'Each auction sets its own bid limit. Most auctions allow one sealed bid after you pay the entry fee.',
                'new' => 'Each auction sets its own bid limit. Where multiple bids are allowed, you pay the entry fee for each bid; sealed bid amounts are not deducted.',
                'old_am' => '',
                'new_am' => '',
            ],
        ];

        foreach ($updates as $slug => $update) {
            $page = Content::query()->where('slug', $slug)->first();
            if (! $page) {
                continue;
            }

            foreach (['body' => ['old', 'new'], 'body_am' => ['old_am', 'new_am']] as $field => [$oldKey, $newKey]) {
                $old = $update[$oldKey];
                if ($old !== '' && is_string($page->{$field}) && str_contains($page->{$field}, $old)) {
                    $page->{$field} = str_replace($old, $update[$newKey], $page->{$field});
                }
            }
            $page->save();
        }

        foreach ([
            'faq-multiple-bids' => [
                'Each auction sets its own bid limit. Most auctions allow one sealed bid after you pay the entry fee.',
                'Each auction sets its own bid limit. Where multiple bids are allowed, you pay the entry fee for each bid; sealed bid amounts are not deducted.',
            ],
        ] as $slug => [$old, $new]) {
            $faq = Content::query()->where('slug', $slug)->first();
            if ($faq && str_contains((string) $faq->body, $old)) {
                $faq->body = str_replace($old, $new, (string) $faq->body);
                $faq->save();
            }
        }

        $terms = Content::query()->where('slug', 'terms')->first();
        if ($terms) {
            $terms->body = $this->insertAfter($terms->body ?? '', '3.7 The Auction closes at the end time shown on the Website, based on 5Santim&#x27;s server clock. Our server time is final.', '<p>3.8 A sealed bid amount is submitted only to determine the auction result. It is not deducted from the Participant&#x27;s wallet when the bid is submitted, and a Participant who does not win is not charged that bid amount.</p><p>3.9 The Winner must pay the winning amount to an authorized 5Santim administrator when the Item is handed over. The administrator will record the payment method and any payment reference before marking the settlement paid.</p>');
            $terms->body_am = $this->insertAfter($terms->body_am ?? '', '3.7 ጨረታው በድረ-ገጹ ላይ በታየው የመጨረሻ ሰዓት ይዘጋል፣ ይህም በ 5Santim ሰርቨር ሰዓት ላይ የተመሰረተ ነው። የሰርቨራችን ሰዓት የመጨረሻ ነው።', '<p>3.8 የታሸገ ጨረታ መጠን የጨረታውን ውጤት ለመወሰን ብቻ ይቀርባል። ጨረታው ሲቀርብ ከተሳታፊው ቦርሳ አይቀነስም፤ ያላሸነፈ ተሳታፊም ያንን መጠን አይከፍልም።</p><p>3.9 አሸናፊው የማሸነፊያውን መጠን ዕቃው በሚረከብበት ጊዜ ለተፈቀደለት የ5Santim አስተዳዳሪ መክፈል አለበት። አስተዳዳሪው ርክክቡን ከማረጋገጡ በፊት የክፍያ ዘዴውንና ማመሳከሪያውን ይመዘግባል።</p>');
            $terms->body = str_replace('The Minimum Deposit is used to pay Participation Fees. Your account balance reduces each time you enter an Auction or place a Bid.', 'The Minimum Deposit is used to pay Participation Fees. Only the Participation Fee is deducted when you submit a Bid; the sealed amount is paid by the Winner at handover.', $terms->body);
            $terms->body_am = str_replace('አነስተኛ ተቀማጭ የመሳተፊያ ክፍያዎችን ለመክፈል ያገለግላል። በጨረታ ሲሳተፉ ወይም ጨረታ ሲያቀርቡ የሂሳብ ሚዛንዎ ይቀንሳል።', 'አነስተኛ ተቀማጭ የመሳተፊያ ክፍያዎችን ለመክፈል ያገለግላል። ጨረታ ሲያቀርቡ የመሳተፊያ ክፍያው ብቻ ከሂሳብዎ ይቀነሳል፤ አሸናፊው የጨረታ መጠኑን በርክክብ ጊዜ ይከፍላል።', $terms->body_am ?? '');
            $terms->body = str_replace('No refund, credit, or compensation will be given if you: lose the Auction, submit a duplicate Bid, make a mistake in your Bid, change your mind, enter by accident, fail to collect the Item, or are unable to take part in the Auction for personal reasons.', 'No refund, credit, or compensation will be given for Participation Fees if you: lose the Auction, submit a duplicate Bid, make a mistake in your Bid, change your mind, enter by accident, fail to collect the Item, or are unable to take part in the Auction for personal reasons. A losing Participant is not charged their sealed bid amount.', $terms->body);
            $terms->body_am = str_replace('በሚከተሉት ሁኔታዎች ምንም አይነት ተመላሽ ክፍያ፣ ክሬዲት ወይም ካሳ አይሰጥም፡ ጨረታውን ቢሸነፉ፣ ተደጋጋሚ ጨረታ ካስገቡ፣ በጨረታው ላይ ስህተት ከሰሩ፣ ሃሳብዎን ቢቀይሩ፣ በአጋጣሚ ቢሳተፉ፣ ዕቃውን ለመውሰድ ካልቻሉ ወይም በግል ምክንያቶች በጨረታው መሳተፍ ካልቻሉ።', 'በሚከተሉት ሁኔታዎች የመሳተፊያ ክፍያ ተመላሽ፣ ክሬዲት ወይም ካሳ አይሰጥም፡ ጨረታውን ቢሸነፉ፣ ተደጋጋሚ ጨረታ ካስገቡ፣ በጨረታው ላይ ስህተት ከሰሩ፣ ሃሳብዎን ቢቀይሩ፣ በአጋጣሚ ቢሳተፉ፣ ዕቃውን ለመውሰድ ካልቻሉ ወይም በግል ምክንያቶች በጨረታው መሳተፍ ካልቻሉ። ያላሸነፈ ተሳታፊ የጨረታ መጠኑን አይከፍልም።', $terms->body_am ?? '');
            $terms->body = str_replace('Participant acknowledgement: By clicking &quot;I agree&quot;, registering, paying, or placing a Bid, you confirm that you have read and accepted these Terms, including that (1) you must pay a Participation Fee and Minimum Deposit, (2) all payments are non-refundable, and (3) the Winner must collect the Item in person, as no delivery is offered.', 'Participant acknowledgement: By clicking &quot;I agree&quot;, registering, paying, or placing a Bid, you confirm that you have read and accepted these Terms, including that (1) only the Participation Fee is charged when a Bid is submitted, (2) the Winner pays the winning amount to an administrator at handover, and (3) the Winner must collect the Item in person, as no delivery is offered.', $terms->body);
            if (! str_contains((string) $terms->body, '8.10 The winning amount shown')) {
                $terms->body = $this->insertAfter($terms->body, '8.9 Risk in the Item passes to the Winner at the time of handover.', '<p>8.10 The winning amount shown on the Auction result is payable by the Winner at handover. Payment is made directly to an authorized 5Santim administrator, who records the payment method and reference. It is not deducted from the Winner&#x27;s wallet when the Bid is submitted.</p>');
            }
            if (! str_contains((string) $terms->body_am, '8.10 በውጤቱ ላይ')) {
                $terms->body_am = $this->insertAfter($terms->body_am ?? '', '8.9 ለዕቃው ያለው ስጋት በሚረከቡበት ጊዜ ወደ አሸናፊው ያልፋል።', '<p>8.10 በውጤቱ ላይ የታየውን የማሸነፊያ መጠን አሸናፊው ዕቃውን በሚረከብበት ጊዜ ይከፍላል። ክፍያው ለተፈቀደለት የ5Santim አስተዳዳሪ ይፈጸማል፤ አስተዳዳሪውም የክፍያ ዘዴና ማመሳከሪያ ይመዘግባል። ጨረታው ሲቀርብ ከአሸናፊው ቦርሳ አይቀነስም።</p>');
            }
            $terms->save();
        }
    }

    private function updateHelpCenterIfStale(): void
    {
        $help = Content::query()->where('slug', 'help-center')->first();
        if (! $help) {
            return;
        }

        $oldBody = strtolower((string) $help->body);
        if (str_contains($oldBody, 'sealed bid') && (str_contains($oldBody, 'deduct') || str_contains($oldBody, 'charged'))
            && ! str_contains($oldBody, 'not deducted') && ! str_contains($oldBody, 'not charged')) {
            $help->body = File::get(database_path('seeders/data/help-center.html'));
        }
        $oldBodyAm = (string) $help->body_am;
        if (str_contains($oldBodyAm, 'የታሸገ') && str_contains($oldBodyAm, 'ቦርሳ') && str_contains($oldBodyAm, 'ይቀነ') && ! str_contains($oldBodyAm, 'አይቀነስም')) {
            $help->body_am = File::get(database_path('seeders/data/help-center.am.html'));
        }
        $help->save();
    }

    private function insertAfter(string $body, string $needle, string $insert): string
    {
        if (str_contains($body, strip_tags($insert)) || ! str_contains($body, $needle)) {
            return $body;
        }

        $position = strpos($body, $needle) + strlen($needle);

        return substr($body, 0, $position).$insert.substr($body, $position);
    }

    private function translatedTermsContent(): string
    {
        $terms = File::get(database_path('seeders/data/terms.am.html'));
        $supportEmail = (string) SystemSetting::get('support_email', 'support@5santim.com');
        $supportPhone = (string) SystemSetting::get('support_phone', '+251911000000');
        $office = (string) SystemSetting::get('office_address', 'Bole, Addis Ababa, Ethiopia');

        return str_replace(
            ['[Date]', '[amount]', '[7]', '[email / phone]', '[Business address]', '[Phone number]', '[Email address]', '[License number]', '[city, e.g., Addis Ababa]', '[adjust if needed]', '[Optional: balance expires after [X] months of account inactivity.]'],
            [now()->format('d M Y'), 'በድረ-ገጹ ላይ እንደታተመው', '7', e($supportEmail.' / '.$supportPhone), e($office), e($supportPhone), e($supportEmail), 'በጥያቄ ጊዜ ይገኛል', 'አዲስ አበባ', '', ''],
            $terms,
        );
    }

    public function down(): void
    {
        // CMS policy updates are not reverted so administrator edits made after deployment are preserved.
    }
};
