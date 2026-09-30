<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * دسته‌بندی درختی، بدون محدودیت در تعداد سطح.
 *
 * ساختار «لیست همسایگی» است (هر ردیف به پدرش اشاره می‌کند) و پرسش‌های
 * اجداد و فرزندان با `WITH RECURSIVE` پستگرس انجام می‌شوند. ستون
 * denormal مثل `path` یا `depth` نگه نمی‌داریم، چون با جابجایی دسته‌ها
 * از حقیقت عقب می‌ماند و باید دستی بازسازی شود.
 *
 * @see docs/SPEC.md بخش ۳
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table): void {
            $table->id();

            /*
             | حذف دسته‌ای که زیرمجموعه دارد ممنوع است: درخت نباید ردیف
             | سرگردان پیدا کند. پنل اول باید زیرمجموعه‌ها را جابجا کند.
             */
            $table->foreignId('parent_id')->nullable()
                ->constrained('categories')->restrictOnDelete();

            $table->string('name');

            // در آدرس فروشگاه استفاده می‌شود، پس در کل سایت یکتاست.
            $table->string('slug')->unique();

            $table->text('description')->nullable();
            $table->string('image_path')->nullable();

            // ترتیب نمایش بین هم‌سطح‌ها
            $table->unsignedInteger('sort')->default(0);

            $table->boolean('is_active')->default(true);
            $table->timestamps();

            // فهرست فرزندان یک دسته، به ترتیب نمایش
            $table->index(['parent_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
