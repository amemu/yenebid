<?php

namespace App\Http\Controllers;

use App\Models\AuctionResult;
use BaconQrCode\Renderer\GDLibRenderer;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AccountReceivingNoteController extends Controller
{
    public function download(Request $request, AuctionResult $auctionResult)
    {
        abort_unless(
            $auctionResult->winner_user_id === $request->user()->id
                && $auctionResult->published_at !== null,
            404,
        );

        $auctionResult->loadMissing([
            'auction.category',
            'auction.images',
            'winner.profile',
            'winningBid',
            'settlement.delivery',
        ]);
        $auction = $auctionResult->auction;
        $settlement = $auctionResult->settlement;
        $delivery = $settlement?->delivery;
        abort_unless($auctionResult->winningBid, 404);
        abort_unless(
            $delivery && in_array($delivery->status, ['pending', 'ready', 'preparing', 'shipped'], true),
            404,
        );

        $logoPath = public_path('images/brand/5santim-logo-reversed-400w.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;

        $itemImageDataUri = null;
        $itemImage = $auction->primaryImage();
        if ($itemImage) {
            $disk = Storage::disk($itemImage->disk ?: 'public');
            if ($disk->exists($itemImage->path) && $disk->size($itemImage->path) <= 12_000_000) {
                $imageBytes = $disk->get($itemImage->path);
                $imageInfo = @getimagesizefromstring($imageBytes);
                if (
                    $imageInfo
                    && $imageInfo[0] > 0
                    && $imageInfo[1] > 0
                    && $imageInfo[0] * $imageInfo[1] <= 12_000_000
                ) {
                    $sourceImage = function_exists('imagecreatefromstring')
                        ? @imagecreatefromstring($imageBytes)
                        : false;

                    if ($sourceImage !== false) {
                        $sourceWidth = imagesx($sourceImage);
                        $sourceHeight = imagesy($sourceImage);
                        $scale = min(1, 1400 / $sourceWidth, 1000 / $sourceHeight);
                        $width = max(1, (int) round($sourceWidth * $scale));
                        $height = max(1, (int) round($sourceHeight * $scale));
                        $pdfImage = imagecreatetruecolor($width, $height);
                        $white = imagecolorallocate($pdfImage, 255, 255, 255);
                        imagefill($pdfImage, 0, 0, $white);
                        imagecopyresampled($pdfImage, $sourceImage, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
                        ob_start();
                        imagejpeg($pdfImage, null, 88);
                        $normalizedImage = ob_get_clean();
                        imagedestroy($sourceImage);
                        imagedestroy($pdfImage);

                        if ($normalizedImage !== false && $normalizedImage !== '') {
                            $itemImageDataUri = 'data:image/jpeg;base64,'.base64_encode($normalizedImage);
                        }
                    } elseif (in_array($imageInfo['mime'] ?? null, ['image/jpeg', 'image/png'], true)) {
                        $itemImageDataUri = 'data:'.$imageInfo['mime'].';base64,'.base64_encode($imageBytes);
                    }
                }
            }
        }

        $bid = $auctionResult->winningBid;
        $qrPayload = "5Santim pickup verification\n"
            .'Item ID: '.$auction->reference.' ('.$auction->id.")\n"
            .'Winning Bid ID: '.$bid->reference.' ('.$bid->id.")";
        if (extension_loaded('gd') && function_exists('imagecreatetruecolor')) {
            $qrBytes = (new Writer(new GDLibRenderer(400, 6, 'png', 9)))->writeString($qrPayload);
            $qrDataUri = 'data:image/png;base64,'.base64_encode($qrBytes);
        } else {
            $qrSvg = (new Writer(new ImageRenderer(
                new RendererStyle(400, 6),
                new SvgImageBackEnd(),
            )))->writeString($qrPayload);
            $qrDataUri = 'data:image/svg+xml;base64,'.base64_encode($qrSvg);
        }

        return Pdf::setOptions([
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ])->loadView('account.receiving-note', [
            'result' => $auctionResult,
            'settlement' => $settlement,
            'delivery' => $delivery,
            'handoverStatus' => $delivery?->status ?? 'pending',
            'winner' => $auctionResult->winner,
            'auction' => $auction,
            'bid' => $bid,
            'logoDataUri' => $logoDataUri,
            'itemImageDataUri' => $itemImageDataUri,
            'qrDataUri' => $qrDataUri,
        ])->setPaper('a4')->download('item-receiving-note-'.$auctionResult->winningBid->reference.'.pdf');
    }
}
