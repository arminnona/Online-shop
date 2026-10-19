"use client";

import { useState } from "react";

import { AttributeForm, type AttributeTemplate } from "@/components/admin/attribute-form";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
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
  const [removeId, setRemoveId] = useState<number | null>(null);

  const [editing, setEditing] = useState<{
    id: number | null;
    template?: AttributeTemplate;
  } | null>(null);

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

      <ConfirmDialog
        open={removeId !== null}
        title="حذف مشخصه"
        description="این مشخصه و مقدارهای ثبت‌شده‌اش برای کالاها حذف می‌شود."
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setRemoveId(null)}
        onConfirm={() => {
          if (removeId === null) return;
          remove.mutate(removeId, { onSuccess: () => setRemoveId(null) });
        }}
      />

      {attributes.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="mt-4 space-y-6">
          {(attributes.data?.own ?? []).length === 0 && (
            <EmptyAttributes
              canEdit={canEdit}
              hasInherited={(attributes.data?.inherited ?? []).length > 0}
              onPick={(template) => setEditing({ id: null, template })}
            />
          )}

          <AttributeList
            title="مشخصه‌های خود این دسته"
            rows={attributes.data?.own ?? []}
            emptyText="این دسته مشخصه‌ای تعریف نکرده است."
            canEdit={canEdit}
            onEdit={(id) => setEditing({ id })}
            onDelete={(id) => setRemoveId(id)}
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
          template={editing.template ?? null}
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

const TEMPLATES: AttributeTemplate[] = [
  { name: "برند", key: "brand", type: "text", is_filterable: true },
  {
    name: "ولتاژ",
    key: "voltage",
    type: "number",
    unit_label: "ولت",
    is_filterable: true,
  },
  { name: "وزن", key: "weight", type: "number", unit_label: "گرم" },
  { name: "ابعاد", key: "dimensions", type: "text" },
  {
    name: "جنس",
    key: "material",
    type: "select",
    options: ["پلاستیک", "فلز", "لاتکس", "پنبه"],
    is_filterable: true,
  },
  {
    name: "رنگ",
    key: "color",
    type: "select",
    options: ["سفید", "مشکی", "آبی"],
    is_filterable: true,
  },
  { name: "تاریخ انقضا", key: "expiry_date", type: "text" },
  { name: "استریل", key: "sterile", type: "boolean", is_filterable: true },
];

function EmptyAttributes({
  canEdit,
  hasInherited,
  onPick,
}: {
  canEdit: boolean;
  hasInherited: boolean;
  onPick: (template: AttributeTemplate) => void;
}) {
  return (
    <div className="border-line bg-page-tint/40 rounded-xl border border-dashed p-4">
      <p className="text-sm font-medium">
        این دسته هنوز مشخصه‌ای ندارد
        {hasInherited ? " (فقط مشخصه‌های ارثی را دارد)" : ""}.
      </p>
      <p className="text-ink-muted mt-1 text-xs leading-6">
        مشخصه‌ها فیلدهای اضافه فرم کالا هستند. «قابل فیلتر» یعنی مشتری می‌تواند در فروشگاه
        بر اساس آن جستجو کند؛ «اجباری» یعنی ثبت کالا بدون مقدار آن ممکن نیست.
      </p>

      {canEdit && (
        <>
          <p className="text-ink-muted mt-3 text-xs font-semibold">شروع سریع:</p>
          <div className="mt-2 flex flex-wrap gap-2">
            {TEMPLATES.map((template) => (
              <button
                key={template.key}
                type="button"
                onClick={() => onPick(template)}
                className="bg-surface border-line hover:bg-brand-50 dark:hover:bg-brand-900/40 rounded-full border px-3 py-1 text-xs"
              >
                + {template.name}
              </button>
            ))}
          </div>
        </>
      )}
    </div>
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
