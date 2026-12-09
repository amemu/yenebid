<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NavigationItem;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class NavigationController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index()
    {
        return view('admin.system.navigation', [
            'items' => NavigationItem::query()->orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= ((int) NavigationItem::query()->max('sort_order')) + 1;
        $data['is_active'] = $request->boolean('is_active', true);
        $item = NavigationItem::query()->create($data);
        $this->audit->log('navigation_item.created', $item, [], $data, $request->user());

        return back()->with('success', 'Menu item created.');
    }

    public function update(Request $request, NavigationItem $navigationItem)
    {
        $data = $this->validated($request);
        $data['sort_order'] ??= $navigationItem->sort_order;
        $data['is_active'] = $request->boolean('is_active');
        $before = $navigationItem->only(['label_en', 'label_am', 'url', 'sort_order', 'is_active']);
        $navigationItem->update($data);
        $this->audit->log('navigation_item.updated', $navigationItem, $before, $data, $request->user());

        return back()->with('success', 'Menu item updated.');
    }

    public function destroy(Request $request, NavigationItem $navigationItem)
    {
        $before = $navigationItem->only(['label_en', 'label_am', 'url', 'sort_order', 'is_active']);
        $navigationItem->delete();
        $this->audit->log('navigation_item.deleted', $navigationItem, $before, [], $request->user());

        return back()->with('success', 'Menu item removed.');
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'label_en' => ['required', 'string', 'max:80'],
            'label_am' => ['required', 'string', 'max:80'],
            'url' => ['required', 'string', 'max:2048', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! is_string($value)) {
                    $fail('Menu links must be an internal path or an HTTPS URL.');

                    return;
                }
                if (str_starts_with($value, '/')
                    && ! str_starts_with($value, '//')
                    && ! str_contains($value, '\\')
                    && ! preg_match('/[\x00-\x1F\x7F]/', $value)) {
                    return;
                }
                $parts = parse_url($value);
                if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
                    $fail('Menu links must be an internal path or an HTTPS URL.');
                }
            }],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['nullable', 'boolean'],
        ]);
    }
}
