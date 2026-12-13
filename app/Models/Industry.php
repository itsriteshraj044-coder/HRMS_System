<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Industry template (platform-level, not tenant-owned). The `config` JSON
 * drives provisioning defaults; no industry-specific logic is hardcoded.
 */
class Industry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'is_system' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function tenants(): HasMany
    {
        return $this->hasMany(Tenant::class);
    }

    /** @return list<string> */
    public function recommendedModules(): array
    {
        return array_values($this->config['recommended_modules'] ?? []);
    }

    public function configValue(string $key, mixed $default = []): mixed
    {
        return data_get($this->config, $key, $default);
    }
}
