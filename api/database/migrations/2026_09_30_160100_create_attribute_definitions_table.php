<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * مشخصه‌هایی که یک دسته تعریف می‌کند. زیرمجموعه‌ها آن‌ها را به ارث
 * می‌برند، پس مشخصه مشترک یک بار در دسته والد تعریف می‌شود.
 *
 * مقدار مشخصه‌ها در ستون jsonb محصول ذخیره می‌شود و کلید هر مقدار،
 * ستون `key` همین جدول است. پس key بعد از ساخته شدن عوض نمی‌شود، وگرنه
 * مقدارهای ثبت‌شده بی‌صاحب می‌مانند.
 *
 * @see docs/SPEC.md بخش ۳
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attribute_definitions', function (Blueprint $table): void {
            $table->id();

            // با حذف دسته، مشخصه‌هایش هم می‌روند.
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();

            $table->string('name');

            // کلید انگلیسی و ثابت، برای ستون jsonb محصول
            $table->string('key', 64);

            // متن، عدد، انتخاب از لیست، چندانتخابی، بله/خیر
            $table->enum('type', ['text', 'number', 'select', 'multiselect', 'boolean']);

            // فقط برای select و multiselect: فهرست گزینه‌ها
            $table->jsonb('options')->nullable();

            // واحد نمایشی مقدار عددی، مثل «میلی‌متر»
            $table->string('unit_label', 32)->nullable();

            $table->boolean('is_required')->default(false);
            $table->boolean('is_filterable')->default(false);

            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            // یک دسته نمی‌تواند دو مشخصه با یک کلید داشته باشد.
            $table->unique(['category_id', 'key']);

            $table->index(['category_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attribute_definitions');
    }
};
