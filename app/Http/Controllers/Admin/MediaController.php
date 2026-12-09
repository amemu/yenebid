<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\AuditLogger;
use App\Services\ImageOptimizer;
use App\Services\MediaLibrary;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class MediaController extends Controller
{
    public function __construct(
        private readonly MediaLibrary $media,
        private readonly AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $data = $request->validate([
            'type' => ['nullable', 'in:all,auction,avatar,identity,support,library,orphan'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $type = (string) ($data['type'] ?? 'all');
        $q = trim((string) ($data['q'] ?? ''));
        $all = $this->media->catalog(null, $q !== '' ? $q : null);
        $filtered = $type === 'all' ? $all : $all->where('type', $type)->values();
        $perPage = 50;
        $items = new LengthAwarePaginator(
            $filtered->forPage(LengthAwarePaginator::resolveCurrentPage(), $perPage)->values(),
            $filtered->count(),
            $perPage,
            LengthAwarePaginator::resolveCurrentPage(),
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('admin.system.media', [
            'items' => $items,
            'type' => $type,
            'q' => $q,
            'counts' => [
                'all' => $all->count(),
                'auction' => $all->where('type', 'auction')->count(),
                'avatar' => $all->where('type', 'avatar')->count(),
                'identity' => $all->where('type', 'identity')->count(),
                'support' => $all->where('type', 'support')->count(),
                'library' => $all->where('type', 'library')->count(),
                'orphan' => $all->where('type', 'orphan')->count(),
            ],
        ]);
    }

    public function upload(Request $request, ImageOptimizer $optimizer)
    {
        $data = $request->validate([
            'file' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:15360'],
            'files' => ['nullable', 'array', 'min:1', 'max:20'],
            'files.*' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,gif,pdf', 'max:15360'],
        ]);

        $files = $request->file('files', []);
        if ($request->hasFile('file')) {
            $files[] = $request->file('file');
        }
        if ($files === []) {
            throw ValidationException::withMessages([
                'files' => 'Choose at least one image or PDF to upload.',
            ]);
        }

        $storedPaths = [];
        $assets = collect();
        try {
            DB::transaction(function () use ($files, $optimizer, &$storedPaths, $assets, $request): void {
                foreach ($files as $file) {
                    $extension = strtolower((string) $file->guessExtension());
                    $originalName = basename(str_replace('\\', '/', $file->getClientOriginalName()));
                    $originalName = preg_replace('/[\x00-\x1F\x7F]/u', '', $originalName) ?? '';
                    $originalName = mb_substr(trim($originalName), 0, 255);

                    if ($extension === 'pdf') {
                        $path = $file->storeAs('media-library', Str::uuid().'.pdf', 'public');
                    } else {
                        $path = $optimizer->store($file, 'media-library');
                    }

                    if (! is_string($path) || $path === '') {
                        throw new \RuntimeException('An uploaded file could not be stored.');
                    }
                    $storedPaths[] = $path;

                    $assets->push(MediaAsset::query()->create([
                        'original_name' => $originalName !== '' ? $originalName : 'Uploaded file',
                        'path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => (int) Storage::disk('public')->size($path),
                        'uploaded_by' => $request->user()->id,
                    ]));
                }
            });
        } catch (Throwable $exception) {
            Storage::disk('public')->delete($storedPaths);

            throw $exception;
        }

        foreach ($assets as $asset) {
            $this->audit->log('media.uploaded', null, [], [
                'label' => $asset->original_name,
                'path' => $asset->path,
                'mime_type' => $asset->mime_type,
            ], $request->user());
        }

        return redirect()->route('admin.media.index', ['type' => 'library'])
            ->with('success', $assets->count() === 1
                ? 'File uploaded to the media library.'
                : $assets->count().' files uploaded to the media library.');
    }

    public function download(Request $request): StreamedResponse
    {
        $key = (string) $request->query('key', '');
        $item = $this->media->find($key);
        abort_unless($item && ($item['exists'] ?? false), 404);

        return Storage::disk($item['disk'])->download(
            $item['path'],
            $item['download_name'] ?? basename($item['path']),
        );
    }

    public function destroy(Request $request)
    {
        $data = $request->validate([
            'keys' => ['nullable', 'array', 'min:1', 'max:100'],
            'keys.*' => ['string', 'max:500', 'distinct'],
            'key' => ['nullable', 'string', 'max:500'],
        ]);

        $keys = $data['keys'] ?? (isset($data['key']) ? [$data['key']] : []);
        if ($keys === []) {
            throw ValidationException::withMessages([
                'keys' => 'Select at least one media file to delete.',
            ]);
        }

        $available = $this->media->catalog()->keyBy('key');
        $deleted = 0;
        $skipped = 0;

        foreach ($keys as $key) {
            $item = $available->get($key);
            if (! $item || ! $this->media->delete($key)) {
                $skipped++;

                continue;
            }

            $this->audit->log('media.deleted', null, [], [
                'label' => $item['label'] ?? $key,
                'path' => $item['path'] ?? null,
                'type' => $item['type'] ?? null,
            ], $request->user());
            $deleted++;
        }

        if ($deleted === 0) {
            return back()->with('error', 'No selected media files could be deleted. They may already be missing.');
        }

        $message = "Deleted {$deleted} media file(s).";
        if ($skipped > 0) {
            $message .= " {$skipped} file(s) were skipped because they were already missing.";
        }

        return back()->with('success', $message);
    }
}
