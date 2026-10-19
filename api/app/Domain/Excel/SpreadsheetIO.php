<?php

declare(strict_types=1);

namespace App\Domain\Excel;

use App\Support\Digits;
use BackedEnum;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * خواندن و نوشتن فایل اکسل — پوسته نازک روی PhpSpreadsheet، فقط برای
 * جلوگیری از تکرار «هدر ردیف اول، بقیه داده» در هر گزارش.
 *
 * @see docs/SPEC.md بخش ۱۸ (ماتریس قیمت → ورود و خروج اکسل) و ۱۹ (خروجی اکسل گزارش‌ها)
 */
final class SpreadsheetIO
{
    /** سقف ردیف داده در یک فایل ورودی (بدون هدر). */
    public const MAX_ROWS = 5000;

    /** سقف عددی مبالغ ریالی، هم‌خوان با قاعده‌های فرم. */
    public const MAX_AMOUNT = 999_999_999_999;

    /**
     * فقط این دو قالب خوانده می‌شود؛ HTML/XML/ODS و مانند آن‌ها راه
     * حمله (XXE، ارجاع بیرونی) هستند و لازم هم نیستند.
     *
     * @var list<string>
     */
    private const READERS = ['Xlsx', 'Csv'];

    /**
     * فایل را می‌خواند و هر ردیف را با کلید همان هدر ستونش برمی‌گرداند.
     * ردیف خالی رد می‌شود.
     *
     * فرمول **محاسبه نمی‌شود** (متن خامش برمی‌گردد) و فقط داده خوانده
     * می‌شود. بیش از `$maxRows` ردیف داده خطای `RuntimeException` است.
     *
     * @return list<array<string, mixed>>
     */
    public static function read(string $path, int $maxRows = self::MAX_ROWS): array
    {
        $reader = IOFactory::createReaderForFile($path, self::READERS);
        $reader->setReadDataOnly(true);

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet();

        if ($sheet->getHighestDataRow() - 1 > $maxRows) {
            $spreadsheet->disconnectWorksheets();

            throw new RuntimeException(sprintf('تعداد ردیف‌های فایل بیش از حد مجاز است (حداکثر %d ردیف).', $maxRows));
        }

        // بدون محاسبه فرمول و بدون قالب‌بندی: مقدار خام سلول.
        $rows = $sheet->toArray(null, false, false, false);
        $spreadsheet->disconnectWorksheets();

        if ($rows === []) {
            return [];
        }

        $header = array_map(
            fn (mixed $cell): string => trim((string) $cell),
            array_shift($rows),
        );

        $result = [];

        foreach ($rows as $row) {
            if (array_filter($row, fn (mixed $cell): bool => trim((string) $cell) !== '') === []) {
                continue;
            }

            $byHeader = [];

            foreach ($header as $index => $key) {
                if ($key === '') {
                    continue;
                }

                $byHeader[$key] = $row[$index] ?? null;
            }

            $result[] = $byHeader;
        }

        return $result;
    }

    /**
     * عدد صحیح از مقدار یک سلول.
     *
     * ارقام فارسی/عربی به لاتین می‌روند، جداکننده هزارگان حذف می‌شود و
     * هر چیز غیرعددی، اعشار واقعی، منفی (مگر `$allowNegative`) یا خارج
     * از بازه **خطا** است — نه صفر. «۱٬۵۰۰٬۰۰۰.۰۰» مجاز است چون
     * مقدارش صحیح است.
     *
     * @return int|null null فقط وقتی سلول خالی و `$required` نادرست باشد
     *
     * @throws RuntimeException
     */
    public static function parseInt(mixed $value, string $label, bool $required = true, bool $allowNegative = false): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            if ($required) {
                throw new RuntimeException(sprintf('«%s» خالی است.', $label));
            }

