<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SetupController extends Controller
{
    public function status()
    {
        return response()->json([
            'data' => [
                'required' => !Barangay::whereNotNull('setup_completed_at')->exists(),
                'has_admin' => User::where('role', 'admin')->exists(),
            ]
        ]);
    }

    public function store(Request $request)
    {
        $token = (string) config('app.setup_token');
        abort_unless($token !== '' && hash_equals($token, (string) $request->input('setup_token')), 403, 'Invalid setup token.');

        $hasAdmin = User::where('role', 'admin')->exists();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'municipality' => ['required', 'string', 'max:255'],
            'province' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ] + ($hasAdmin ? [] : [
                'admin_name' => ['required', 'string', 'max:255'],
                'admin_email' => ['required', 'email', 'unique:users,email'],
                'admin_password' => ['required', 'string', 'min:8', 'confirmed'],
            ]));

        DB::transaction(function () use ($request, $data, $hasAdmin) {
            // Reuse the default row from the earlier migration, so existing data stays linked
            $barangay = Barangay::orderBy('id')->lockForUpdate()->first() ?? new Barangay();
            abort_if(Barangay::whereNotNull('setup_completed_at')->exists(), 409, 'Setup is already done.');

            $barangay->fill(collect($data)->only(['name', 'municipality', 'province'])->all());
            foreach (['address', 'contact_number', 'email'] as $field) {
                $barangay->$field = $data[$field] ?? null;
            }
            if ($request->hasFile('logo')) {
                $barangay->logo_path = $request->file('logo')->store('logos', 'public');
            }
            $barangay->setup_completed_at = now();
            $barangay->save();

            if (!$hasAdmin) {
                $user = new User();
                $user->forceFill([
                    'name' => $data['admin_name'],
                    'email' => $data['admin_email'],
                    'password' => Hash::make($data['admin_password']),
                    'role' => 'admin',
                    'barangay_id' => $barangay->id,
                    'is_active' => true,
                    'email_verified_at' => now(),
                ])->save();
            }
        });

        return response()->json(['message' => 'Setup complete.'], 201);
    }
}
