<?php

declare(strict_types=1);

use App\Support\Slug;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * برند، جدا از کالا.
 *
 * تا اینجا برند یک متن آزاد روی محصول بود؛ «امرن»، «Omron» و «اُمرن» سه
 * برند جدا در فیلتر می‌شدند. حالا برند یک ردیف است با نام فارسی (یکتا)،
 * نام انگلیسی برای جستجو، نامک برای صفحهٔ برند، کشور و لوگو (لوگو در
 * جدول چندریختی `media`، مثل تصویر دسته).
 *
 * برندهای متنی موجود (از اکسل) به ردیف تبدیل و به محصولشان وصل می‌شوند و
 * ستون متنی می‌رود تا دو منبع برای یک چیز نماند.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->string('name_en', 120)->nullable();
            $table->string('slug', 140)->unique();
            $table->string('country', 80)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('brand_id')->nullable()->after('category_id')->constrained()->nullOnDelete();
        });

        $names = DB::table('products')
            ->whereNotNull('brand')
            ->whereRaw("trim(brand) <> ''")
            ->selectRaw('DISTINCT trim(brand) AS name')
            ->pluck('name');

        $now = now();

        foreach ($names as $index => $name) {
            $slug = Slug::unique(
                (string) $name,
                fn (string $candidate): bool => DB::table('brands')->where('slug', $candidate)->exists(),
            );

            $id = DB::table('brands')->insertGetId([
                'name' => $name,
                'slug' => $slug,
                'sort' => $index,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('products')->whereRaw('trim(brand) = ?', [$name])->update(['brand_id' => $id]);
        }

        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn('brand');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('brand', 120)->nullable();
        });

        DB::statement('UPDATE products p SET brand = b.name FROM brands b WHERE b.id = p.brand_id');

        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('brand_id');
        });

        Schema::dropIfExists('brands');
    }
};
