<?php

namespace App\Services;

use App\Models\Auction;
use App\Models\AuctionImage;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Support\Facades\Storage;

class MediaCleanup
{
    public function deleteStored(?string $disk, ?string $path): bool
    {
        $disk = $disk ?: 'public';
        $path = trim((string) $path);

        if ($path === '' || str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return false;
        }

        if (! Storage::disk($disk)->exists($path)) {
            return false;
        }

        return Storage::disk($disk)->delete($path);
    }

    public function purgeAuction(Auction $auction): void
    {
        $auction->loadMissing('images');

        foreach ($auction->images as $image) {
            $this->deleteStored($image->disk ?: 'public', $image->path);
        }

        // Records may cascade with the auction; delete rows when still present.
        if ($auction->exists) {
            $auction->images()->delete();
        }

        $folder = 'auctions/'.$auction->id;
        if (Storage::disk('public')->exists($folder)) {
            Storage::disk('public')->deleteDirectory($folder);
        }
    }

    public function purgeAuctionImage(AuctionImage $image, bool $deleteRecord = true): void
    {
        $this->deleteStored($image->disk ?: 'public', $image->path);

        if ($deleteRecord && $image->exists) {
            $image->delete();
        }
    }

    public function purgeUser(User $user): void
    {
        $user->loadMissing('profile');
        $profile = $user->profile;

        if ($profile) {
            $this->purgeProfile($profile, deleteRecord: false);
        }

        foreach (SupportTicket::query()->where('user_id', $user->id)->get() as $ticket) {
            $this->purgeTicket($ticket, deleteRecord: false);
        }
    }

    public function purgeProfile(UserProfile $profile, bool $deleteRecord = false): void
    {
        $this->deleteStored('public', $profile->avatar_path);
        $this->deleteStored('local', $profile->identity_document_path);

        if ($deleteRecord) {
            return;
        }

        $profile->forceFill([
            'avatar_path' => null,
            'identity_document_path' => null,
        ])->save();
    }

    public function purgeTicket(SupportTicket $ticket, bool $deleteRecord = false): void
    {
        $this->deleteStored($ticket->attachment_disk ?: 'local', $ticket->attachment_path);

        foreach ($ticket->messages()->get() as $message) {
            $this->purgeMessage($message, deleteRecord: false);
        }

        $folder = 'support/'.$ticket->id;
        if (Storage::disk('local')->exists($folder)) {
            Storage::disk('local')->deleteDirectory($folder);
        }

        if ($deleteRecord) {
            return;
        }

        $ticket->forceFill([
            'attachment_path' => null,
            'attachment_name' => null,
        ])->save();
    }

    public function purgeMessage(SupportMessage $message, bool $deleteRecord = false): void
    {
        $this->deleteStored($message->attachment_disk ?: 'local', $message->attachment_path);

        if ($deleteRecord) {
            return;
        }

        if ($message->exists) {
            $message->forceFill([
                'attachment_path' => null,
                'attachment_name' => null,
            ])->save();
        }
    }
}
