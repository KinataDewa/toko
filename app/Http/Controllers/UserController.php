<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    private const MESSAGES = [
        'name.required' => 'Nama wajib diisi.',
        'email.required' => 'Email wajib diisi.',
        'email.email' => 'Format email tidak valid.',
        'email.unique' => 'Email ini sudah dipakai akun lain.',
        'role.in' => 'Peran tidak valid.',
        'password.required' => 'Password wajib diisi.',
        'password.min' => 'Password minimal 8 karakter.',
        'password.confirmed' => 'Konfirmasi password tidak sama.',
    ];

    public function index(Request $request)
    {
        $users = User::query()
            ->when(! $request->user()->isSuperAdmin(), fn ($q) => $q->where('role', '!=', User::ROLE_SUPER_ADMIN))
            ->orderByDesc('is_active')
            ->orderByRaw("CASE role WHEN 'super_admin' THEN 0 WHEN 'owner' THEN 1 ELSE 2 END")
            ->orderBy('name')
            ->get();

        return view('users.index', compact('users'));
    }

    public function create()
    {
        return view('users.form', ['user' => null]);
    }

    public function store(Request $request)
    {
        $allowedRoles = $this->allowedRoles($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'role' => ['required', Rule::in($allowedRoles)],
            'password' => 'required|string|min:8|confirmed',
        ], self::MESSAGES);

        (new User())->forceFill([
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
            'password' => Hash::make($data['password']),
            'is_active' => true,
        ])->save();

        return redirect()->route('users.index')->with('status', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(Request $request, User $user)
    {
        $this->ensureCanManage($request, $user);

        return view('users.form', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $this->ensureCanManage($request, $user);
        $allowedRoles = $this->allowedRoles($request);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in($allowedRoles)],
            'password' => 'nullable|string|min:8|confirmed',
        ], self::MESSAGES);

        // tidak boleh mengubah peran akun sendiri (supaya akses admin/pemilik tidak hilang)
        if ($user->id === $request->user()->id && $data['role'] !== $user->role) {
            throw ValidationException::withMessages([
                'role' => 'Kamu tidak bisa mengubah perananmu sendiri.',
            ]);
        }

        $attrs = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
        ];
        if (! empty($data['password'])) {
            $attrs['password'] = Hash::make($data['password']);
        }

        $user->forceFill($attrs)->save();

        return redirect()->route('users.index')->with('status', 'Data pengguna diperbarui.');
    }

    public function toggle(Request $request, User $user)
    {
        $this->ensureCanManage($request, $user);

        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Kamu tidak bisa menonaktifkan akunmu sendiri.']);
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        return back()->with('status', $user->is_active ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan.');
    }

    /** @return list<string> */
    private function allowedRoles(Request $request): array
    {
        return $request->user()->isSuperAdmin()
            ? [User::ROLE_SUPER_ADMIN, User::ROLE_OWNER, User::ROLE_KASIR]
            : [User::ROLE_OWNER, User::ROLE_KASIR];
    }

    private function ensureCanManage(Request $request, User $target): void
    {
        if ($target->isSuperAdmin() && ! $request->user()->isSuperAdmin()) {
            abort(404);
        }
    }
}