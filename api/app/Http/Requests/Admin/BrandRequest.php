<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Brand;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BrandRequest extends FormRequest
{
    private bool $slugRejected = false;

    protected function prepareForValidation(): void
    {
        foreach (['name', 'name_en', 'country'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim((string) $this->input($field))]);
            }
        }

        // نامک پیش از بررسی یکتایی یکسان می‌شود.
        $slug = $this->input('slug');

        if (is_string($slug) && trim($slug) !== '') {
            $normalized = Slug::make($slug);
            $this->slugRejected = $normalized === '';
            $this->merge(['slug' => $normalized]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $brand = $this->route('brand');
        $id = $brand instanceof Brand ? $brand->id : null;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('brands', 'name')->ignore($id)],
            'name_en' => ['nullable', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:140', Rule::unique('brands', 'slug')->ignore($id)],
            'country' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'نام برند را وارد کنید.',
            'name.unique' => 'برندی با همین نام هست.',
            'slug.unique' => 'این نامک قبلاً استفاده شده است.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->slugRejected) {
                    $validator->errors()->add('slug', 'نامک معتبر نیست؛ حداقل یک حرف یا رقم لازم است.');
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validatedAttributes(): array
    {
        $data = $this->validated();

        // نامک خالی یعنی «از روی نام بساز».
        if (($data['slug'] ?? null) === null || $data['slug'] === '') {
            unset($data['slug']);
        }

        foreach (['name_en', 'country', 'description'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] === '') {
                $data[$column] = null;
            }
        }

        foreach (['sort', 'is_active'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] === null) {
                unset($data[$column]);
            }
        }

        return $data;
    }
}
