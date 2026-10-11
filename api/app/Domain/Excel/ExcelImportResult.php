<?php

declare(strict_types=1);

namespace App\Domain\Excel;

/**
 * نتیجه یک ورود اکسل — هر ردیف یا موفق می‌شود یا خطایش کنار بقیه ردیف‌ها
 * ثبت می‌شود؛ یک ردیف خراب کل فایل را متوقف نمی‌کند.
 */
final class ExcelImportResult
{
    public int $created = 0;

    public int $updated = 0;

    /** @var list<array{row: int, message: string}> */
    public array $errors = [];

    public function addError(int $row, string $message): void
    {
        $this->errors[] = ['row' => $row, 'message' => $message];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'created' => $this->created,
            'updated' => $this->updated,
            'failed' => count($this->errors),
            'errors' => $this->errors,
        ];
    }
}
