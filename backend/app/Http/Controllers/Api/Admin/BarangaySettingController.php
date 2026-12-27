<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barangay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BarangaySettingController extends Controller
{
    private const FIELDS = ['id', 'name', 'address', 'contact_number', 'email', 'office_hours'];

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->barangay($request)->only(self::FIELDS)]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'contact_number' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'office_hours' => ['nullable', 'string', 'max:150'],
        ]);

        // Stored without the "Barangay" prefix
        $validated['name'] = preg_replace('/^\s*barangay\s+/i', '', $validated['name']);

        $barangay = $this->barangay($request);
        $barangay->update($validated);

        return response()->json(['data' => $barangay->only(self::FIELDS)]);
    }

    /** Always the signed-in admin's own barangay, never one taken from the request. */
    private function barangay(Request $request): Barangay
    {
        return Barangay::findOrFail($request->user()->barangay_id);
    }
}