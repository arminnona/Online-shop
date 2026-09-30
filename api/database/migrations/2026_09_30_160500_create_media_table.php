<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * تصاویر محصول، پکیج و دسته.
 *
 * رابطه چندریختی است تا یک جدول برای همه کافی باشد. فایل‌ها روی دیسک
 * `media` می‌نشینند و Caddy آن‌ها را روی /files سرو می‌کند، پس درخواست
 * تصویر به PHP نمی‌رسد.
 *
 * @see docs/ARCHITECTURE.md بخش ۴ و ۷
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media', function (Blueprint $table): void {
            $table->id();

            $table->morphs('mediable');

            // مسیر نسبی روی دیسک media
            $table->string('path');

            $table->string('alt')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedInteger('size_bytes')->nullable();

            $table->boolean('is_primary')->default(false);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->index(['mediable_type', 'mediable_id', 'sort']);
        });

        // هر کالا حداکثر یک تصویر اصلی دارد.
        DB::statement(
            'CREATE UNIQUE INDEX media_single_primary
             ON media (mediable_type, mediable_id) WHERE is_primary = true'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('media');
    }
};
