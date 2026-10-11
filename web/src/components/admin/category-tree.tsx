"use client";

import { useState } from "react";

import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/cn";
import { formatNumber } from "@/lib/format";
import type { Category } from "@/lib/api/catalog";

export interface TreeNode {
  category: Category;
  children: TreeNode[];
}

/**
 * درخت دسته‌بندی، با تعداد سطح نامحدود.
 *
 * تورفتگی با `padding-inline-start` است، نه `margin-left`: در چیدمان
 * راست‌به‌چپ، سمت «شروع» راست است و margin-left تورفتگی را به سمت
 * اشتباه می‌برد.
 *
 * @see docs/SPEC.md بخش ۳
 */
export function CategoryTree({
  nodes,
  selectedId,
  canEdit,
  onSelect,
  onAddChild,
  onEdit,
}: {
  nodes: TreeNode[];
  selectedId: number | null;
  canEdit: boolean;
  onSelect: (id: number) => void;
  onAddChild: (parentId: number) => void;
  onEdit: (id: number) => void;
}) {
  if (nodes.length === 0) {
    return (
      <div className="plain-surface text-ink-muted rounded-2xl p-6 text-center text-sm">
        هنوز دسته‌ای ساخته نشده است.
      </div>
    );
  }

  return (
    <div className="plain-surface overflow-hidden rounded-2xl">
      <ul role="tree" className="divide-line divide-y">
        {nodes.map((node) => (
          <TreeBranch
            key={node.category.id}
            node={node}
            depth={0}
            selectedId={selectedId}
            canEdit={canEdit}
            onSelect={onSelect}
            onAddChild={onAddChild}
            onEdit={onEdit}
          />
        ))}
      </ul>
    </div>
  );
}

function TreeBranch({
  node,
  depth,
  selectedId,
  canEdit,
  onSelect,
  onAddChild,
  onEdit,
}: {
  node: TreeNode;
  depth: number;
  selectedId: number | null;
  canEdit: boolean;
  onSelect: (id: number) => void;
  onAddChild: (parentId: number) => void;
  onEdit: (id: number) => void;
}) {
  const [open, setOpen] = useState(depth < 1);

  const { category, children } = node;
  const hasChildren = children.length > 0;
  const selected = selectedId === category.id;

  return (
    <li
      role="treeitem"
      aria-expanded={hasChildren ? open : undefined}
      // نقش treeitem بدون aria-selected برای صفحه‌خوان ناقص است.
      aria-selected={selected}
    >
      <div
        className={cn(
          "group flex items-center gap-1 py-1.5 pe-2",
          selected && "bg-brand-50 dark:bg-brand-900/40",
        )}
        // تورفتگی از سمت شروع خط، که در راست‌به‌چپ راست است.
        style={{ paddingInlineStart: `${depth * 1.25 + 0.5}rem` }}
      >
        {hasChildren ? (
          <button
            type="button"
            onClick={() => setOpen((value) => !value)}
            aria-label={open ? "بستن زیرمجموعه‌ها" : "نمایش زیرمجموعه‌ها"}
            className="hover:bg-page-tint text-ink-muted flex size-6 shrink-0 items-center justify-center rounded-lg text-xs"
          >
            {/* در راست‌به‌چپ، پیکان بسته به سمت چپ اشاره می‌کند. */}
            {open ? "▾" : "◂"}
          </button>
        ) : (
          <span aria-hidden className="size-6 shrink-0" />
        )}

        <button
          type="button"
          onClick={() => onSelect(category.id)}
          className="min-w-0 flex-1 truncate rounded-lg px-2 py-1 text-start text-sm hover:underline"
          title={category.name}
        >
          {category.name}
        </button>

        {category.is_active ? null : <Badge tone="neutral">غیرفعال</Badge>}

        {category.products_count !== undefined && category.products_count > 0 && (
          <Badge tone="brand">{formatNumber(category.products_count)} کالا</Badge>
        )}

        {canEdit && (
          <span className="flex gap-1 opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
            <Button variant="ghost" size="sm" onClick={() => onEdit(category.id)}>
              ویرایش
            </Button>
            <Button variant="ghost" size="sm" onClick={() => onAddChild(category.id)}>
              + زیرمجموعه
            </Button>
          </span>
        )}
      </div>

      {hasChildren && open && (
        <ul role="group" className="divide-line border-line divide-y border-t">
          {children.map((child) => (
            <TreeBranch
              key={child.category.id}
              node={child}
              depth={depth + 1}
              selectedId={selectedId}
              canEdit={canEdit}
              onSelect={onSelect}
              onAddChild={onAddChild}
              onEdit={onEdit}
            />
          ))}
        </ul>
      )}
    </li>
  );
}
