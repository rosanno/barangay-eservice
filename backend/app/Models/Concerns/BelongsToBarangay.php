<?php

namespace App\Models\Concerns;

use App\Models\Barangay;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @mixin Model
 * @phpstan-require-extends Model
 */
trait BelongsToBarangay
{
    protected static function bootBelongsToBarangay(): void
    {
        static::addGlobalScope('barangay', function (Builder $q) {
            if (($id = Tenant::id()) !== null) {
                $q->where($q->getModel()->qualifyColumn('barangay_id'), $id);
            }
        });

        static::creating(function ($model) {
            if (auth()->check()) {
                $id = Tenant::id();
                abort_if(!$id, 422, 'Select a barangay first.');
                $model->barangay_id = $id;
            }
        });
    }

    public function barangay()
    {
        return $this->belongsTo(Barangay::class);
    }
}