            return null;
        }

        if (is_bool($value)) {
            throw new RuntimeException(sprintf('«%s» باید عدد باشد.', $label));
        }

        if (is_int($value)) {
            $number = $value;
        } elseif (is_float($value)) {
            if (! is_finite($value) || floor($value) !== $value || abs($value) > self::MAX_AMOUNT) {
                throw new RuntimeException(sprintf('«%s» باید عدد صحیح باشد.', $label));
            }

            $number = (int) $value;
        } else {
            $text = Digits::toLatin(trim((string) $value));
            // «٫» اعشار فارسی است؛ بقیه جداکننده هزارگان‌اند.
            $text = str_replace('٫', '.', $text);
            $text = str_replace(['،', '٬', ',', ' ', "\u{00A0}", "\u{200C}"], '', $text);

            if (preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $text, $m) !== 1) {
                throw new RuntimeException(sprintf('«%s» باید عدد باشد.', $label));
            }

            if (isset($m[3]) && trim($m[3], '0') !== '') {
                throw new RuntimeException(sprintf('«%s» باید عدد صحیح باشد (اعشار پذیرفته نمی‌شود).', $label));
            }

            if (strlen(ltrim($m[2], '0')) > 13) {
                throw new RuntimeException(sprintf('«%s» بیش از حد بزرگ است.', $label));
            }

            $number = (int) ($m[1] === '-' ? '-'.$m[2] : $m[2]);
        }

        if ($number < 0 && ! $allowNegative) {
            throw new RuntimeException(sprintf('«%s» نباید منفی باشد.', $label));
        }

        if (abs($number) > self::MAX_AMOUNT) {
            throw new RuntimeException(sprintf('«%s» بیش از حد بزرگ است.', $label));
        }

        return $number;
    }

    /**
     * رشته‌ای که با نویسه فرمول شروع شود را بی‌خطر می‌کند.
     *
     * اکسل سلولی که با `= + - @` (یا tab/CR) شروع شود را فرمول می‌گیرد؛
     * نام کالایی مثل «=HYPERLINK(...)» نباید در دست ادمین اجرا شود.
     */
    public static function safeText(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }

    /**
     * یک سلول خروجی را صریح می‌نویسد: عدد، عدد می‌ماند (حتی منفی)؛
     * رشته همیشه رشته است، با پیشوند ضدفرمول در صورت لزوم.
     */
    private static function writeCell(Worksheet $sheet, int $column, int $row, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        $address = Coordinate::stringFromColumnIndex($column).$row;

        if (is_int($value) || is_float($value)) {
            $sheet->setCellValueExplicit($address, $value, DataType::TYPE_NUMERIC);

            return;
        }

        if (is_bool($value)) {
            $sheet->setCellValueExplicit($address, $value, DataType::TYPE_BOOL);

            return;
        }

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        $sheet->setCellValueExplicit($address, self::safeText((string) $value), DataType::TYPE_STRING);
    }

    /**
     * فایل اکسل تازه می‌سازد و مستقیم به مرورگر جریان می‌دهد.
     *
     * `$rows` می‌تواند آرایه یا هر iterable (مثلاً generator روی chunk
     * دیتابیس) باشد؛ ردیف‌ها یکی‌یکی نوشته می‌شوند.
     *
     * @param  list<string>  $header
     * @param  iterable<list<mixed>>  $rows
     */
    public static function download(string $filename, array $header, iterable $rows): StreamedResponse
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        // راست‌به‌چپ، مثل بقیه پنل.
        $sheet->setRightToLeft(true);

        foreach (array_values($header) as $i => $title) {
            self::writeCell($sheet, $i + 1, 1, $title);
        }

        $rowNumber = 2;

        foreach ($rows as $row) {
            foreach (array_values($row) as $i => $value) {
                self::writeCell($sheet, $i + 1, $rowNumber, $value);
            }

            $rowNumber++;
        }

        foreach (range('A', $sheet->getHighestColumn()) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer): void {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
