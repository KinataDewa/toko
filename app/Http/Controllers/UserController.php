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

    public function index()
    {
        $users = User::orderByDesc('is_active')
            ->orderBy('role')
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
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email',
            'role' => 'required|in:owner,kasir',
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

    public function edit(User $user)
    {
        return view('users.form', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => 'required|in:owner,kasir',
            'password' => 'nullable|string|min:8|confirmed',
        ], self::MESSAGES);

        // pemilik tidak boleh menurunkan perannya sendiri (supaya toko selalu punya pemilik)
        if ($user->id === $request->user()->id && $data['role'] !== 'owner') {
            throw ValidationException::withMessages([
                'role' => 'Kamu tidak bisa menurunkan perananmu sendiri.',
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
        if ($user->id === $request->user()->id) {
            return back()->withErrors(['user' => 'Kamu tidak bisa menonaktifkan akunmu sendiri.']);
        }

        $user->forceFill(['is_active' => ! $user->is_active])->save();

        return back()->with('status', $user->is_active ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan.');
    }
}