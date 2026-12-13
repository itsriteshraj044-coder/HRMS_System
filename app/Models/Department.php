<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true];

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(Department::class, 'parent_id');
    }

    public function head(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'head_employee_id');
    }

    public function costCentre(): BelongsTo
    {
        return $this->belongsTo(CostCentre::class);
    }

    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /**
     * This department's id plus all descendant ids (within the active tenant).
     *
     * @return list<int>
     */
    public function descendantIdsWithSelf(): array
    {
        $byParent = static::query()->get(['id', 'parent_id'])->groupBy('parent_id');
        $out = [];
        $stack = [$this->id];
        while ($stack !== []) {
            $id = array_pop($stack);
            if (isset($out[$id])) {
                continue; // defensive against cycles
            }
            $out[$id] = true;
            foreach ($byParent->get($id, collect()) as $child) {
                $stack[] = $child->id;
            }
        }

        return array_keys($out);
    }
}
