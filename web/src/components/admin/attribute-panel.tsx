"use client";

import { useState } from "react";

import { AttributeForm } from "@/components/admin/attribute-form";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useCategoryAttributes,
  useDeleteAttribute,
  type AttributeDefinition,
  type Category,
} from "@/lib/api/catalog";

/**
 * مشخصه‌های یک دسته.
 *
 * مشخصه‌های به‌ارث‌رسیده از دسته‌های بالاتر جدا و با برچسب نشان داده
 * می‌شوند و از همین‌جا ویرایش نمی‌شوند: ویرایششان تعریف دسته والد را
 * برای همه زیرمجموعه‌ها عوض می‌کند، که معمولاً منظور ادمین نیست.
 *
 * @see docs/SPEC.md بخش ۳
 */
export function AttributePanel({
  category,
  canEdit,
}: {
  category: Category;
  canEdit: boolean;
}) {
  const attributes = useCategoryAttributes(category.id);
  const remove = useDeleteAttribute(category.id);

  const [editing, setEditing] = useState<{ id: number | null } | null>(null);

  return (
    <section className="plain-surface rounded-2xl p-5">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h2 className="text-brand font-semibold">مشخصه‌های «{category.name}»</h2>
          <p className="text-ink-muted mt-1 text-xs">
            زیرمجموعه‌های این دسته این مشخصه‌ها را به ارث می‌برند.
          </p>
        </div>

        {canEdit && (
          <Button size="sm" onClick={() => setEditing({ id: null })}>
            مشخصه تازه
          </Button>
        )}
      </header>

      {attributes.isError && (
        <Alert tone="error" className="mt-4">
          {errorMessage(attributes.error)}
        </Alert>
      )}

      {remove.isError && (
        <Alert tone="error" className="mt-4">
          {errorMessage(remove.error)}
        </Alert>
      )}

      {attributes.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="mt-4 space-y-6">
          <AttributeList
            title="مشخصه‌های خود این دسته"
            rows={attributes.data?.own ?? []}
            emptyText="این دسته مشخصه‌ای تعریف نکرده است."
            canEdit={canEdit}
            onEdit={(id) => setEditing({ id })}
            onDelete={(id) => remove.mutate(id)}
            deleting={remove.isPending}
          />

          <AttributeList
            title="به‌ارث‌رسیده از دسته‌های بالاتر"
            rows={(attributes.data?.inherited ?? []).filter(
              (row) => row.category_id !== category.id,
            )}
            emptyText="از دسته‌های بالاتر مشخصه‌ای نیامده است."
            canEdit={false}
            inherited
          />
        </div>
      )}

      {editing !== null && (
        <AttributeForm
          categoryId={category.id}
          attribute={
            editing.id === null
              ? null
              : ((attributes.data?.own ?? []).find((row) => row.id === editing.id) ??
                null)
          }
          onClose={() => setEditing(null)}
        />
      )}
    </section>
  );
}

function AttributeList({
  title,
  rows,
  emptyText,
  canEdit,
  inherited = false,
  onEdit,
  onDelete,
  deleting = false,
}: {
  title: string;
  rows: AttributeDefinition[];
  emptyText: string;
  canEdit: boolean;
  inherited?: boolean;
  onEdit?: (id: number) => void;
  onDelete?: (id: number) => void;
  deleting?: boolean;
}) {
  return (
    <div>
      <p className="text-ink-muted text-xs font-semibold">{title}</p>

      {rows.length === 0 ? (
        <p className="text-ink-muted mt-2 text-sm">{emptyText}</p>
      ) : (
        <ul className="divide-line mt-2 divide-y">
          {rows.map((row) => (
            <li key={row.id} className="flex flex-wrap items-center gap-2 py-2.5">
              <span className="min-w-0 flex-1">
                <span className="text-sm font-medium">{row.name}</span>
                <span className="text-ink-muted ms-2 text-xs" dir="ltr">
                  {row.key}
                </span>
              </span>

              <Badge>{row.type_label}</Badge>
              {row.is_required && <Badge tone="warning">اجباری</Badge>}
              {row.is_filterable && <Badge tone="brand">قابل فیلتر</Badge>}
              {inherited && <Badge tone="neutral">ارثی</Badge>}

              {row.options !== null && row.options.length > 0 && (
                <span className="text-ink-muted w-full text-xs" dir="auto">
                  گزینه‌ها: {row.options.join(" · ")}
                </span>
              )}

              {canEdit && (
                <span className="flex gap-1">
                  <Button variant="ghost" size="sm" onClick={() => onEdit?.(row.id)}>
                    ویرایش
                  </Button>
                  <Button
                    variant="ghost"
                    size="sm"
                    loading={deleting}
                    onClick={() => onDelete?.(row.id)}
                  >
                    حذف
                  </Button>
                </span>
              )}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
