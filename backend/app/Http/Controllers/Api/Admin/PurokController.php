<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Purok;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PurokController extends Controller
{
    public function index(Request $request)
    {
        $puroks = Purok::query()
            ->with('leader')
            ->withCount(['households', 'members'])
            ->when($request->search, fn($q, $s) =>
                $q->where(fn($w) => $w->where('name', 'like', "%$s%")
                    ->orWhere('leader_name', 'like', "%$s%")
                    ->orWhereHas('leader', fn($l) => $l->where('name', 'like', "%$s%"))))
            ->when($request->filled('is_active'), fn($q) =>
                $q->where('is_active', $request->boolean('is_active')))
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $puroks]);
    }

    public function show(Purok $purok)
    {
        $purok->load('leader')->loadCount(['households', 'members']);

        return response()->json(['data' => $purok]);
    }

    public function store(Request $request)
    {
        $purok = Purok::create($this->validated($request));

        return response()->json(['data' => $purok->load('leader')], 201);
    }

    public function update(Request $request, Purok $purok)
    {
        $purok->update($this->validated($request, $purok->id));

        return response()->json(['data' => $purok->fresh('leader')]);
    }

    public function destroy(Purok $purok)
    {
        if ($purok->households()->exists()) {
            return response()->json([
                'message' => 'Cannot delete a purok that still has households. Reassign them first.',
            ], 422);
        }

        $purok->delete();

        return response()->json(['message' => 'Purok deleted.']);
    }

    public function residentOptions(Request $request)
    {
        $residents = User::query()
            ->where('role', 'resident')
            ->when($request->search, fn($q, $s) => $q->where('name', 'like', "%$s%"))
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn($u) => [
                'uuid' => $u->id, // users have no uuid column, so this holds the id
                'name' => $u->name,
                'phone' => $u->phone,
            ]);

        return response()->json(['data' => $residents]);
    }

    private function validated(Request $request, $ignoreId = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('puroks', 'name')->ignore($ignoreId)],
            'description' => ['nullable', 'string', 'max:255'],
            'leader_uuid' => ['nullable', 'integer', Rule::exists('users', 'id')->where('role', 'resident')],
            'is_active' => ['boolean'],
        ]);

        // only touch the leader when the request includes it
        if (array_key_exists('leader_uuid', $data)) {
            $leaderId = $data['leader_uuid']; // actually the user's id
            unset($data['leader_uuid']);

            $data['leader_id'] = $leaderId;

            if ($leaderId) {
                $data['leader_name'] = null;
                $data['leader_contact'] = null;
            }
        }

        return $data;
    }
}