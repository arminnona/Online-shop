"use client";

import { useState } from "react";

import { IconPin } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { AddressForm } from "@/components/shop/address-form";
import { useAddresses, useDeleteAddress, type AccountAddress } from "@/lib/api/account";
import { errorMessage } from "@/lib/api/errors";

/**
 * آدرس‌های مشتری.
 *
 * **سه فیلد اجباری**: استان، شهر و نشانی. کد پستی و تلفن اختیاری‌اند —
 * بسته‌ای که استان و شهر و نشانی دارد می‌رسد، و اجباری کردن کد پستی
 * فقط باعث می‌شود مشتری عدد الکی بنویسد (تصمیم ۶۲).
 *
 * حذف آدرس سفارش‌های گذشته را عوض نمی‌کند: آدرس در خود سفارش کپی شده
 * است.
 *
 * @see docs/SPEC.md بخش ۱۸ — docs/DECISIONS.md تصمیم ۶۲
 */
export default function AddressesPage() {
  const addresses = useAddresses();
  const remove = useDeleteAddress();
  const [removeTarget, setRemoveTarget] = useState<AccountAddress | null>(null);

  const [editing, setEditing] = useState<AccountAddress | null | undefined>(undefined);

  if (addresses.isLoading) {
    return (
      <div className="grid gap-3 sm:grid-cols-2" aria-hidden>
        {Array.from({ length: 2 }, (_, index) => (
          <div key={index} className="skeleton h-40 rounded-3xl" />
        ))}
      </div>
    );
  }

  const rows = addresses.data ?? [];

  return (
    <div className="space-y-4">
      <header className="flex items-center gap-3">
        <h2 className="flex-1 font-bold">آدرس‌ها</h2>
        <Button size="sm" onClick={() => setEditing(null)}>
          آدرس تازه
        </Button>
      </header>

      {addresses.isError && <Alert tone="error">{errorMessage(addresses.error)}</Alert>}

      {rows.length === 0 ? (
        <div className="glass-card flex flex-col items-center gap-3 rounded-4xl px-6 py-12 text-center">
          <span className="bg-page-tint text-ink-muted/60 grid size-16 place-items-center rounded-full">
            <IconPin className="size-7" />
          </span>
          <p className="text-ink-muted text-sm">
            آدرسی ثبت نکرده‌اید. برای ثبت سفارش به یک آدرس تحویل نیاز دارید.
          </p>
          <Button className="rounded-2xl" onClick={() => setEditing(null)}>
            افزودن آدرس
          </Button>
        </div>
      ) : (
        <ul className="grid gap-3 sm:grid-cols-2">
          {rows.map((address) => (
            <li
              key={address.id}
              className="glass-card space-y-2 rounded-3xl p-4"
              // آدرس پیش‌فرض خط رنگی می‌گیرد: در فهرستی از چند کارت
              // یکسان، نشان متنی تنها به چشم نمی‌آید.
              style={
                address.is_default
                  ? {
                      borderInlineStartWidth: "3px",
                      borderInlineStartColor: "var(--brand)",
                    }
                  : undefined
              }
            >
              <div className="flex items-center gap-2">
                <IconPin className="text-ink-muted size-4 shrink-0" />
                <span className="font-medium">
                  {address.province} — {address.city}
                </span>
                {address.is_default && <Badge tone="brand">پیش‌فرض</Badge>}
              </div>

              <p className="text-ink-muted text-sm leading-6">{address.address}</p>

              <div className="text-ink-muted flex flex-wrap gap-x-4 text-xs">
                {address.postal_code !== null && (
                  <span dir="ltr" data-numeric>
                    کد پستی {address.postal_code}
                  </span>
                )}
                {address.phone !== null && (
                  <span dir="ltr" data-numeric>
                    {address.phone}
                  </span>
                )}
              </div>

              <div className="flex gap-1 pt-1">
                <Button variant="ghost" size="sm" onClick={() => setEditing(address)}>
                  ویرایش
                </Button>

                <Button
                  variant="danger"
                  size="sm"
                  loading={remove.isPending && remove.variables === address.id}
                  onClick={() => setRemoveTarget(address)}
                >
                  حذف
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}

      <ConfirmDialog
        open={removeTarget !== null}
        title="حذف آدرس"
        description={`آدرس ${removeTarget?.city ?? ""} حذف شود؟`}
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setRemoveTarget(null)}
        onConfirm={() => {
          if (removeTarget === null) return;
          remove.mutate(removeTarget.id, { onSuccess: () => setRemoveTarget(null) });
        }}
      />

      {editing !== undefined && (
        <AddressForm address={editing} onClose={() => setEditing(undefined)} />
      )}
    </div>
  );
}
