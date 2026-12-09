<?php

namespace App\Services;

use App\Models\AuctionImage;
use App\Models\MediaAsset;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\UserProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaLibrary
{
    public function __construct(private readonly MediaCleanup $cleanup) {}

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function catalog(?string $type = null, ?string $q = null): Collection
    {
        $items = collect()
            ->concat($this->auctionImages())
            ->concat($this->avatars())
            ->concat($this->identityDocuments())
            ->concat($this->ticketAttachments())
            ->concat($this->messageAttachments())
            ->concat($this->uploadedAssets())
            ->concat($this->orphanPublicFiles())
            ->sortByDesc('updated_at')
            ->values();

        if ($type && $type !== 'all') {
            $items = $items->where('type', $type)->values();
        }

        $term = trim((string) $q);
        if ($term !== '') {
            $needle = Str::lower($term);
            $items = $items->filter(function (array $item) use ($needle): bool {
                $haystack = Str::lower(implode(' ', [
                    $item['label'] ?? '',
                    $item['path'] ?? '',
                    $item['owner'] ?? '',
                    $item['type'] ?? '',
                ]));

                return str_contains($haystack, $needle);
            })->values();
        }

        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array
    {
        return $this->catalog()->firstWhere('key', $key);
    }

    public function delete(string $key): bool
    {
        [$source, $id] = array_pad(explode(':', $key, 2), 2, null);

        return match ($source) {
            'auction_image' => $this->deleteAuctionImage((int) $id),
            'avatar' => $this->deleteAvatar((int) $id),
            'identity' => $this->deleteIdentity((int) $id),
            'ticket' => $this->deleteTicketAttachment((int) $id),
            'message' => $this->deleteMessageAttachment((int) $id),
            'library' => $this->deleteUploadedAsset((int) $id),
            'orphan' => $this->deleteOrphan($this->decodeKeyPart((string) $id)),
            default => false,
        };
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function auctionImages(): Collection
    {
        return AuctionImage::query()
            ->with('auction:id,title,slug,reference')
            ->latest('updated_at')
            ->get()
            ->map(function (AuctionImage $image): array {
                $disk = $image->disk ?: 'public';

                return $this->item(
                    key: 'auction_image:'.$image->id,
                    type: 'auction',
                    label: $image->auction?->title ?: 'Auction image',
                    owner: $image->auction?->reference,
                    disk: $disk,
                    path: (string) $image->path,
                    updatedAt: optional($image->updated_at)?->toIso8601String(),
                    manageUrl: $image->auction ? route('admin.auctions.show', $image->auction) : null,
                );
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function avatars(): Collection
    {
        return UserProfile::query()
            ->with('user:id,name,phone')
            ->whereNotNull('avatar_path')
            ->latest('updated_at')
            ->get()
            ->map(fn (UserProfile $profile): array => $this->item(
                key: 'avatar:'.$profile->id,
                type: 'avatar',
                label: 'Avatar · '.($profile->user?->name ?: 'User'),
                owner: $profile->user?->phone,
                disk: 'public',
                path: (string) $profile->avatar_path,
                updatedAt: optional($profile->updated_at)?->toIso8601String(),
                manageUrl: $profile->user_id ? route('admin.users.show', $profile->user_id) : null,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function identityDocuments(): Collection
    {
        return UserProfile::query()
            ->with('user:id,name,phone')
            ->whereNotNull('identity_document_path')
            ->latest('updated_at')
            ->get()
            ->map(fn (UserProfile $profile): array => $this->item(
                key: 'identity:'.$profile->id,
                type: 'identity',
                label: 'Identity document · '.($profile->user?->name ?: 'User'),
                owner: $profile->user?->phone,
                disk: 'local',
                path: (string) $profile->identity_document_path,
                updatedAt: optional($profile->updated_at)?->toIso8601String(),
                manageUrl: $profile->user_id ? route('admin.users.show', $profile->user_id) : null,
                private: true,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function ticketAttachments(): Collection
    {
        return SupportTicket::query()
            ->with('user:id,name,phone')
            ->whereNotNull('attachment_path')
            ->latest('updated_at')
            ->get()
            ->map(fn (SupportTicket $ticket): array => $this->item(
                key: 'ticket:'.$ticket->id,
                type: 'support',
                label: ($ticket->attachment_name ?: 'Ticket attachment').' · '.$ticket->reference,
                owner: $ticket->user?->name,
                disk: $ticket->attachment_disk ?: 'local',
                path: (string) $ticket->attachment_path,
                updatedAt: optional($ticket->updated_at)?->toIso8601String(),
                manageUrl: route('admin.tickets.show', $ticket),
                private: true,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function messageAttachments(): Collection
    {
        return SupportMessage::query()
            ->with('ticket:id,reference')
            ->whereNotNull('attachment_path')
            ->latest('updated_at')
            ->get()
            ->map(fn (SupportMessage $message): array => $this->item(
                key: 'message:'.$message->id,
                type: 'support',
                label: ($message->attachment_name ?: 'Message attachment').' · '.($message->ticket?->reference ?: 'ticket'),
                owner: null,
                disk: $message->attachment_disk ?: 'local',
                path: (string) $message->attachment_path,
                updatedAt: optional($message->updated_at)?->toIso8601String(),
                manageUrl: $message->support_ticket_id ? route('admin.tickets.show', $message->support_ticket_id) : null,
                private: true,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function uploadedAssets(): Collection
    {
        return MediaAsset::query()
            ->with('uploader:id,name')
            ->latest('updated_at')
            ->get()
            ->map(fn (MediaAsset $asset): array => $this->item(
                key: 'library:'.$asset->id,
                type: 'library',
                label: $asset->original_name,
                owner: $asset->uploader?->name,
                disk: 'public',
                path: $asset->path,
                updatedAt: optional($asset->updated_at)?->toIso8601String(),
                manageUrl: null,
                mimeType: $asset->mime_type,
                downloadName: $asset->original_name,
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function orphanPublicFiles(): Collection
    {
        $known = AuctionImage::query()->pluck('path')
            ->merge(UserProfile::query()->whereNotNull('avatar_path')->pluck('avatar_path'))
            ->filter()
            ->map(fn ($path) => str_replace('\\', '/', (string) $path))
            ->unique()
            ->all();

        $knownLookup = array_fill_keys($known, true);
        $files = collect();

        foreach (['auctions', 'avatars'] as $folder) {
            if (! Storage::disk('public')->exists($folder)) {
                continue;
            }

            foreach (Storage::disk('public')->allFiles($folder) as $path) {
                $normalized = str_replace('\\', '/', $path);
                if (isset($knownLookup[$normalized])) {
                    continue;
                }

                $files->push($this->item(
                    key: 'orphan:'.$this->encodeKeyPart($normalized),
                    type: 'orphan',
                    label: 'Unused file · '.basename($normalized),
                    owner: null,
                    disk: 'public',
                    path: $normalized,
                    updatedAt: null,
                    manageUrl: null,
                ));
            }
        }

        return $files;
    }

    /**
     * @return array<string, mixed>
     */
    protected function item(
        string $key,
        string $type,
        string $label,
        ?string $owner,
        string $disk,
        string $path,
        ?string $updatedAt,
        ?string $manageUrl,
        bool $private = false,
        ?string $mimeType = null,
        ?string $downloadName = null,
    ): array {
        $exists = $path !== '' && Storage::disk($disk)->exists($path);
        $extension = Str::lower(pathinfo($path, PATHINFO_EXTENSION));
        $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true);

        return [
            'key' => $key,
            'type' => $type,
            'label' => $label,
            'owner' => $owner,
            'disk' => $disk,
            'path' => $path,
            'exists' => $exists,
            'size' => $exists ? Storage::disk($disk)->size($path) : null,
            'mime_type' => $mimeType,
            'is_image' => $isImage,
            'is_pdf' => $extension === 'pdf',
            'download_name' => $downloadName,
            'private' => $private,
            'url' => (! $private && $exists && $disk === 'public') ? Storage::disk('public')->url($path) : null,
            'updated_at' => $updatedAt,
            'manage_url' => $manageUrl,
        ];
    }

    protected function deleteAuctionImage(int $id): bool
    {
        $image = AuctionImage::query()->find($id);
        if (! $image) {
            return false;
        }
        $this->cleanup->purgeAuctionImage($image);

        return true;
    }

    protected function deleteAvatar(int $id): bool
    {
        $profile = UserProfile::query()->find($id);
        if (! $profile?->avatar_path) {
            return false;
        }
        $this->cleanup->deleteStored('public', $profile->avatar_path);
        $profile->forceFill(['avatar_path' => null])->save();

        return true;
    }

    protected function deleteIdentity(int $id): bool
    {
        $profile = UserProfile::query()->find($id);
        if (! $profile?->identity_document_path) {
            return false;
        }
        $this->cleanup->deleteStored('local', $profile->identity_document_path);
        $profile->forceFill(['identity_document_path' => null])->save();

        return true;
    }

    protected function deleteTicketAttachment(int $id): bool
    {
        $ticket = SupportTicket::query()->find($id);
        if (! $ticket?->attachment_path) {
            return false;
        }
        $this->cleanup->deleteStored($ticket->attachment_disk ?: 'local', $ticket->attachment_path);
        $ticket->forceFill(['attachment_path' => null, 'attachment_name' => null])->save();

        return true;
    }

    protected function deleteMessageAttachment(int $id): bool
    {
        $message = SupportMessage::query()->find($id);
        if (! $message?->attachment_path) {
            return false;
        }
        $this->cleanup->deleteStored($message->attachment_disk ?: 'local', $message->attachment_path);
        $message->forceFill(['attachment_path' => null, 'attachment_name' => null])->save();

        return true;
    }

    protected function deleteUploadedAsset(int $id): bool
    {
        $asset = MediaAsset::query()->find($id);
        if (! $asset || ! Str::startsWith($asset->path, 'media-library/')) {
            return false;
        }

        $disk = Storage::disk('public');
        if ($disk->exists($asset->path) && ! $disk->delete($asset->path)) {
            return false;
        }

        $asset->delete();

        return true;
    }

    protected function deleteOrphan(string $path): bool
    {
        $path = str_replace('\\', '/', $path);
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }

        return $this->cleanup->deleteStored('public', $path);
    }

    protected function encodeKeyPart(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    protected function decodeKeyPart(string $value): string
    {
        $padded = strtr($value, '-_', '+/');
        $pad = strlen($padded) % 4;
        if ($pad > 0) {
            $padded .= str_repeat('=', 4 - $pad);
        }

        return (string) base64_decode($padded, true);
    }
}
