<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\AdminAccess;
use App\Support\AdminPermissions;
use App\Support\EthiopianPhone;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminAccessController extends Controller
{
    public function create()
    {
        return view('admin.users.access', ['account' => null, 'catalog' => AdminPermissions::catalog()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
            ...$this->permissionRules(),
        ]);
        $phone = EthiopianPhone::normalize($data['phone']);
        validator(['phone' => $phone], ['phone' => ['unique:users,phone']])->validate();
        $full = $request->boolean('full_access');
        $permissions = array_values(array_unique($data['permissions'] ?? []));
        AdminAccess::validateGrants($request->user(), $permissions, $full);
        $account = new User;
        $account->fill([
            'name' => $data['name'], 'phone' => $phone, 'email' => $data['email'] ?? null,
            'password' => $data['password'], 'status' => 'active', 'identity_status' => 'unverified',
        ]);
        $account->forceFill(['admin_permissions' => $full ? null : $permissions])->save();
        $account->roles()->attach(Role::query()->where('slug', 'admin')->firstOrFail());
        app(AuditLogger::class)->log('admin.created', $account, [], [
            'full_access' => $full, 'permissions' => $permissions,
        ], $request->user());
        return redirect()->route('admin.admins.index')->with('success', 'Administrator created. Only the selected access has been granted.');
    }

    public function edit(User $user)
    {
        abort_unless($user->isStaff(), 404);
        AdminAccess::assertCanManage(request()->user(), $user);
        return view('admin.users.access', ['account' => $user, 'catalog' => AdminPermissions::catalog()]);
    }

    public function update(Request $request, User $user)
    {
        abort_unless($user->isStaff(), 404);
        AdminAccess::assertCanManage($request->user(), $user);
        AdminAccess::prohibitSelfAccessChange($request->user(), $user);
        $data = $request->validate($this->permissionRules());
        $full = $request->boolean('full_access');
        $permissions = array_values(array_unique($data['permissions'] ?? []));
        AdminAccess::validateGrants($request->user(), $permissions, $full);
        $before = ['full_access' => $user->hasFullAdminAccess(), 'permissions' => $user->admin_permissions];
        // Full access requires the admin role, never finance/support alone.
        if ($full && ! $user->isAdmin()) {
            $user->roles()->syncWithoutDetaching([Role::query()->where('slug', 'admin')->firstOrFail()->id]);
            $user->unsetRelation('roles');
        }
        $user->forceFill(['admin_permissions' => $full ? null : $permissions])->save();
        app(AuditLogger::class)->log('admin.permissions_updated', $user, $before, [
            'full_access' => $full, 'permissions' => $permissions,
        ], $request->user());
        return back()->with('success', 'Administrator permissions saved. Changes apply to subsequent requests, including existing sessions.');
    }

    private function permissionRules(): array
    {
        return [
            'full_access' => ['nullable', 'boolean'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::slugs())],
        ];
    }
}
