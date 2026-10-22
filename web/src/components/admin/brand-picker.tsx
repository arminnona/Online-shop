"use client";

import { useState } from "react";

import { inputClass } from "@/components/ui/field";
import { Button } from "@/components/ui/button";
import { useBrands, useSaveBrand } from "@/lib/api/catalog";
import { errorMessage, fieldError } from "@/lib/api/errors";

const NEW = "__new__";

/**
 * انتخاب برند کالا، با ساختن برند تازه همان‌جا.
 *
 * برند در فهرست نبود؟ آخرین گزینه «برند تازه…» یک ورودی کوچک باز می‌کند؛
 * با ذخیره، برند ساخته و برای همین کالا انتخاب می‌شود. لوگو و کشور بعداً از
 * زبانهٔ «برندها» اضافه می‌شوند.
 */
export function BrandPicker({
  id,
  value,
  onChange,
}: {
  id?: string;
  value: string;
  onChange: (brandId: string) => void;
}) {
  const brands = useBrands();
  const create = useSaveBrand(null);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState("");

  if (adding) {
    return (
      <div className="space-y-1">
        <div className="flex gap-2">
          <input
            id={id}
            autoFocus
            className={inputClass}
            placeholder="نام برند تازه"
            value={name}
            onChange={(event) => setName(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === "Enter") {
                event.preventDefault();
                (
                  event.currentTarget.nextElementSibling as HTMLButtonElement | null
                )?.click();
              }
            }}
          />
          <Button
            size="sm"
            className="h-11 shrink-0"
            loading={create.isPending}
            disabled={name.trim() === ""}
            onClick={() =>
              create.mutate(
                { name: name.trim() },
                {
                  onSuccess: ({ brand }) => {
                    onChange(String(brand.id));
                    setAdding(false);
                    setName("");
                  },
                },
              )
            }
          >
            ساختن
          </Button>
          <Button
            size="sm"
            variant="ghost"
            className="h-11 shrink-0"
            onClick={() => setAdding(false)}
          >
            انصراف
          </Button>
        </div>
        {create.isError && (
          <p className="text-xs text-rose-600">
            {fieldError(create.error, "name") ?? errorMessage(create.error)}
          </p>
        )}
      </div>
    );
  }

  return (
    <select
      id={id}
      className={inputClass}
      value={value}
      onChange={(event) => {
        if (event.target.value === NEW) setAdding(true);
        else onChange(event.target.value);
      }}
    >
      <option value="">بدون برند</option>
      {(brands.data ?? []).map((brand) => (
        <option key={brand.id} value={brand.id}>
          {brand.name}
          {brand.name_en !== null ? ` (${brand.name_en})` : ""}
          {brand.is_active ? "" : " — غیرفعال"}
        </option>
      ))}
      <option value={NEW}>＋ برند تازه…</option>
    </select>
  );
}
