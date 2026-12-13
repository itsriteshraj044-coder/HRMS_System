<?php

namespace App\Support\Tenancy;

use App\Support\Tenancy\Exceptions\TenantContextMissing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

class TenantScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $context = app(TenantContext::class);

        if ($context->isBypassed()) {
            return;
        }

        if (! $context->check()) {
            throw TenantContextMissing::forModel($model::class);
        }

        $builder->where($model->qualifyColumn('tenant_id'), $context->id());
    }
}
