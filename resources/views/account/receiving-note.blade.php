<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>5Santim Item Receiving Note</title>
    <style>
        @page { margin: 25px 30px; }
        body { font-family: DejaVu Sans, sans-serif; color: #211a30; font-size: 9px; line-height: 1.4; }
        .top { background: #3e2d69; border: 0; border-collapse: separate; border-spacing: 0; border-radius: 12px; padding: 13px; margin-bottom: 14px; }
        .top td { border: 0; color: #fff; padding: 0; }
        .logo { max-width: 142px; max-height: 44px; }
        .title { color: #fff; font-size: 20px; font-weight: bold; margin: 5px 0 2px; }
        .subtitle { color: #e7e1f3; font-size: 9px; }
        .section { margin-top: 15px; }
        .section-title { background: #f1eef8; color: #3e2d69; font-weight: bold; padding: 7px 9px; margin-bottom: 6px; }
        table { border-collapse: collapse; width: 100%; }
        td, th { border: 1px solid #e2deea; padding: 6px 7px; vertical-align: top; }
        th { width: 25%; color: #5e5869; text-align: left; background: #fcfbfe; }
        .amount { color: #3e2d69; font-size: 16px; font-weight: bold; }
        .item-photo { max-width: 260px; max-height: 170px; border-radius: 8px; }
        .qr-wrap { text-align: center; padding: 6px; background: #faf9fc; }
        .qr-wrap svg { width: 105px; height: 105px; }
        .signatures { margin-top: 20px; }
        .signatures td { width: 50%; border: 0; padding: 14px 10px 0; }
        .line { border-top: 1px solid #8e8998; padding-top: 6px; margin-top: 22px; }
        .footer { border-top: 1px solid #e2deea; color: #777180; font-size: 7px; margin-top: 13px; padding-top: 7px; }
        .break { word-break: break-word; }
    </style>
</head>
<body>
    <table class="top">
        <tr>
            <td style="width: 58%; border: 0; padding: 0;">
                @if ($logoDataUri)
                    <img class="logo" src="{{ $logoDataUri }}" alt="5Santim">
                @else
                    <strong style="color:#3e2d69;font-size:18px;">5Santim</strong>
                @endif
                <div class="title">Item Receiving Note</div>
                <div class="subtitle">Official record of a winning auction item handover</div>
            </td>
            <td style="width: 42%; border: 0; padding: 0; text-align: right;">
                <strong>Note issued:</strong> {{ now(config('app.timezone'))->format('d M Y H:i') }}<br>
                <strong>Note reference:</strong> IRN-{{ $bid->reference }}<br>
                <strong>Handover:</strong> {{ ucfirst($handoverStatus) }}
            </td>
        </tr>
    </table>

    <div class="section">
        <div class="section-title">Auction item</div>
        <table>
            <tr>
                <td colspan="4" style="text-align:center;background:#faf9fc;">
                    @if ($itemImageDataUri)
                        <img class="item-photo" src="{{ $itemImageDataUri }}" alt="Auction item">
                    @else
                        <strong style="color:#777180;">Auction item photo unavailable</strong>
                    @endif
                </td>
            </tr>
            <tr><th>Item ID</th><td>{{ $auction->id }}</td><th>Auction reference</th><td>{{ $auction->reference }}</td></tr>
            <tr><th>Item name</th><td colspan="3">{{ $auction->title }}</td></tr>
            <tr><th>Category</th><td>{{ $auction->category?->name ?? '—' }}</td><th>Condition</th><td>{{ $auction->condition ?: '—' }}</td></tr>
            <tr><th>Description</th><td colspan="3" class="break">{{ strip_tags((string) $auction->description) }}</td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Winner and winning bid</div>
        <table>
            <tr><th>Participant ID</th><td>{{ $winner->id }}</td><th>Full name</th><td>{{ $winner->name }}</td></tr>
            <tr><th>Mobile number</th><td>{{ $winner->phone }}</td><th>Email</th><td>{{ $winner->email ?: '—' }}</td></tr>
            <tr><th>Address</th><td>{{ $winner->profile?->address ?: '—' }}</td><th>City / Country</th><td>{{ $winner->profile?->city ?: '—' }} / {{ $winner->profile?->country ?: '—' }}</td></tr>
            <tr><th>Winning bid ID</th><td class="break">{{ $bid->reference }} (database ID {{ $bid->id }})</td><th>Winning amount</th><td class="amount">{{ money($result->winning_amount) }}</td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Handover and payment</div>
        <table>
            <tr><th>Winning payment</th><td>{{ ucfirst(str_replace('_', ' ', $settlement?->collection_payment_method ?: 'Due at pickup')) }}</td><th>Payment reference</th><td class="break">{{ $settlement?->collection_payment_reference ?: 'To be recorded by administrator' }}</td></tr>
            <tr><th>Recorded at</th><td>{{ $settlement?->paid_at?->timezone(config('app.timezone'))->format('d M Y H:i') ?: 'Due at pickup' }}</td><th>Recorded by</th><td>{{ $settlement?->collectionRecorder?->name ?: 'Administrator at pickup' }}</td></tr>
            <tr><th>Entry fee</th><td>{{ money($auction->participation_fee) }} · charged when bidding</td><th>Wallet treatment</th><td>Pay the winning amount directly to the administrator at item pickup. It is not debited from your wallet.</td></tr>
        </table>
    </div>

    <table class="section">
        <tr>
            <td style="width: 72%; border: 0; padding: 0;">
                <div class="section-title">Confirmation</div>
                <p>This note confirms the published auction win and is for presenting when collecting the item. The winning amount is due directly to the administrator at pickup. It does not confirm that payment or handover has already occurred.</p>
                <table class="signatures">
                    <tr>
                        <td><div class="line">Winner signature</div></td>
                        <td><div class="line">5Santim administrator</div></td>
                    </tr>
                </table>
            </td>
            <td class="qr-wrap" style="width: 28%; border: 0;">
                <img src="{{ $qrDataUri }}" alt="Pickup verification QR code" style="width:105px;height:105px;">
                <div><strong>Item ID · Bid ID</strong></div>
                <div class="break">{{ $auction->reference }} · {{ $bid->reference }}</div>
                <div style="margin-top:3px;"><strong>Winning bid</strong></div>
                <div class="break">{{ $bid->reference }}</div>
            </td>
        </tr>
    </table>

    <div class="footer">5Santim · This document is available only to the verified winner of this published result. QR code contains the winning bid reference.</div>
</body>
</html>
