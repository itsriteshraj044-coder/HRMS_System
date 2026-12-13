<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Industry;
use App\Services\Catalogue\IndustryTemplateService;
use App\Services\Modules\ModuleManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use JsonException;

/**
 * Industry template editor. Simple lists are edited one-item-per-line;
 * structured parts (leave categories, rules, shifts, workflows, custom
 * fields, terminology) as JSON — both validated by IndustryTemplateService.
 */
class IndustryController extends Controller
{
    public const JSON_KEYS = ['leave_categories', 'attendance_rules', 'shift_structures', 'approval_workflows', 'custom_employee_fields', 'terminology'];

    public function __construct(private readonly IndustryTemplateService $templates) {}

    public function index(): View
    {
        return view('platform.industries.index', [
            'industries' => Industry::query()->withCount('tenants')->orderByDesc('is_system')->orderBy('sort_order')->get(),
        ]);
    }

    public function create(Request $request, ModuleManager $modules): View
    {
        $base = $request->filled('from') ? Industry::query()->find($request->integer('from')) : Industry::query()->where('key', 'other')->first();

        return view('platform.industries.form', ['industry' => null, 'config' => $base?->config ?? [], 'catalogue' => $modules->catalogue()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $industry = $this->templates->create($this->input($request));

        return redirect()->route('platform.industries.edit', $industry)->with('status', __('industries.created'));
    }

    public function edit(Industry $industry, ModuleManager $modules): View
    {
        return view('platform.industries.form', ['industry' => $industry, 'config' => $industry->config, 'catalogue' => $modules->catalogue()]);
    }

    public function update(Request $request, Industry $industry): RedirectResponse
    {
        $this->templates->update($industry, $this->input($request) + ['is_active' => $request->boolean('is_active')]);

        return back()->with('status', __('industries.updated'));
    }

    public function duplicate(Request $request, Industry $industry): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $copy = $this->templates->duplicate($industry, $data['name']);

        return redirect()->route('platform.industries.edit', $copy)->with('status', __('industries.duplicated'));
    }

    public function destroy(Industry $industry): RedirectResponse
    {
        $this->templates->delete($industry);

        return redirect()->route('platform.industries.index')->with('status', __('industries.deleted'));
    }

    /** @return array{name:string,description:?string,icon:?string,config:array} */
    private function input(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'recommended_modules' => ['nullable', 'array'],
            'recommended_modules.*' => ['string'],
            'lists' => ['nullable', 'array'],
            'lists.*' => ['nullable', 'string', 'max:20000'],
            'json' => ['nullable', 'array'],
            'json.*' => ['nullable', 'string', 'max:50000'],
        ]);

        $config = ['recommended_modules' => array_values($data['recommended_modules'] ?? [])];
        foreach (IndustryTemplateService::LIST_KEYS as $key) {
            $config[$key] = preg_split('/\r\n|\r|\n/', (string) ($data['lists'][$key] ?? '')) ?: [];
        }
        foreach (self::JSON_KEYS as $key) {
            try {
                $config[$key] = json_decode((string) ($data['json'][$key] ?? '') ?: '[]', true, 32, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw ValidationException::withMessages(["json.$key" => __('industries.errors.json', ['part' => __('industries.parts.'.$key)])]);
            }
            if (! is_array($config[$key])) {
                throw ValidationException::withMessages(["json.$key" => __('industries.errors.json', ['part' => __('industries.parts.'.$key)])]);
            }
        }

        try {
            $config = $this->templates->validateConfig($config);
        } catch (ValidationException $e) {
            // Re-key nested errors onto the form fields they came from.
            $errors = [];
            foreach ($e->errors() as $key => $messages) {
                $root = explode('.', preg_replace('/^config\./', '', $key))[0];
                $field = in_array($root, self::JSON_KEYS, true) ? "json.$root" : (in_array($root, IndustryTemplateService::LIST_KEYS, true) ? "lists.$root" : $root);
                $errors[$field] = array_merge($errors[$field] ?? [], $messages);
            }
            throw ValidationException::withMessages($errors);
        }

        return ['name' => $data['name'], 'description' => $data['description'] ?? null, 'icon' => $data['icon'] ?? null, 'config' => $config];
    }
}
