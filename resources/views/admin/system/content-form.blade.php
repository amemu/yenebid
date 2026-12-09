@extends('layouts.admin')
@section('content')
@php
    $groups = [
        'page' => 'Website page (public content + SEO)',
        'seo' => 'Route SEO only (home, auctions, login…)',
        'faq' => 'FAQ item',
        'how' => 'How-it-works step',
        'bonus_faq' => 'Bonus FAQ',
        'bonus_terms' => 'Bonus terms and safeguards',
    ];
@endphp
<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <p class="kicker">CMS</p>
            <h1 class="section-title">{{ $editing ? 'Edit page' : 'Create page' }}</h1>
            <p class="mt-2 text-sm text-ink/55">
                {{ $editing ? 'Update page content, SEO metadata, and publish status.' : 'Create a new website page or SEO record.' }}
            </p>
        </div>
        <a class="btn btn-ghost" href="{{ route('admin.content.index', ['group' => $content->group ?: 'page']) }}">Back to list</a>
    </div>

    @if ($errors->any())
        <div class="card border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
            <ul class="list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form
        class="card space-y-5 p-5"
        method="POST"
        enctype="multipart/form-data"
        action="{{ $editing ? route('admin.content.update', $content) : route('admin.content.store') }}"
    >
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label class="label">Type</label>
                <select class="field" name="group" @disabled($editing && $content->isReserved()) required>
                    @foreach ($groups as $key => $label)
                        <option value="{{ $key }}" @selected(old('group', $content->group) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @if ($editing && $content->isReserved())
                    <input type="hidden" name="group" value="{{ $content->group }}">
                    <p class="mt-1 text-xs text-ink/50">Core page type is locked.</p>
                @endif
            </div>
            <div>
                <label class="label">Slug / URL key</label>
                <input
                    class="field"
                    name="slug"
                    value="{{ old('slug', $content->slug) }}"
                    placeholder="about-us"
                    @readonly($editing && $content->isReserved())
                    required
                >
                @if ($editing && $content->isReserved())
                    <p class="mt-1 text-xs text-ink/50">Core slug is locked so public routes keep working.</p>
                @endif
            </div>
        </div>

        <div>
            <label class="label">Title · English</label>
            <input class="field" name="title" value="{{ old('title', $content->title) }}" required>
        </div>

        <div>
            <label class="label">Content editor · English {{ $content->group === 'seo' ? '(internal note — not shown on route SEO records)' : '(HTML allowed)' }}</label>
            <textarea class="field font-mono text-sm" name="body" rows="{{ in_array(old('group', $content->group), ['page'], true) ? 16 : 8 }}" required>{{ old('body', $content->body) }}</textarea>
        </div>

        <section class="space-y-4 rounded-2xl border border-brand/20 bg-brand-soft/30 p-4">
            <div>
                <h2 class="font-bold">Amharic content editor</h2>
                <p class="text-xs text-ink/55">If a translation is left blank, the English text is shown instead.</p>
            </div>
            <div>
                <label class="label">Title · Amharic</label>
                <input class="field" name="title_am" value="{{ old('title_am', $content->title_am) }}" maxlength="180" lang="am">
            </div>
            <div>
                <label class="label">Content · Amharic {{ $content->group === 'seo' ? '(internal note)' : '(HTML allowed)' }}</label>
                <textarea class="field font-mono text-sm" name="body_am" rows="{{ in_array(old('group', $content->group), ['page'], true) ? 16 : 8 }}" lang="am">{{ old('body_am', $content->body_am) }}</textarea>
            </div>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label class="label">Page button · English</label>
                    <input class="field" name="cta_label_en" value="{{ old('cta_label_en', $content->cta_label_en) }}" maxlength="120">
                </div>
                <div>
                    <label class="label">Page button · Amharic</label>
                    <input class="field" name="cta_label_am" value="{{ old('cta_label_am', $content->cta_label_am) }}" maxlength="120" lang="am">
                </div>
            </div>
            <p class="text-xs text-ink/50">The Bonus page uses these labels for its wallet button. Leave a language blank to use its built-in default.</p>
        </section>

        <div
            class="rounded-2xl border border-line bg-paper/60 p-4"
            x-data="{
                current: @js($content->heroImageUrl()),
                preview: @js($content->heroImageUrl()),
                replacement: null,
                chooseImage(event) {
                    const file = event.target.files?.[0];
                    if (!file) return;
                    if (this.replacement) URL.revokeObjectURL(this.replacement);
                    this.replacement = URL.createObjectURL(file);
                    this.preview = this.replacement;
                    if (this.$refs.removeImage) this.$refs.removeImage.checked = false;
                },
                toggleRemoval(event) {
                    this.preview = event.target.checked ? null : (this.replacement || this.current);
                }
            }"
        >
            <div class="mb-3">
                <h2 class="font-bold">Hero / banner image</h2>
                <p class="text-xs text-ink/55">Used on the public page when its layout has a hero area. Upload a JPG, PNG, or WebP up to 8 MB. Images are kept at their original dimensions; PNG optimization is lossless and JPEG/WebP use a high-quality setting.</p>
            </div>
            <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_14rem] md:items-start">
                <div>
                    <label class="label" for="content-hero-image">Upload or replace image</label>
                    <input
                        id="content-hero-image"
                        class="field"
                        type="file"
                        name="hero_image"
                        accept="image/jpeg,image/png,image/webp"
                        @change="chooseImage($event)"
                    >
                    @error('hero_image')
                        <p class="mt-1 text-xs font-semibold text-rose-700">{{ $message }}</p>
                    @enderror
                    @if ($content->hero_image_path)
                        <label class="mt-3 flex items-center gap-2 text-sm text-rose-700">
                            <input x-ref="removeImage" type="checkbox" name="remove_hero_image" value="1" @change="toggleRemoval($event)">
                            Remove the current banner image
                        </label>
                    @endif
                </div>
                <div class="overflow-hidden rounded-xl border border-line bg-white p-2">
                    <template x-if="preview">
                        <img :src="preview" alt="Hero image preview" class="h-36 w-full rounded-lg object-cover">
                    </template>
                    <p x-show="!preview" class="flex h-36 items-center justify-center text-center text-xs text-ink/45">No hero image selected</p>
                    <p class="mt-2 text-center text-[11px] text-ink/50" x-show="preview">Image preview</p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-line bg-paper/60 p-4">
            <div class="mb-3 flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold">SEO</h2>
                    <p class="text-xs text-ink/50">Search engines and social previews use these fields.</p>
                </div>
                <label class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $content->is_published))>
                    Enabled
                </label>
            </div>
            <div class="grid gap-3 md:grid-cols-2">
                <div>
                    <label class="label">SEO title</label>
                    <input class="field" name="seo_title" value="{{ old('seo_title', $content->seo_title) }}" maxlength="180" placeholder="Shown in browser tab / Google">
                </div>
                <div>
                    <label class="label">SEO title · Amharic</label>
                    <input class="field" name="seo_title_am" value="{{ old('seo_title_am', $content->seo_title_am) }}" maxlength="180" lang="am">
                </div>
                <div>
                    <label class="label">OG image URL</label>
                    <input class="field" name="og_image" value="{{ old('og_image', $content->og_image) }}" maxlength="500" placeholder="https://...">
                </div>
                <div class="md:col-span-2">
                    <label class="label">SEO description</label>
                    <textarea class="field" name="seo_description" rows="3" maxlength="500" placeholder="Up to ~160 characters">{{ old('seo_description', $content->seo_description) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label">SEO description · Amharic</label>
                    <textarea class="field" name="seo_description_am" rows="3" maxlength="500" lang="am">{{ old('seo_description_am', $content->seo_description_am) }}</textarea>
                </div>
                <div class="md:col-span-2">
                    <label class="label">SEO keywords</label>
                    <input class="field" name="seo_keywords" value="{{ old('seo_keywords', $content->seo_keywords) }}" maxlength="500" placeholder="5Santim, auction, Ethiopia">
                </div>
                <div class="md:col-span-2">
                    <label class="label">SEO keywords · Amharic</label>
                    <input class="field" name="seo_keywords_am" value="{{ old('seo_keywords_am', $content->seo_keywords_am) }}" maxlength="500" lang="am">
                </div>
                <div>
                    <label class="label">Sort order</label>
                    <input class="field" type="number" min="0" name="sort_order" value="{{ old('sort_order', $content->sort_order ?? 0) }}">
                </div>
            </div>
        </div>

        <div class="flex flex-wrap gap-2">
            <button class="btn btn-primary" type="submit">{{ $editing ? 'Save page & SEO' : 'Create page' }}</button>
            @if ($editing && $content->publicUrl())
                <a class="btn btn-ghost" href="{{ $content->publicUrl() }}" target="_blank" rel="noopener">Open public page</a>
            @endif
            <a class="btn btn-ghost" href="{{ route('admin.content.index', ['group' => $content->group ?: 'page']) }}">Cancel</a>
        </div>
    </form>

    @if ($editing && ! $content->isReserved())
        <form class="card border-rose-200 p-4" method="POST" action="{{ route('admin.content.destroy', $content) }}" onsubmit="return confirm('Delete this page permanently?')">
            @csrf
            @method('DELETE')
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <p class="font-semibold text-rose-700">Delete page</p>
                    <p class="text-sm text-ink/55">This cannot be undone.</p>
                </div>
                <button class="btn btn-danger" type="submit">Delete</button>
            </div>
        </form>
    @endif
</div>
@endsection
