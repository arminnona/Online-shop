<?php

declare(strict_types=1);

use App\Support\Slug;

it('keeps Persian letters instead of throwing them away', function (): void {
    // Str::slug لاراول از این رشته چیزی باقی نمی‌گذارد.
    expect(Slug::make('دستگاه فشار خون'))->toBe('دستگاه-فشار-خون');
});

it('normalizes the Arabic shapes of Persian letters', function (): void {
    // «كيف» با «ك» و «ي» عربی نوشته شده و باید همان نامک «کیف» بدهد.
    expect(Slug::make('كيف'))->toBe(Slug::make('کیف'));
});

it('turns Persian digits into English ones', function (): void {
    expect(Slug::make('باند ۱۰ سانتی'))->toBe('باند-10-سانتی');
});

it('treats a zero-width non-joiner as a separator', function (): void {
    expect(Slug::make('بسته‌بندی'))->toBe('بسته-بندی');
});

it('drops punctuation and collapses separators', function (string $input): void {
    expect(Slug::make($input))->toBe('الف-ب');
})->with([
    'الف   ب',
    'الف---ب',
    'الف _ ب',
    '  الف، ب!  ',
    'الف / ب',
]);

it('handles a mix of Persian and Latin', function (): void {
    expect(Slug::make('ماسک N95 سه لایه'))->toBe('ماسک-n95-سه-لایه');
});

it('adds a number when the slug is already taken', function (): void {
    $taken = ['باند', 'باند-2'];

    expect(Slug::unique('باند', fn (string $slug): bool => in_array($slug, $taken, true)))
        ->toBe('باند-3');
});

it('never returns an empty slug', function (): void {
    // ورودی فقط علامت، نامک خالی می‌داد که در آدرس بی‌معنی است.
    expect(Slug::unique('!!!', fn (): bool => false))->toBe('item');
});
