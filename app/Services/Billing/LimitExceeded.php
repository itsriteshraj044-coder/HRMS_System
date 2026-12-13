<?php

namespace App\Services\Billing;

use Illuminate\Validation\ValidationException;

/**
 * Thrown when an action would exceed a plan / licence limit. Extends
 * ValidationException so web forms show it as a field error and the API
 * returns 422 without extra handling.
 */
class LimitExceeded extends ValidationException
{
    public function __construct(public readonly string $limitKey, public readonly int $limit)
    {
        $validator = validator([], []);
        $validator->errors()->add('limit', __('billing.limits.exceeded', ['limit' => __('billing.limits.'.$limitKey), 'max' => $limit]));
        parent::__construct($validator);
    }
}
