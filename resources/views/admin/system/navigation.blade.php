@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    <header>
        <p class="kicker">Website</p>
        <h1 class="section-title">Menu management</h1>
        <p class="mt-2 text-sm text-ink/55">Add, translate, reorder, or hide links in the public top navigation. Links must be internal paths or HTTPS URLs.</p>
    </header>

    <section class="card space-y-4 p-5">
        <h2 class="text-lg font-bold">Add menu item</h2>
        <form method="POST" action="{{ route('admin.navigation.store') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
            @csrf
            <div><label class="label" for="new-label-en">English label</label><input id="new-label-en" class="field" name="label_en" maxlength="80" required value="{{ old('label_en') }}"></div>
            <div><label class="label" for="new-label-am">Amharic label</label><input id="new-label-am" class="field" name="label_am" maxlength="80" required value="{{ old('label_am') }}" lang="am"></div>
            <div class="lg:col-span-2"><label class="label" for="new-url">Link</label><input id="new-url" class="field" name="url" maxlength="2048" placeholder="/help or https://example.com" required value="{{ old('url') }}"></div>
            <div class="flex items-end gap-3"><div class="min-w-20 flex-1"><label class="label" for="new-order">Order</label><input id="new-order" class="field" name="sort_order" type="number" min="0" max="100000" placeholder="Auto"></div><button class="btn btn-primary w-full" type="submit">Add item</button></div>
            <label class="inline-flex items-center gap-2 text-sm sm:col-span-2 lg:col-span-5"><input type="checkbox" name="is_active" value="1" checked> Show in the public menu</label>
        </form>
    </section>

    <section class="space-y-3">
        <h2 class="text-lg font-bold">Current menu</h2>
        @forelse ($items as $item)
            <article class="card space-y-4 p-4 sm:p-5">
                <form id="menu-update-{{ $item->id }}" method="POST" action="{{ route('admin.navigation.update', $item) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 lg:items-end">
                    @csrf
                    @method('PUT')
                    <div><label class="label" for="label-en-{{ $item->id }}">English label</label><input id="label-en-{{ $item->id }}" class="field" name="label_en" maxlength="80" required value="{{ $item->label_en }}"></div>
                    <div><label class="label" for="label-am-{{ $item->id }}">Amharic label</label><input id="label-am-{{ $item->id }}" class="field" name="label_am" maxlength="80" required value="{{ $item->label_am }}" lang="am"></div>
                    <div class="lg:col-span-2"><label class="label" for="url-{{ $item->id }}">Link</label><input id="url-{{ $item->id }}" class="field" name="url" maxlength="2048" required value="{{ $item->url }}"></div>
                    <div class="flex items-end gap-2"><div class="min-w-20 flex-1"><label class="label" for="order-{{ $item->id }}">Order</label><input id="order-{{ $item->id }}" class="field" name="sort_order" type="number" min="0" max="100000" required value="{{ $item->sort_order }}"></div><button class="btn btn-primary" type="submit">Save</button></div>
                    <label class="inline-flex items-center gap-2 text-sm sm:col-span-2 lg:col-span-5"><input type="checkbox" name="is_active" value="1" @checked($item->is_active)> Show in the public menu</label>
                </form>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-3">
                    <p class="break-all text-xs text-ink/50">Preview: {{ app()->getLocale() === 'am' ? $item->label_am : $item->label_en }} → {{ $item->url }}</p>
                    <form method="POST" action="{{ route('admin.navigation.destroy', $item) }}" onsubmit="return confirm('Remove this item from the menu?')">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-danger" type="submit">Delete item</button>
                    </form>
                </div>
            </article>
        @empty
            <div class="card p-6 text-sm text-ink/55">No menu items. Add your first item above.</div>
        @endforelse
    </section>
</div>
@endsection
