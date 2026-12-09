<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AccountActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AccountActivityController extends Controller
{
    public function index(Request $request)
    {
        $actions = AccountActivity::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        $filters = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:32'],
            'action' => ['nullable', 'string', 'max:80', Rule::in($actions->all())],
            'sort' => ['nullable', Rule::in(['created_at', 'participant', 'phone', 'action', 'ip_address'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $participantUserScope = static function (Builder $users): void {
            $users->whereHas('roles', fn (Builder $roles) => $roles->where('slug', 'participant'))
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->whereIn('slug', ['admin', 'finance', 'support']));
        };

        $query = AccountActivity::query()
            ->leftJoin('users as activity_users', 'activity_users.id', '=', 'account_activities.user_id')
            ->select('account_activities.*')
            ->with('user')
            ->where(function (Builder $activities) use ($participantUserScope): void {
                $activities->whereHas('user', $participantUserScope)
                    ->orWhereNull('account_activities.user_id');
            })
            ->when(filled($filters['from'] ?? null), fn (Builder $activities) => $activities->whereDate('account_activities.created_at', '>=', $filters['from']))
            ->when(filled($filters['to'] ?? null), fn (Builder $activities) => $activities->whereDate('account_activities.created_at', '<=', $filters['to']))
            ->when(filled($filters['name'] ?? null), function (Builder $activities) use ($filters): void {
                $term = '%'.trim($filters['name']).'%';
                $activities->whereHas('user', function (Builder $users) use ($term): void {
                    $users->where(function (Builder $names) use ($term): void {
                        $names->where('name', 'like', $term)
                            ->orWhere('first_name', 'like', $term)
                            ->orWhere('last_name', 'like', $term);
                    });
                });
            })
            ->when(filled($filters['phone'] ?? null), function (Builder $activities) use ($filters): void {
                $term = '%'.trim($filters['phone']).'%';
                $activities->where(function (Builder $phoneQuery) use ($term): void {
                    $phoneQuery->whereHas('user', fn (Builder $users) => $users->where('phone', 'like', $term))
                        ->orWhere('account_activities.meta->phone', 'like', $term);
                });
            })
            ->when(filled($filters['action'] ?? null), fn (Builder $activities) => $activities->where('account_activities.action', $filters['action']));

        $sort = $filters['sort'] ?? 'created_at';
        $direction = $filters['direction'] ?? 'desc';
        $sortColumns = [
            'created_at' => 'account_activities.created_at',
            'participant' => 'activity_users.name',
            'phone' => 'activity_users.phone',
            'action' => 'account_activities.action',
            'ip_address' => 'account_activities.ip_address',
        ];

        $activities = $query
            ->orderBy($sortColumns[$sort], $direction)
            ->orderByDesc('account_activities.id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.account-activity.index', [
            'activities' => $activities,
            'actions' => $actions,
            'filters' => $filters,
            'sort' => $sort,
            'direction' => $direction,
        ]);
    }
}
