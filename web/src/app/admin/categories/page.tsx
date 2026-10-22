"use client";

import { useMemo, useState } from "react";

import { AttributePanel } from "@/components/admin/attribute-panel";
import { BrandsPanel } from "@/components/admin/brands-panel";
import { CategoryChildren } from "@/components/admin/category-products";
import { CategorySummary } from "@/components/admin/category-summary";
import { CategoryForm } from "@/components/admin/category-form";
import { CategoryTree, type TreeNode } from "@/components/admin/category-tree";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useCategories, type Category } from "@/lib/api/catalog";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";

/**
 * درخت دسته‌بندی و مشخصه‌های هر دسته، و برندها.
 *
 * درخت و جزئیات کنار هم‌اند: ادمین مشخصه‌ها را در بافتِ جای دسته در
 * درخت می‌بیند، و ارث‌بری از دسته والد همان‌جا معنا پیدا می‌کند.
 *
 * برندها زبانهٔ کناری همین صفحه‌اند، نه بخشی زیر دسته‌ها: هر دو «چیدن
 * کالاها» هستند ولی با هم قاطی نمی‌شوند، و هر زبانه همان چیدمان «فهرست
 * کنار جزئیات» را دارد.
 *
 * @see docs/SPEC.md بخش ۳
 */
export default function CategoriesPage() {
  const { can } = useAuth();
  const categories = useCategories();

  const [tab, setTab] = useState<"categories" | "brands">("categories");
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [editing, setEditing] = useState<{
    id: number | null;
    parentId: number | null;
  } | null>(null);

  const tree = useMemo(() => buildTree(categories.data ?? []), [categories.data]);

  const selected = (categories.data ?? []).find((row) => row.id === selectedId) ?? null;
  const canEdit = can("catalog.edit");

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-ink text-[1.7rem] leading-tight font-bold tracking-[-0.022em] text-balance">
            دسته‌ها و مشخصات
          </h1>
          <p className="text-ink-muted mt-1 text-sm">
            {tab === "categories"
              ? "دسته‌ها درختی‌اند و زیرمجموعه‌ها مشخصه‌های دسته والد را به ارث می‌برند."
              : "هر کالا یک برند دارد؛ برندها در فیلتر و صفحهٔ برند فروشگاه دیده می‌شوند."}
          </p>
        </div>

        {canEdit && tab === "categories" && (
          <Button onClick={() => setEditing({ id: null, parentId: null })}>
            دسته اصلی تازه
          </Button>
        )}
      </header>

      <div
        role="tablist"
        aria-label="بخش"
        className="bg-page-tint ring-line/60 inline-flex rounded-2xl p-1 ring-1"
      >
        {(
          [
            ["categories", "دسته‌ها و مشخصات"],
            ["brands", "برندها"],
          ] as const
        ).map(([value, label]) => (
          <button
            key={value}
            type="button"
            role="tab"
            aria-selected={tab === value}
            onClick={() => setTab(value)}
            className={cn(
              "rounded-xl px-4 py-2 text-sm font-semibold transition",
              tab === value
                ? "bg-surface text-ink shadow-sm"
                : "text-ink-muted hover:text-ink",
            )}
          >
            {label}
          </button>
        ))}
      </div>

      {tab === "brands" ? (
        <BrandsPanel canEdit={canEdit} />
      ) : categories.isError ? (
        <Alert tone="error">{errorMessage(categories.error)}</Alert>
      ) : categories.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
          <CategoryTree
            nodes={tree}
            selectedId={selectedId}
            canEdit={canEdit}
            onSelect={setSelectedId}
            onAddChild={(parentId) => setEditing({ id: null, parentId })}
            onEdit={(id) => {
              const row = (categories.data ?? []).find((item) => item.id === id);
              setEditing({ id, parentId: row?.parent_id ?? null });
            }}
          />

          <div className="min-w-0 space-y-6">
            {selected === null ? (
              <Alert tone="info">
                یک دسته را از درخت انتخاب کنید تا مشخصه‌هایش را ببینید.
              </Alert>
            ) : (
              <>
                <CategorySummary
                  category={selected}
                  all={categories.data ?? []}
                  canEdit={canEdit}
                  onSelect={setSelectedId}
                  onEdit={() =>
                    setEditing({ id: selected.id, parentId: selected.parent_id })
                  }
                  onAddChild={() => setEditing({ id: null, parentId: selected.id })}
                  onDeleted={() => setSelectedId(null)}
                />
                <AttributePanel category={selected} canEdit={canEdit} />
                <CategoryChildren
                  onSelect={setSelectedId}
                  items={(categories.data ?? []).filter(
                    (row) => row.parent_id === selected.id,
                  )}
                />
              </>
            )}
          </div>
        </div>
      )}

      {editing !== null && (
        <CategoryForm
          categoryId={editing.id}
          defaultParentId={editing.parentId}
          categories={categories.data ?? []}
          onClose={() => setEditing(null)}
          onSaved={(category) => {
            setEditing(null);
            setSelectedId(category.id);
          }}
        />
      )}
    </div>
  );
}

/**
 * فهرست تخت دسته‌ها را به درخت تبدیل می‌کند.
 *
 * سرور فهرست تخت می‌دهد (یک درخواست برای کل درخت) و ساختن درخت اینجا
 * ارزان‌تر از فرستادن ساختار تودرتو و بازکردن آن است.
 *
 * دسته‌ای که والدش در فهرست نیست (مثلاً فیلتر شده) به‌عنوان ریشه نشان
 * داده می‌شود، نه اینکه بی‌صدا حذف شود.
 */
function buildTree(rows: Category[]): TreeNode[] {
  const byId = new Map<number, TreeNode>();

  for (const row of rows) {
    byId.set(row.id, { category: row, children: [] });
  }

  const roots: TreeNode[] = [];

  for (const row of rows) {
    const node = byId.get(row.id);

    if (node === undefined) continue;

    const parent = row.parent_id === null ? undefined : byId.get(row.parent_id);

    if (parent === undefined) {
      roots.push(node);
    } else {
      parent.children.push(node);
    }
  }

  const sort = (nodes: TreeNode[]): TreeNode[] =>
    nodes
      .sort((a, b) => a.category.sort - b.category.sort || a.category.id - b.category.id)
      .map((node) => ({ ...node, children: sort(node.children) }));

  return sort(roots);
}
