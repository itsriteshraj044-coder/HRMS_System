<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\CustomField;
use App\Services\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomFieldController extends Controller
{
    public function __construct(private readonly TenantContext $context) {}

    public function index(): View
    {
        return view('tenant.custom-fields.index', ['fields' => CustomField::query()->where('entity', 'employee')->withCount('values')->orderBy('sort_order')->orderBy('id')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $v = $this->validated($request);
        $key = $request->input('key') ?: Str::slug(Str::ascii($v['label']), '_');
        $key = preg_replace('/[^a-z0-9_]/', '', $key) ?: 'field';
        if (CustomField::query()->where('entity', 'employee')->where('key', $key)->exists()) {
            throw ValidationException::withMessages(['key' => __('custom_fields.errors.key_taken')]);
        }
        $f = CustomField::create($v + ['entity' => 'employee', 'key' => mb_substr($key, 0, 50), 'sort_order' => CustomField::query()->count()]);
        app(AuditLogger::class)->log('custom_field.created', $f, new: ['key' => $f->key]);

        return back()->with('status', __('custom_fields.saved'));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $f = CustomField::query()->findOrFail($id);
        $v = $this->validated($request, $f);
        $f->update($v + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('custom_fields.saved'));
    }

    public function move(Request $request, int $id): RedirectResponse
    {
        $fields = CustomField::query()->where('entity', 'employee')->orderBy('sort_order')->orderBy('id')->get()->values();
        $i = $fields->search(fn ($f) => $f->id === $id);
        abort_if($i === false, 404);
        $j = $request->input('direction') === 'up' ? $i - 1 : $i + 1;
        if (isset($fields[$j])) {
            [$fields[$i], $fields[$j]] = [$fields[$j], $fields[$i]];
        }
        foreach ($fields as $pos => $f) {
            $f->forceFill(['sort_order' => $pos])->save();
        }

        return back();
    }

    private function validated(Request $request, ?CustomField $field = null): array
    {
        $v = $request->validate([
            'label' => ['required', 'string', 'max:100'], 'key' => ['nullable', 'string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/'],
            'type' => [$field ? 'nullable' : 'required', Rule::in(CustomField::TYPES)],
            'options' => ['nullable', 'string', 'max:2000'], 'help' => ['nullable', 'string', 'max:255'],
        ]);
        $type = $field?->type ?? $v['type']; // type is fixed once data may exist
        $options = null;
        if ($type === 'select') {
            $options = array_values(array_unique(array_filter(array_map(fn ($o) => mb_substr(trim($o), 0, 100), preg_split('/\r?\n/', (string) ($v['options'] ?? ''))))));
            if (count($options) < 2) {
                throw ValidationException::withMessages(['options' => __('surveys.errors.options')]);
            }
        }

        return ['label' => $v['label'], 'type' => $type, 'options' => $options, 'help' => $v['help'] ?? null,
            'is_required' => $request->boolean('is_required'), 'visible_to_employee' => $request->boolean('visible_to_employee')];
    }
}
