<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * نوع یک مشخصه دسته.
 *
 * @see docs/SPEC.md بخش ۳
 */
enum AttributeType: string
{
    case Text = 'text';
    case Number = 'number';
    case Select = 'select';
    case Multiselect = 'multiselect';
    case Boolean = 'boolean';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'متن',
            self::Number => 'عدد',
            self::Select => 'انتخاب از لیست',
            self::Multiselect => 'چندانتخابی',
            self::Boolean => 'بله/خیر',
        };
    }

    /** این نوع فهرست گزینه لازم دارد. */
    public function needsOptions(): bool
    {
        return $this === self::Select || $this === self::Multiselect;
    }

    /**
     * قاعده اعتبارسنجی مقدار این مشخصه روی یک محصول.
     *
     * @param  list<string>  $options
     * @return list<mixed>
     */
    public function validationRules(array $options = []): array
    {
        return match ($this) {
            self::Text => ['string', 'max:500'],
            self::Number => ['numeric'],
            self::Boolean => ['boolean'],
            self::Select => ['string', 'in:'.implode(',', $options)],
            self::Multiselect => ['array'],
        };
    }
}
