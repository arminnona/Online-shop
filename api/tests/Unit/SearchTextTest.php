<?php

declare(strict_types=1);

use App\Support\SearchText;

it('makes the Arabic and Persian shapes of a word identical', function (): void {
    expect(SearchText::normalize('كيف'))->toBe(SearchText::normalize('کیف'));
});

it('makes Persian and English digits identical', function (): void {
    expect(SearchText::normalize('۱۰'))->toBe('10');
});

it('treats a zero-width non-joiner like a space', function (): void {
    expect(SearchText::normalize('بسته‌بندی'))->toBe('بسته بندی');
});

it('collapses repeated whitespace and trims', function (): void {
    expect(SearchText::normalize("  الف   ب \n"))->toBe('الف ب');
});

it('returns an empty string for null', function (): void {
    expect(SearchText::normalize(null))->toBe('');
});

it('gives postgres a from/to pair of equal length', function (): void {
    // translate() در پستگرس نویسه‌به‌نویسه نگاشت می‌کند، پس طول دو رشته
    // باید یکی باشد وگرنه نگاشت جابجا می‌شود.
    $bindings = SearchText::translateBindings();

    expect(mb_strlen($bindings['from']))->toBe(mb_strlen($bindings['to']));
});
