@extends('layouts.admin')
@section('content')
<div class="mx-auto max-w-4xl space-y-6" x-data="{ editId: null }">
    <div>
        <p class="kicker">Catalog</p>
        <h1 class="section-title">Categories</h1>
        <p class="mt-2 text-sm text-ink/55">Create, edit, activate, or delete categories. Categories with auctions can only be deactivated.</p>
    </div>

    @if (auth()->user()->canAdmin('categories.create'))
    <form class="card grid gap-3 p-5 md:grid-cols-2" method="POST" action="{{ route('admin.categories.store') }}">
        @csrf
        <div class="md:col-span-2"><h2 class="font-bold">Create new category</h2></div>
        <div><label class="label">Name</label><input class="field" name="name" value="{{ old('name') }}" required></div>
        <div><label class="label">Sort order</label><input class="field" type="number" min="0" name="sort_order" value="{{ old('sort_order', 0) }}"></div>
        <div class="md:col-span-2"><label class="label">Description</label><input class="field" name="description" value="{{ old('description') }}"></div>
        <label class="flex items-center gap-2 text-sm md:col-span-2"><input type="checkbox" name="is_active" value="1" checked> Active</label>
        <div class="md:col-span-2"><button class="btn btn-primary" type="submit">Create category</button></div>
    </form>
    @endif

    <form method="POST" action="{{ route('admin.categories.bulk') }}" id="categories-bulk">
        @csrf
        <div class="card overflow-hidden">
            @if (auth()->user()->canAdmin('categories.update') || auth()->user()->canAdmin('categories.delete'))
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-4 py-3">
                <label class="flex items-center gap-2 text-sm font-semibold">
                    <input type="checkbox" onclick="document.querySelectorAll('[data-category-check]').forEach((el) => el.checked = this.checked)">
                    Select all
                </label>
                <div class="flex flex-wrap gap-2">
                    @if (auth()->user()->canAdmin('categories.update'))
                    <button class="btn btn-ghost" name="action" value="activate" type="submit">Activate</button>
                    <button class="btn btn-ghost" name="action" value="deactivate" type="submit">Deactivate</button>
                    @endif
                    @if (auth()->user()->canAdmin('categories.delete'))
                    <button class="btn btn-danger" name="action" value="delete" type="submit" onclick="return confirm('Delete selected categories that have no auctions?')">Delete selected</button>
                    @endif
                </div>
            </div>
            @endif

            <div class="divide-y divide-line">
                @forelse ($categories as $category)
                    <div class="flex flex-wrap items-start gap-3 p-4">
                        @if (auth()->user()->canAdmin('categories.update') || auth()->user()->canAdmin('categories.delete'))
                            <input form="categories-bulk" type="checkbox" name="ids[]" value="{{ $category->id }}" data-category-check class="mt-1">
                        @endif
                        <div class="min-w-0 flex-1" x-show="editId !== {{ $category->id }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <p class="font-bold">{{ $category->name }}</p>
                                @include('partials.status', ['status' => $category->is_active ? 'active' : 'paused'])
                                <span class="text-xs text-ink/45">{{ $category->auctions_count }} auction(s)</span>
                            </div>
                            <p class="mt-1 text-sm text-ink/55">{{ $category->description ?: 'No description' }}</p>
                            <p class="mt-1 font-mono text-xs text-ink/40">{{ $category->slug }} · sort {{ $category->sort_order }}</p>
                        </div>
                        <div class="flex gap-2" x-show="editId !== {{ $category->id }}">
                            @if (auth()->user()->canAdmin('categories.update'))
                                <button class="btn btn-ghost" type="button" @click="editId = {{ $category->id }}">Edit</button>
                            @endif
                            @if (auth()->user()->canAdmin('categories.delete'))
                            <button
                                class="btn btn-danger"
                                form="delete-category-{{ $category->id }}"
                                type="submit"
                                @if ($category->auctions_count > 0) disabled title="Has auctions" @endif
                                onclick="return confirm('Delete this category?')"
                            >Delete</button>
                            @endif
                        </div>
                        @if (auth()->user()->canAdmin('categories.update'))
                        <div class="w-full rounded-2xl border border-line bg-paper p-4" x-show="editId === {{ $category->id }}" x-cloak>
                            <div class="grid gap-3 md:grid-cols-2">
                                <div><label class="label">Name</label><input class="field" form="edit-category-{{ $category->id }}" name="name" value="{{ $category->name }}" required></div>
                                <div><label class="label">Sort order</label><input class="field" form="edit-category-{{ $category->id }}" type="number" min="0" name="sort_order" value="{{ $category->sort_order }}"></div>
                                <div class="md:col-span-2"><label class="label">Description</label><input class="field" form="edit-category-{{ $category->id }}" name="description" value="{{ $category->description }}"></div>
                                <label class="flex items-center gap-2 text-sm md:col-span-2"><input form="edit-category-{{ $category->id }}" type="checkbox" name="is_active" value="1" @checked($category->is_active)> Active</label>
                                <div class="flex gap-2 md:col-span-2">
                                    <button class="btn btn-primary" form="edit-category-{{ $category->id }}" type="submit">Save</button>
                                    <button class="btn btn-ghost" type="button" @click="editId = null">Cancel</button>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                @empty
                    <div class="p-8 text-ink/55">No categories yet.</div>
                @endforelse
            </div>
        </div>
    </form>

    @foreach ($categories as $category)
        <form id="edit-category-{{ $category->id }}" method="POST" action="{{ route('admin.categories.update', $category) }}" class="hidden">
            @csrf @method('PUT')
        </form>
        <form id="delete-category-{{ $category->id }}" method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="hidden">
            @csrf @method('DELETE')
        </form>
    @endforeach
</div>
@endsection
