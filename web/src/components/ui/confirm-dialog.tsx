"use client";

import type { ReactNode } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Modal } from "@/components/ui/modal";
import { errorMessage } from "@/lib/api/errors";

/**
 * تأیید پیش از کارهای برگشت‌ناپذیر (حذف، غیرفعال‌سازی، اعمال گروهی).
 *
 * خودش پنجره را نمی‌بندد: صاحبش پس از موفق شدن `onClose` را صدا می‌زند، و
 * اگر درخواست شکست خورد (`error`)، پنجره باز می‌ماند و پیام را نشان می‌دهد.
 */
export function ConfirmDialog({
  open,
  title,
  description,
  confirmLabel = "تأیید",
  danger = true,
  loading = false,
  error,
  onConfirm,
  onClose,
  children,
}: {
  open: boolean;
  title: string;
  description?: string;
  confirmLabel?: string;
  danger?: boolean;
  loading?: boolean;
  error?: unknown;
  onConfirm: () => void;
  onClose: () => void;
  children?: ReactNode;
}) {
  return (
    <Modal
      open={open}
      title={title}
      description={description}
      onClose={() => {
        if (!loading) onClose();
      }}
      footer={
        <>
          <Button variant="secondary" disabled={loading} onClick={onClose}>
            انصراف
          </Button>
          <Button
            variant={danger ? "danger" : "primary"}
            loading={loading}
            onClick={onConfirm}
          >
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="space-y-3">
        {children}
        {error !== undefined && error !== null && (
          <Alert tone="error">{errorMessage(error)}</Alert>
        )}
      </div>
    </Modal>
  );
}
