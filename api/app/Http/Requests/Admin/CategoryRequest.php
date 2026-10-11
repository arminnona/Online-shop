<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\Category;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CategoryRequest extends FormRequest
{
    private bool $slugRejected = false;

    protected function prepareForValidation(): void
    {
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
        $category = $this->route('category');
        $id = $category instanceof Category ? $category->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'integer', 'exists:categories,id'],
            'slug' => [
                'nullable', 'string', 'max:180',
                Rule::unique('categories', 'slug')->ignore($id),
            ],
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
            'name.required' => 'نام دسته را وارد کنید.',
            'parent_id.exists' => 'دسته والد پیدا نشد.',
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

                $category = $this->route('category');

                if (! $category instanceof Category) {
                    return;
                }

                $parentId = $this->input('parent_id');
                $parentId = $parentId === null ? null : (int) $parentId;

                // بردن دسته زیر یکی از زیرمجموعه‌های خودش، آن شاخه را از
                // درخت جدا می‌کند و دیگر در هیچ پرسشی دیده نمی‌شود.
                if (! $category->canMoveUnder($parentId)) {
                    $validator->errors()->add(
                        'parent_id',
                        'دسته را نمی‌توان زیر خودش یا زیر یکی از زیرمجموعه‌هایش برد.'
                    );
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
        } else {
            $data['slug'] = Slug::make($data['slug']);
        }

        // ستون‌های NOT NULL: null یا رشته خالی یعنی «دست نزن».
        foreach (['name', 'sort', 'is_active'] as $column) {
            if (array_key_exists($column, $data) && ($data[$column] === null || $data[$column] === '')) {
                unset($data[$column]);
            }
        }

        return $data;
    }
}
