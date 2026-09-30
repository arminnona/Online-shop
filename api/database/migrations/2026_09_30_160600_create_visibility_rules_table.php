<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * گروه‌هایی که یک کالا (محصول یا پکیج) را می‌بینند.
 *
 * **نبودن ردیف یعنی «همه گروه‌ها»**، نه «هیچ گروه». این‌طوری کالای تازه
 * بدون تنظیم اضافه برای همه دیده می‌شود و ادمین فقط وقتی محدودیت
 * می‌خواهد ردیف اضافه می‌کند.
 *
 * @see docs/SPEC.md بخش ۴ و ۶
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visibility_rules', function (Blueprint $table): void {
            $table->id();

            // محصول یا پکیج
            $table->morphs('priceable');

            $table->foreignId('group_id')->constrained('customer_groups')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['priceable_type', 'priceable_id', 'group_id'], 'visibility_rules_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visibility_rules');
    }
};
