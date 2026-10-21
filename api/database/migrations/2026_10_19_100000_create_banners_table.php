<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banners', function (Blueprint $table): void {
            $table->id();
            // برای ادمین در فهرست، و متن جایگزین تصویر برای صفحه‌خوان.
            $table->string('title', 120)->nullable();
            // مسیر داخلی (`/categories/x`) یا نشانی کامل؛ خالی یعنی بنر لینک ندارد.
            $table->string('link', 500)->nullable();

            $table->string('desktop_path');
            $table->unsignedInteger('desktop_width');
            $table->unsignedInteger('desktop_height');

            // خالی: روی گوشی هم همان تصویر دسکتاپ.
            $table->string('mobile_path')->nullable();
            $table->unsignedInteger('mobile_width')->nullable();
            $table->unsignedInteger('mobile_height')->nullable();

            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banners');
    }
};
