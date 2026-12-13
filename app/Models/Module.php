<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Module catalogue entry (platform-level). */
class Module extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dependencies' => 'array',
            'is_core' => 'boolean',
            'is_available' => 'boolean',
        ];
    }

    /** @return list<string> */
    public function dependencyKeys(): array
    {
        return array_values($this->dependencies ?? []);
    }
}
