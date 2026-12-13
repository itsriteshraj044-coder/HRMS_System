<?php

namespace App\Services\Workflow;

use App\Models\TenantSetting;
use App\Models\Workflow;
use App\Services\Modules\ModuleManager;

/**
 * Which approval workflow (if any) built-in requests follow. Without a
 * binding, leave and expense claims keep the classic single-step approval
 * by the reporting manager / approvers in scope.
 */
class WorkflowBindings
{
    public const KEYS = ['leave', 'expense'];

    /** @return array<string, ?int> */
    public function all(): array
    {
        $v = (array) (TenantSetting::query()->where('group', 'workflows')->where('key', 'bindings')->value('value') ?? []);

        return array_combine(self::KEYS, array_map(fn ($k) => isset($v[$k]) && $v[$k] ? (int) $v[$k] : null, self::KEYS));
    }

    public function save(array $values): void
    {
        $row = TenantSetting::query()->firstOrNew(['group' => 'workflows', 'key' => 'bindings']);
        $row->value = array_intersect_key($values, array_flip(self::KEYS));
        $row->save();
    }

    /** The active workflow bound to $key, when the workflows module is usable and the workflow has steps. */
    public function workflowFor(string $key): ?Workflow
    {
        if (! app(ModuleManager::class)->isUsable('workflows')) {
            return null;
        }
        $id = $this->all()[$key] ?? null;

        return $id ? Workflow::query()->where('is_active', true)->whereHas('steps')->find($id) : null;
    }
}
