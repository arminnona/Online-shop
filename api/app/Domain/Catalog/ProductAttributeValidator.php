<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Exceptions\ApiException;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\Validator;

/**
 * اعتبارسنجی مقدار مشخصه‌های یک محصول، بر اساس تعریف دسته‌اش.
 *
 * مشخصه‌های به‌ارث‌رسیده از دسته‌های بالاتر هم شمرده می‌شوند.
 *
 * محصول **پیش‌نویس** از قاعده «اجباری» معاف است: فرم مرحله‌ای باید
 * بتواند کار نیمه‌تمام را ذخیره کند. مقدار نامعتبر ولی حتی در پیش‌نویس
 * هم رد می‌شود، چون داده خراب بعداً سخت‌تر پیدا می‌شود.
 *
 * @see docs/SPEC.md بخش ۳ و ۴
 */
final class ProductAttributeValidator
{
    /**
     * مقدارها را پاک و اعتبارسنجی می‌کند و آرایه آماده ذخیره می‌دهد.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ApiException
     */
    public function validate(Category $category, array $values, bool $isDraft): array
    {
        $definitions = $this->definitionsFor($category);

        // مشخصه‌ای که دسته تعریف نکرده ذخیره نمی‌شود: با عوض شدن دسته
        // محصول، مقدارهای بی‌صاحب جمع می‌شدند.
        $known = [];
        $rules = [];
        $messages = [];

        foreach ($definitions as $definition) {
            $key = $definition->key;

            $value = $values[$key] ?? null;
            $value = $this->clean($definition, $value);

            if ($value !== null) {
                $known[$key] = $value;
            }

            $rules[$key] = $isDraft
                ? $this->withoutRequired($definition)
                : $definition->validationRules();

            if ($definition->type->needsOptions()) {
                $rules[$key.'.*'] = ['string', 'in:'.implode(',', $definition->options ?? [])];
            }

            $messages[$key.'.required'] = sprintf('مشخصه «%s» اجباری است.', $definition->name);
            $messages[$key.'.in'] = sprintf('مقدار «%s» بین گزینه‌های تعریف‌شده نیست.', $definition->name);
            $messages[$key.'.*.in'] = sprintf('یکی از مقدارهای «%s» بین گزینه‌ها نیست.', $definition->name);
            $messages[$key.'.numeric'] = sprintf('مشخصه «%s» باید عدد باشد.', $definition->name);
            $messages[$key.'.boolean'] = sprintf('مشخصه «%s» باید بله یا خیر باشد.', $definition->name);
        }

        $validator = Validator::make($known, $rules, $messages);

        if ($validator->fails()) {
            /** @var array<string, array<int, string>> $errors */
            $errors = $validator->errors()->toArray();

            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مقدار مشخصه‌ها درست نیست.',
                // فیلدها زیر `attributes` می‌آیند تا فرانت بتواند خطا را
                // کنار همان ورودی نشان دهد.
                $this->prefixErrors($errors),
            );
        }

        return $known;
    }

    /**
     * مشخصه‌های موثر یک دسته: تعریف خودش به‌اضافه ارث اجداد، با اولویت
     * تعریف نزدیک‌تر.
     *
     * @return list<AttributeDefinition>
     */
    public function definitionsFor(Category $category): array
    {
        $own = $category->attributeDefinitions()->get();
        $ownKeys = $own->pluck('key')->all();

        return $category->inheritedAttributeDefinitions()
            ->reject(fn (AttributeDefinition $d): bool => in_array($d->key, $ownKeys, true))
            ->concat($own)
            ->values()
            ->all();
    }

    /**
     * مقدار خام از فرانت را به شکل قابل ذخیره تبدیل می‌کند.
     */
    private function clean(AttributeDefinition $definition, mixed $value): mixed
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }

        return match ($definition->type) {
            // عدد ممکن است با ارقام فارسی بیاید.
            AttributeType::Number => is_numeric($normalized = Digits::toLatin((string) $value))
                ? $normalized + 0
                : $value,

            AttributeType::Boolean => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $value,

            AttributeType::Multiselect => is_array($value) ? array_values(array_unique($value)) : [$value],

            AttributeType::Text, AttributeType::Select => is_string($value) ? trim($value) : $value,
        };
    }

    /**
     * @return list<mixed>
     */
    private function withoutRequired(AttributeDefinition $definition): array
    {
        return array_merge(
            ['nullable'],
            $definition->type->validationRules($definition->options ?? []),
        );
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @return array<string, array<int, string>>
     */
    private function prefixErrors(array $errors): array
    {
        $prefixed = [];

        foreach ($errors as $key => $messages) {
            $prefixed['attributes.'.$key] = $messages;
        }

        return $prefixed;
    }
}
