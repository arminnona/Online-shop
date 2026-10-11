"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useState } from "react";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { MediaManager } from "@/components/admin/media-manager";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Modal } from "@/components/ui/modal";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useUploadMediaTo } from "@/lib/api/media";
import { useDeleteCategory, useSaveCategory, type Category } from "@/lib/api/catalog";

/**
 * ساخت و ویرایش یک دسته.
 *
 * @see docs/SPEC.md بخش ۳
 */

const schema = z.object({
  name: z.string().trim().min(1, "نام دسته را وارد کنید."),
  parent_id: z.string(),
  slug: z.string().trim(),
  description: z.string().trim(),
  sort: z.coerce.number().int().min(0, "ترتیب نمی‌تواند منفی باشد."),
  is_active: z.boolean(),
});

type FormValues = z.input<typeof schema>;

export function CategoryForm({
  categoryId,
  defaultParentId,
  categories,
  onClose,
  onSaved,
}: {
  categoryId: number | null;
  defaultParentId: number | null;
  categories: Category[];
  onClose: () => void;
  onSaved: (category: Category) => void;
}) {
  const existing = categories.find((row) => row.id === categoryId) ?? null;

  const save = useSaveCategory(categoryId);
  const remove = useDeleteCategory();
  const [confirmRemove, setConfirmRemove] = useState(false);

  // تصویر دسته تازه تا لحظه ذخیره در مرورگر می‌ماند؛ دلیلش در
  // `MediaManager` نوشته شده.
  const [draft, setDraft] = useState<File[]>([]);
  const uploadDraft = useUploadMediaTo("category");

  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: {
      name: existing?.name ?? "",
      parent_id: String(existing?.parent_id ?? defaultParentId ?? ""),
      slug: existing?.slug ?? "",
      description: existing?.description ?? "",
      sort: existing?.sort ?? 0,
      is_active: existing?.is_active ?? true,
    },
  });

  /**
   * دسته‌هایی که می‌توانند والد این دسته باشند.
   *
   * خودش و زیرمجموعه‌هایش حذف می‌شوند: بردن دسته زیر زیرمجموعه خودش آن
   * شاخه را از درخت جدا می‌کند. سرور هم همین را رد می‌کند، ولی بهتر است
   * گزینه‌ای که قطعاً خطا می‌دهد در فهرست نیاید.
   */
  const parentOptions = categories.filter((row) => {
    if (categoryId === null) return true;
    if (row.id === categoryId) return false;

    let current: Category | undefined = row;

    while (current !== undefined) {
      if (current.parent_id === categoryId) return false;
      current = categories.find((item) => item.id === current?.parent_id);
    }

    return true;
  });

  return (
    <Modal
      open
      title={existing === null ? "دسته تازه" : `ویرایش «${existing.name}»`}
      onClose={onClose}
      footer={
        <>
          {existing !== null && (
            <Button
              variant="danger"
              loading={remove.isPending}
              onClick={() => setConfirmRemove(true)}
            >
              حذف
            </Button>
          )}

          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>

          <Button
            form="category-form"
            type="submit"
            loading={save.isPending || uploadDraft.isPending}
          >
            ذخیره
          </Button>
        </>
      }
    >
      {save.isError && (
        <Alert tone="error" className="mb-4">
          {errorMessage(save.error)}
        </Alert>
      )}

      <ConfirmDialog
        open={confirmRemove && existing !== null}
        title="حذف دسته"
        description={`دسته «${existing?.name ?? ""}» حذف شود؟`}
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setConfirmRemove(false)}
        onConfirm={() => {
          if (existing === null) return;
          remove.mutate(existing.id, { onSuccess: onClose });
        }}
      />

      {uploadDraft.isError && (
        <Alert tone="error" className="mb-4">
          دسته ذخیره شد ولی تصویر فرستاده نشد: {errorMessage(uploadDraft.error)}
        </Alert>
      )}

      <form
        id="category-form"
        className="space-y-4"
        noValidate
        onSubmit={form.handleSubmit((values) => {
          save.mutate(
            {
              name: values.name,
              parent_id: values.parent_id === "" ? null : Number(values.parent_id),
              // نامک خالی یعنی «از روی نام بساز».
              slug: values.slug === "" ? undefined : values.slug,
              description: values.description === "" ? null : values.description,
              sort: Number(values.sort),
              is_active: values.is_active,
            },
            {
              onSuccess: async (data) => {
                if (categoryId === null && draft.length > 0) {
                  try {
                    await uploadDraft.mutateAsync({
                      itemId: data.category.id,
                      files: draft,
                    });
                  } catch {
                    return;
                  }
                }

                onSaved(data.category);
              },
            },
          );
        })}
      >
        <Field
          label="نام دسته"
          required
          error={form.formState.errors.name?.message ?? fieldError(save.error, "name")}
        >
          {(props) => (
            <input
              {...props}
              {...form.register("name")}
              className={inputClass}
              autoFocus
            />
          )}
        </Field>

        <Field
          label="دسته والد"
          hint="خالی بگذارید تا دسته اصلی باشد."
          error={fieldError(save.error, "parent_id")}
        >
          {(props) => (
            <select {...props} {...form.register("parent_id")} className={inputClass}>
              <option value="">— دسته اصلی —</option>
              {parentOptions.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.name}
                </option>
              ))}
            </select>
          )}
        </Field>

        <Field
          label="نامک (slug)"
          hint="خالی بگذارید تا از روی نام ساخته شود. نامک فارسی در آدرس مشکلی ندارد."
          error={fieldError(save.error, "slug")}
        >
          {(props) => (
            <input
              {...props}
              {...form.register("slug")}
              className={inputClass}
              dir="auto"
            />
          )}
        </Field>

        <Field label="توضیح" error={fieldError(save.error, "description")}>
          {(props) => (
            <textarea
              {...props}
              {...form.register("description")}
              rows={3}
              className={inputClass}
            />
          )}
        </Field>

        <div className="grid gap-4 sm:grid-cols-2">
          <Field
            label="ترتیب نمایش"
            hint="عدد کوچک‌تر بالاتر می‌آید."
            error={form.formState.errors.sort?.message ?? fieldError(save.error, "sort")}
          >
            {(props) => (
              <input
                {...props}
                {...form.register("sort")}
                type="number"
                min={0}
                className={inputClass}
                dir="ltr"
              />
            )}
          </Field>

          <label className="flex items-end gap-2 pb-2 text-sm">
            <input
              type="checkbox"
              {...form.register("is_active")}
              className="border-line size-4 rounded"
            />
            فعال
          </label>
        </div>

        {/* تصویر دسته — بنر فهرست در فروشگاه. */}
        <MediaManager
          type="category"
          itemId={categoryId}
          draft={draft}
          onDraftChange={setDraft}
          title="تصویر دسته"
        />
      </form>
    </Modal>
  );
}
