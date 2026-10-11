"use client";

import Link from "next/link";
import { useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import {
  useCategoryAttributes,
  useDeleteCategory,
  useSaveCategory,
  type Category,
} from "@/lib/api/catalog";
import { formatNumber } from "@/lib/format";

/** مسیر کامل دسته از ریشه تا خودش. */
export function categoryPath(all: Category[], category: Category): Category[] {
  const byId = new Map(all.map((row) => [row.id, row]));
  const path: Category[] = [];
  let current: Category | undefined = category;

  while (current !== undefined && path.length < 20) {
    path.unshift(current);
    current = current.parent_id === null ? undefined : byId.get(current.parent_id);
  }

  return path;
}

/**
 * کارت خلاصه دسته: مسیر، وضعیت، شمارنده‌ها و کارهای اصلی.
 * حذف تا وقتی دسته کالا یا زیرمجموعه دارد غیرفعال است (سرور هم نمی‌پذیرد).
 */
export function CategorySummary({
  category,
  all,
  canEdit,
  onSelect,
  onEdit,
  onAddChild,
  onDeleted,
}: {
  category: Category;
  all: Category[];
  canEdit: boolean;
  onSelect: (id: number) => void;
  onEdit: () => void;
  onAddChild: () => void;
  onDeleted: () => void;
}) {
  const attributes = useCategoryAttributes(category.id);
  const toggle = useSaveCategory(category.id);
  const remove = useDeleteCategory();
  const [confirm, setConfirm] = useState<"toggle" | "delete" | null>(null);

  const path = categoryPath(all, category);
  const childCount = all.filter((row) => row.parent_id === category.id).length;
  const productCount = category.products_count ?? 0;
  const ownCount = attributes.data?.own.length;
  const inheritedCount = attributes.data?.inherited.filter(
    (row) => row.category_id !== category.id,
  ).length;

  const deleteBlock =
    productCount > 0
      ? "این دسته کالا دارد؛ ابتدا کالاها را منتقل کنید."
      : childCount > 0
        ? "این دسته زیرمجموعه دارد؛ ابتدا آن‌ها را حذف یا منتقل کنید."
        : null;

  const stats: [string, string][] = [
    ["کالا", formatNumber(productCount)],
    ["زیرمجموعه", formatNumber(childCount)],
    ["مشخصه خود دسته", ownCount === undefined ? "…" : formatNumber(ownCount)],
    ["مشخصه ارثی", inheritedCount === undefined ? "…" : formatNumber(inheritedCount)],
  ];

  return (
    <section className="plain-surface rounded-2xl p-5">
      <nav aria-label="مسیر دسته" className="text-ink-muted flex flex-wrap gap-1 text-xs">
        {path.map((item, index) => (
          <span key={item.id} className="flex items-center gap-1">
            {index > 0 && <span aria-hidden>‹</span>}
            {item.id === category.id ? (
              <span className="text-ink font-medium">{item.name}</span>
            ) : (
              <button
                type="button"
                className="hover:underline"
                onClick={() => onSelect(item.id)}
              >
                {item.name}
              </button>
            )}
          </span>
        ))}
      </nav>

      <div className="mt-3 flex flex-wrap items-center gap-2">
        <h2 className="text-ink text-xl font-bold">{category.name}</h2>
        <Badge tone={category.is_active ? "success" : "neutral"}>
          {category.is_active ? "فعال" : "غیرفعال"}
        </Badge>
        <Link
          href={`/categories/${category.slug}`}
          target="_blank"
          dir="ltr"
          className="text-brand text-xs hover:underline"
        >
          /{category.slug}
        </Link>
      </div>

      {category.description !== null && category.description !== "" && (
        <p className="text-ink-muted mt-2 text-sm">{category.description}</p>
      )}

      <dl className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        {stats.map(([label, value]) => (
          <div key={label} className="bg-page-tint/60 rounded-xl px-3 py-2">
            <dd className="text-lg font-bold" data-numeric>
              {value}
            </dd>
            <dt className="text-ink-muted text-xs">{label}</dt>
          </div>
        ))}
      </dl>

      {canEdit && (
        <div className="mt-4 flex flex-wrap items-center gap-2">
          <Button size="sm" variant="secondary" onClick={onEdit}>
            ویرایش
          </Button>
          <Button size="sm" variant="secondary" onClick={onAddChild}>
            زیرمجموعه تازه
          </Button>
          <Button size="sm" variant="secondary" onClick={() => setConfirm("toggle")}>
            {category.is_active ? "غیرفعال کردن" : "فعال کردن"}
          </Button>
          <Button
            size="sm"
            variant="ghost"
            disabled={deleteBlock !== null}
            onClick={() => setConfirm("delete")}
          >
            حذف
          </Button>
          {deleteBlock !== null && (
            <span className="text-ink-muted text-xs">{deleteBlock}</span>
          )}
        </div>
      )}

      <ConfirmDialog
        open={confirm === "toggle"}
        title={category.is_active ? "غیرفعال کردن دسته" : "فعال کردن دسته"}
        description={
          category.is_active
            ? "دسته و کالاهای آن از فروشگاه پنهان می‌شوند."
            : "دسته دوباره در فروشگاه نمایش داده می‌شود."
        }
        confirmLabel={category.is_active ? "غیرفعال کن" : "فعال کن"}
        danger={category.is_active}
        loading={toggle.isPending}
        error={toggle.error ?? undefined}
        onClose={() => setConfirm(null)}
        onConfirm={() =>
          toggle.mutate(
            {
              name: category.name,
              parent_id: category.parent_id,
              slug: category.slug,
              description: category.description,
              sort: category.sort,
              is_active: !category.is_active,
            },
            { onSuccess: () => setConfirm(null) },
          )
        }
      />

      <ConfirmDialog
        open={confirm === "delete"}
        title="حذف دسته"
        description={`دسته «${category.name}» و مشخصه‌هایش حذف می‌شود.`}
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setConfirm(null)}
        onConfirm={() =>
          remove.mutate(category.id, {
            onSuccess: () => {
              setConfirm(null);
              onDeleted();
            },
          })
        }
      />
    </section>
  );
}
