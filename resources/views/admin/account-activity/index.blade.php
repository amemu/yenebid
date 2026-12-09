@extends('layouts.admin')

@section('content')
    @php
        $sortUrl = function (string $column) use ($sort, $direction): string {
            $nextDirection = $sort === $column && $direction === 'asc' ? 'desc' : 'asc';

            return route('admin.account-activity.index', array_merge(request()->except('page'), [
                'sort' => $column,
                'direction' => $nextDirection,
            ]));
        };
        $sortMark = fn (string $column): string => $sort === $column ? ($direction === 'asc' ? '↑' : '↓') : '↕';
    @endphp

    <div class="space-y-5">
        <div>
            <p class="kicker">Participant records</p>
            <h1 class="mt-1 text-3xl font-extrabold">Account activity</h1>
            <p class="mt-2 text-sm text-ink/60">Review participant account events, including sign-ins, profile changes, and verification activity.</p>
        </div>

        <section class="card p-4 md:p-5">
            <form method="GET" action="{{ route('admin.account-activity.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6 lg:items-end">
                <div>
                    <label class="label" for="activity-from">From</label>
                    <input class="field" id="activity-from" name="from" type="date" value="{{ $filters['from'] ?? '' }}">
                </div>
                <div>
                    <label class="label" for="activity-to">To</label>
                    <input class="field" id="activity-to" name="to" type="date" value="{{ $filters['to'] ?? '' }}">
                </div>
                <div>
                    <label class="label" for="activity-name">Participant name</label>
                    <input class="field" id="activity-name" name="name" value="{{ $filters['name'] ?? '' }}" maxlength="120" placeholder="Search name">
                </div>
                <div>
                    <label class="label" for="activity-phone">Phone number</label>
                    <input class="field" id="activity-phone" name="phone" value="{{ $filters['phone'] ?? '' }}" maxlength="32" inputmode="tel" placeholder="Search phone">
                </div>
                <div>
                    <label class="label" for="activity-action">Activity type</label>
                    <select class="field" id="activity-action" name="action">
                        <option value="">All activity types</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ \Illuminate\Support\Str::headline($action) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button class="btn btn-primary flex-1" type="submit">Filter</button>
                    <a class="btn btn-soft" href="{{ route('admin.account-activity.index') }}">Reset</a>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3 md:px-5">
                <h2 class="font-bold">Participant activity log</h2>
                <p class="text-sm text-ink/55">{{ number_format($activities->total()) }} record(s)</p>
            </div>
            <div class="table-wrap-scroll">
                <table class="w-full min-w-[920px] text-left text-sm">
                    <thead class="bg-paper text-xs uppercase tracking-wide text-ink/55">
                        <tr>
                            <th class="px-4 py-3" aria-sort="{{ $sort === 'created_at' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="inline-flex items-center gap-1" href="{{ $sortUrl('created_at') }}">Date &amp; time <span aria-hidden="true">{{ $sortMark('created_at') }}</span></a></th>
                            <th class="px-4 py-3" aria-sort="{{ $sort === 'participant' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="inline-flex items-center gap-1" href="{{ $sortUrl('participant') }}">Participant <span aria-hidden="true">{{ $sortMark('participant') }}</span></a></th>
                            <th class="px-4 py-3" aria-sort="{{ $sort === 'phone' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="inline-flex items-center gap-1" href="{{ $sortUrl('phone') }}">Phone <span aria-hidden="true">{{ $sortMark('phone') }}</span></a></th>
                            <th class="px-4 py-3" aria-sort="{{ $sort === 'action' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="inline-flex items-center gap-1" href="{{ $sortUrl('action') }}">Activity <span aria-hidden="true">{{ $sortMark('action') }}</span></a></th>
                            <th class="px-4 py-3" aria-sort="{{ $sort === 'ip_address' ? ($direction === 'asc' ? 'ascending' : 'descending') : 'none' }}"><a class="inline-flex items-center gap-1" href="{{ $sortUrl('ip_address') }}">IP address <span aria-hidden="true">{{ $sortMark('ip_address') }}</span></a></th>
                            <th class="px-4 py-3">Details</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line/70">
                        @forelse ($activities as $activity)
                            @php
                                $metaSummary = collect($activity->meta ?? [])
                                    ->map(fn ($value, $key) => \Illuminate\Support\Str::headline((string) $key).': '.(is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE)))
                                    ->implode(' · ');
                                $details = collect([$metaSummary, $activity->user_agent])->filter()->implode(' · ');
                            @endphp
                            <tr class="hover:bg-paper/70">
                                <td class="whitespace-nowrap px-4 py-3">{{ $activity->created_at?->timezone(config('app.timezone'))->format('d M Y H:i:s') ?? '—' }}</td>
                                <td class="px-4 py-3">
                                    @if ($activity->user)
                                        <a class="font-semibold text-brand hover:underline" href="{{ route('admin.users.show', $activity->user) }}">{{ $activity->user->name }}</a>
                                    @else
                                        <span class="text-ink/55">Unlinked activity</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3">{{ $activity->user?->phone ?? data_get($activity->meta, 'phone') ?? '—' }}</td>
                                <td class="px-4 py-3 font-semibold">{{ \Illuminate\Support\Str::headline($activity->action) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $activity->ip_address ?: '—' }}</td>
                                <td class="max-w-sm px-4 py-3 text-xs text-ink/60" title="{{ $details }}">{{ \Illuminate\Support\Str::limit($details ?: '—', 120) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-4 py-10 text-center text-ink/55">No account activity matches these filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($activities->hasPages())
                <div class="border-t border-line px-4 py-4 md:px-5">{{ $activities->links() }}</div>
            @endif
        </section>
    </div>
@endsection
