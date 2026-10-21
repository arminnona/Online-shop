"use client";

import { useEffect, useId, useRef, useState } from "react";

import { Toggle } from "@/components/admin/settings/controls";
import { ImageCropper } from "@/components/admin/settings/image-cropper";
import {
  IconArrowLeft,
  IconBox,
  IconClose,
  IconGrid,
  IconHome,
  IconTag,
} from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import {
  useAdminBanners,
  useBannerLinkOptions,
  useDeleteBanner,
  useReorderBanners,
  useSaveBanner,
  useToggleBanner,
  type AdminBanner,
  type LinkOption,
} from "@/lib/api/banners";
import { errorMessage } from "@/lib/api/errors";
import type { BannerKind } from "@/lib/banner-size";
import { useFileUrl } from "@/lib/use-file-url";
import { cn } from "@/lib/cn";
import { toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * مدیریت بنرهای صفحهٔ اصلی.
 *
 * هر بنر یک کارت است با پیش‌نمایش دسکتاپ و گوشی کنار هم، کلید
 * روشن/خاموش، و دکمه‌های ویرایش و حذف. ترتیب با کشیدن کارت‌ها عوض
 * می‌شود (و برای کسی که نمی‌کشد، با دو فلش). هر تغییر همان لحظه ذخیره
 * می‌شود و به دکمهٔ «ذخیره»ی پایین صفحه ربطی ندارد — تصویر را نمی‌شود
 * در یک فرم نگه داشت تا بعداً فرستاد.
 */
export function BannerManager() {
  const banners = useAdminBanners();
  const reorder = useReorderBanners();
  const toggle = useToggleBanner();
  const remove = useDeleteBanner();

  const [editing, setEditing] = useState<AdminBanner | "new" | null>(null);
  const [deleting, setDeleting] = useState<AdminBanner | null>(null);
  const [dragId, setDragId] = useState<number | null>(null);
  const [overId, setOverId] = useState<number | null>(null);

  const list = banners.data ?? [];

  const move = (from: number, to: number) => {
    if (to < 0 || to >= list.length || from === to) return;
    const ids = list.map((one) => one.id);
    const [moved] = ids.splice(from, 1);
    ids.splice(to, 0, moved!);
    reorder.mutate(ids);
  };

  return (
    <div className="space-y-4">
      <div className="admin-card flex flex-wrap items-center gap-3 p-4">
        <div className="min-w-0 flex-1">
          <h2 className="font-bold">بنرهای صفحهٔ اصلی</h2>
          <p className="text-ink-muted mt-0.5 text-xs leading-5">
            چند اسلاید که بالای صفحهٔ اصلی می‌چرخند. هر بنر یک تصویر دسکتاپ، یک تصویر
            اختیاری برای گوشی و یک لینک دارد. تا بنر فعالی نباشد، تصویر پیش‌فرض نشان داده
            می‌شود.
          </p>
        </div>
        <Button onClick={() => setEditing("new")}>+ افزودن بنر</Button>
      </div>

      {(reorder.isError || toggle.isError || remove.isError) && (
        <Alert tone="error">
          {errorMessage(reorder.error ?? toggle.error ?? remove.error)}
        </Alert>
      )}

      {banners.isLoading ? (
        <div className="space-y-3" aria-hidden>
          {[0, 1].map((key) => (
            <div key={key} className="skeleton h-40 rounded-4xl" />
          ))}
        </div>
      ) : banners.isError ? (
        <Alert tone="error">{errorMessage(banners.error)}</Alert>
      ) : list.length === 0 ? (
        <EmptyState onAdd={() => setEditing("new")} />
      ) : (
        <ul className="space-y-3">
          {list.map((banner, index) => (
            <li
              key={banner.id}
              draggable
              onDragStart={(event) => {
                // Firefox بدون setData کشیدن را شروع نمی‌کند.
                event.dataTransfer.setData("text/plain", String(banner.id));
                event.dataTransfer.effectAllowed = "move";
                setDragId(banner.id);
              }}
              onDragOver={(event) => {
                if (dragId === null) return;
                event.preventDefault();
                setOverId(banner.id);
              }}
              onDragLeave={() =>
                setOverId((current) => (current === banner.id ? null : current))
              }
              onDrop={(event) => {
                event.preventDefault();
                const from = list.findIndex((one) => one.id === dragId);
                setDragId(null);
                setOverId(null);
                if (from !== -1) move(from, index);
              }}
              onDragEnd={() => {
                setDragId(null);
                setOverId(null);
              }}
              className={cn(
                "drop-in transition duration-(--motion-hover)",
                dragId === banner.id && "scale-[0.98] opacity-50",
                overId === banner.id &&
                  dragId !== banner.id &&
                  "ring-brand rounded-4xl ring-2",
              )}
            >
              <BannerCard
                banner={banner}
                index={index}
                count={list.length}
                onEdit={() => setEditing(banner)}
                onDelete={() => setDeleting(banner)}
                onToggle={() => toggle.mutate(banner)}
                onMove={(direction) => move(index, index + direction)}
                busy={
                  (toggle.isPending && toggle.variables?.id === banner.id) ||
                  (remove.isPending && remove.variables === banner.id)
                }
              />
            </li>
          ))}
        </ul>
      )}

      {editing !== null && (
        <BannerEditor
          banner={editing === "new" ? null : editing}
          onClose={() => setEditing(null)}
        />
      )}

      <ConfirmDialog
        open={deleting !== null}
        title="حذف بنر"
        description="بنر و هر دو تصویرش برای همیشه حذف می‌شوند."
        confirmLabel="حذف"
        loading={remove.isPending}
        error={remove.error}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
      />
    </div>
  );
}

/* ─── کارت بنر ───────────────────────────────────────────────────── */

function BannerCard({
  banner,
  index,
  count,
  onEdit,
  onDelete,
  onToggle,
  onMove,
  busy,
}: {
  banner: AdminBanner;
  index: number;
  count: number;
  onEdit: () => void;
  onDelete: () => void;
  onToggle: () => void;
  onMove: (direction: 1 | -1) => void;
  busy: boolean;
}) {
  return (
    <article
      className={cn(
        "admin-card group flex flex-col gap-4 p-3 transition duration-(--motion-hover) sm:flex-row sm:items-center sm:p-4",
        !banner.is_active && "opacity-60",
        busy && "animate-pulse",
      )}
    >
      <div className="flex items-center gap-3">
        <span
          aria-hidden
          title="برای جابه‌جایی بکشید"
          className="text-ink-muted hidden cursor-grab text-lg leading-none select-none active:cursor-grabbing sm:block"
        >
          ⋮⋮
        </span>

        <div className="flex items-end gap-2">
          <DeviceFrame kind="desktop" url={banner.desktop.url} />
          <DeviceFrame kind="mobile" url={(banner.mobile ?? banner.desktop).url} />
        </div>
      </div>

      <div className="min-w-0 flex-1 space-y-1.5">
        <p className="flex items-center gap-2">
          <span className="bg-page-tint text-ink-muted grid size-6 place-items-center rounded-lg text-xs font-bold">
            {toPersianDigits(index + 1)}
          </span>
          <span className="truncate font-bold">{banner.title ?? "بنر بی‌عنوان"}</span>
        </p>

        {banner.link !== null && banner.link !== "" ? (
          <p
            dir="ltr"
            className="bg-brand-tint text-brand-fg inline-block max-w-full truncate rounded-lg px-2 py-0.5 text-xs"
          >
            {banner.link}
          </p>
        ) : (
          <p className="text-ink-muted text-xs">بدون لینک</p>
        )}

        {banner.mobile === null && (
          <p className="text-[11px] text-amber-600 dark:text-amber-400">
            تصویر گوشی ندارد؛ روی گوشی همان تصویر دسکتاپ بریده می‌شود.
          </p>
        )}
      </div>

      <div className="flex items-center gap-1.5 self-end sm:self-center">
        <div className="flex flex-col">
          <button
            type="button"
            aria-label="بالاتر"
            disabled={index === 0}
            onClick={() => onMove(-1)}
            className="text-ink-muted hover:bg-page-tint hover:text-ink grid size-7 place-items-center rounded-lg transition disabled:opacity-30"
          >
            ▲
          </button>
          <button
            type="button"
            aria-label="پایین‌تر"
            disabled={index === count - 1}
            onClick={() => onMove(1)}
            className="text-ink-muted hover:bg-page-tint hover:text-ink grid size-7 place-items-center rounded-lg transition disabled:opacity-30"
          >
            ▼
          </button>
        </div>

        <span className="flex flex-col items-center gap-1 px-2">
          <Toggle
            checked={banner.is_active}
            onChange={onToggle}
            label={banner.is_active ? "خاموش کردن بنر" : "روشن کردن بنر"}
          />
          <span className="text-ink-muted text-[10px]">
            {banner.is_active ? "نمایش" : "خاموش"}
          </span>
        </span>

        <Button variant="secondary" size="sm" onClick={onEdit}>
          ویرایش
        </Button>
        <Button variant="ghost" size="sm" onClick={onDelete} className="text-red-600">
          حذف
        </Button>
      </div>
    </article>
  );
}

/** قاب کوچک دسکتاپ یا گوشی با تصویر داخلش. */
function DeviceFrame({
  kind,
  url,
  large = false,
}: {
  kind: "desktop" | "mobile";
  url: string | null;
  large?: boolean;
}) {
  const desktop = kind === "desktop";

  return (
    <div
      className={cn(
        "bg-ink/85 shrink-0 shadow-md",
        desktop ? "rounded-xl p-1 pb-2.5" : "rounded-2xl p-1",
        desktop ? (large ? "w-full" : "w-40 sm:w-48") : large ? "w-32" : "w-16 sm:w-20",
      )}
    >
      <div
        className={cn(
          "bg-page-tint overflow-hidden",
          desktop ? "aspect-[4/1] rounded-lg" : "aspect-[1/2] rounded-xl",
        )}
      >
        {url !== null ? (
          <div className={cn("bg-page", !desktop && "pt-3")}>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={url}
              alt=""
              className={cn(
                "w-full object-cover",
                desktop ? "aspect-[4/1]" : "aspect-[2/1]",
              )}
            />
          </div>
        ) : (
          <div className="text-ink-muted grid size-full place-items-center text-[10px]">
            بدون تصویر
          </div>
        )}
      </div>
    </div>
  );
}

function EmptyState({ onAdd }: { onAdd: () => void }) {
  return (
    <div className="admin-card drop-in flex flex-col items-center gap-4 px-6 py-10 text-center">
      <div className="flex items-end gap-3 opacity-80">
        <DeviceFrame kind="desktop" url="/banners/hero-sm.webp" />
        <DeviceFrame kind="mobile" url="/banners/hero-sm.webp" />
      </div>
      <div>
        <p className="font-bold">هنوز بنری نساخته‌اید</p>
        <p className="text-ink-muted mt-1 text-sm">
          فعلاً همین تصویر پیش‌فرض بالای صفحهٔ اصلی نشان داده می‌شود.
        </p>
      </div>
      <Button onClick={onAdd}>+ ساختن اولین بنر</Button>
    </div>
  );
}

/* ─── ویرایشگر ───────────────────────────────────────────────────── */

function BannerEditor({
  banner,
  onClose,
}: {
  banner: AdminBanner | null;
  onClose: () => void;
}) {
  const save = useSaveBanner();

  const [title, setTitle] = useState(banner?.title ?? "");
  const [link, setLink] = useState(banner?.link ?? "");
  const [active, setActive] = useState(banner?.is_active ?? true);
  const [desktop, setDesktop] = useState<File | null>(null);
  const [mobile, setMobile] = useState<File | null>(null);
  const [removeMobile, setRemoveMobile] = useState(false);
  // فایل اصلیِ پیش از برش، تا «برش دوباره» از تصویر کامل شروع کند.
  const [originals, setOriginals] = useState<Partial<Record<BannerKind, File>>>({});
  const [cropping, setCropping] = useState<{ kind: BannerKind; file: File } | null>(null);
  const [loadingCrop, setLoadingCrop] = useState(false);

  const startCrop = (kind: BannerKind, file: File) => {
    setOriginals((old) => ({ ...old, [kind]: file }));
    setCropping({ kind, file });
  };

  /** برش دوباره: از فایل اصلی اگر هست، وگرنه از تصویر فعلیِ روی سرور. */
  const recrop = async (kind: BannerKind) => {
    const original = originals[kind];
    if (original !== undefined) {
      setCropping({ kind, file: original });
      return;
    }

    const url = kind === "desktop" ? banner?.desktop.url : banner?.mobile?.url;
    if (url === undefined) return;

    setLoadingCrop(true);
    try {
      const blob = await (await fetch(url)).blob();
      setCropping({
        kind,
        file: new File([blob], `banner-${kind}`, { type: blob.type }),
      });
    } finally {
      setLoadingCrop(false);
    }
  };

  const desktopPreview = useFileUrl(desktop) ?? banner?.desktop.url ?? null;
  const mobileFile = useFileUrl(mobile);
  const mobilePreview =
    mobileFile ?? (removeMobile ? null : (banner?.mobile?.url ?? null));

  const linkInvalid =
    link.trim() !== "" && !/^(\/(?!\/)\S*|https?:\/\/\S+)$/.test(link.trim());
  const canSave = (banner !== null || desktop !== null) && !linkInvalid;

  return (
    <Modal
      open
      size="xl"
      title={banner === null ? "بنر تازه" : "ویرایش بنر"}
      description="هر تصویری بدهید، در ابزار برش به اندازهٔ ثابت بنر بریده می‌شود: دسکتاپ ۴ به ۱ و گوشی ۲ به ۱. با کشیدن جابه‌جایش کنید و با نوار زوم بزرگش کنید."
      onClose={onClose}
      footer={
        <div className="flex w-full flex-wrap items-center gap-3">
          <label className="flex items-center gap-2 text-sm">
            <Toggle checked={active} onChange={setActive} label="نمایش بنر" />
            {active ? "روی سایت نمایش داده شود" : "فعلاً خاموش"}
          </label>
          <span className="flex-1" />
          <Button variant="ghost" onClick={onClose}>
            انصراف
          </Button>
          <Button
            disabled={!canSave}
            loading={save.isPending}
            onClick={() =>
              save.mutate(
                {
                  id: banner?.id ?? null,
                  input: {
                    desktop,
                    mobile,
                    removeMobile: removeMobile && mobile === null,
                    title,
                    link,
                    isActive: active,
                  },
                },
                { onSuccess: onClose },
              )
            }
          >
            {banner === null ? "افزودن بنر" : "ذخیرهٔ تغییرات"}
          </Button>
        </div>
      }
    >
      <div className="space-y-5">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        <div className="grid gap-4 md:grid-cols-[1fr_11rem]">
          <ImageDrop
            label="تصویر دسکتاپ"
            hint="اندازهٔ ثابت ۲۴۰۰ در ۶۰۰ · بعد از انتخاب برش می‌خورد"
            required={banner === null}
            preview={desktopPreview}
            aspect="aspect-[4/1]"
            onPick={(file) => startCrop("desktop", file)}
            onRecrop={desktopPreview !== null ? () => void recrop("desktop") : undefined}
            recropping={loadingCrop}
          />

          <ImageDrop
            label="تصویر گوشی"
            hint="۱۲۰۰ در ۶۰۰ · اختیاری"
            preview={mobilePreview}
            aspect="aspect-[2/1]"
            onPick={(file) => startCrop("mobile", file)}
            onRecrop={mobilePreview !== null ? () => void recrop("mobile") : undefined}
            recropping={loadingCrop}
            onClear={
              mobilePreview !== null
                ? () => {
                    setMobile(null);
                    setRemoveMobile(true);
                  }
                : undefined
            }
          />
        </div>

        <div className="grid gap-4 md:grid-cols-2">
          <div className="space-y-1.5">
            <label className="block text-sm font-medium" htmlFor="banner-title">
              عنوان
            </label>
            <input
              id="banner-title"
              className={inputClass}
              placeholder="مثلاً «جشنواره پاییز»"
              maxLength={120}
              value={title}
              onChange={(event) => setTitle(event.target.value)}
            />
            <p className="text-ink-muted text-xs">
              برای شناختن بنر در همین فهرست، و متن جایگزین تصویر برای نابینایان.
            </p>
          </div>

          <LinkPicker value={link} onChange={setLink} invalid={linkInvalid} />
        </div>

        <div className="admin-card space-y-3 p-4">
          <p className="text-sm font-bold">پیش‌نمایش</p>
          <div className="flex items-end gap-4">
            <div className="min-w-0 flex-1">
              <DeviceFrame kind="desktop" url={desktopPreview} large />
            </div>
            <DeviceFrame kind="mobile" url={mobilePreview ?? desktopPreview} large />
          </div>
        </div>
      </div>

      {cropping !== null && (
        <ImageCropper
          file={cropping.file}
          kind={cropping.kind}
          onCancel={() => setCropping(null)}
          onDone={(cropped) => {
            if (cropping.kind === "desktop") {
              setDesktop(cropped);
            } else {
              setMobile(cropped);
              setRemoveMobile(false);
            }
            setCropping(null);
          }}
        />
      )}
    </Modal>
  );
}

function ImageDrop({
  label,
  hint,
  required = false,
  preview,
  aspect,
  onPick,
  onClear,
  onRecrop,
  recropping = false,
}: {
  label: string;
  hint: string;
  required?: boolean;
  preview: string | null;
  aspect: string;
  onPick: (file: File) => void;
  onClear?: () => void;
  /** باز کردن دوبارهٔ ابزار برش روی همین تصویر. */
  onRecrop?: () => void;
  recropping?: boolean;
}) {
  const input = useRef<HTMLInputElement>(null);
  const [over, setOver] = useState(false);

  return (
    <div className="space-y-1.5">
      <p className="flex items-center gap-1 text-sm font-medium">
        {label}
        {required && <span className="text-red-600">*</span>}
      </p>

      <div
        role="button"
        tabIndex={0}
        aria-label={`${label}: انتخاب یا رها کردن فایل`}
        onClick={() => input.current?.click()}
        onKeyDown={(event) => {
          if (event.key === "Enter" || event.key === " ") input.current?.click();
        }}
        onDragOver={(event) => {
          event.preventDefault();
          setOver(true);
        }}
        onDragLeave={() => setOver(false)}
        onDrop={(event) => {
          event.preventDefault();
          setOver(false);
          const file = event.dataTransfer.files[0];
          if (file !== undefined) onPick(file);
        }}
        className={cn(
          "group relative grid cursor-pointer place-items-center overflow-hidden rounded-2xl border-2 border-dashed transition duration-(--motion-hover)",
          aspect,
          over
            ? "border-brand bg-brand-tint scale-[1.01]"
            : "border-line hover:border-brand-line bg-page-tint/50",
        )}
      >
        {preview !== null ? (
          <>
            {/* eslint-disable-next-line @next/next/no-img-element */}
            <img
              src={preview}
              alt=""
              className="absolute inset-0 size-full object-cover"
            />
            <span className="relative rounded-xl bg-black/55 px-3 py-1.5 text-xs font-medium text-white opacity-0 backdrop-blur transition group-hover:opacity-100">
              تعویض تصویر
            </span>
          </>
        ) : (
          <span className="text-ink-muted flex flex-col items-center gap-1 p-3 text-center text-xs">
            <span className="text-2xl leading-none">⤒</span>
            کلیک کنید یا فایل را اینجا رها کنید
          </span>
        )}

        {onClear !== undefined && (
          <button
            type="button"
            aria-label={`حذف ${label}`}
            onClick={(event) => {
              event.stopPropagation();
              onClear();
            }}
            className="absolute end-2 top-2 grid size-7 place-items-center rounded-full bg-black/55 text-white backdrop-blur transition hover:bg-black/75"
          >
            <IconClose className="size-4" />
          </button>
        )}
      </div>

      <div className="flex items-center justify-between gap-2">
        <p className="text-ink-muted text-[11px]">{hint}</p>
        {onRecrop !== undefined && (
          <button
            type="button"
            disabled={recropping}
            onClick={onRecrop}
            className="text-brand-fg hover:bg-brand-tint shrink-0 rounded-lg px-2 py-1 text-[11px] font-bold transition disabled:opacity-50"
          >
            {recropping ? "…" : "✂ برش و جابه‌جایی"}
          </button>
        )}
      </div>

      <input
        ref={input}
        type="file"
        accept="image/png,image/jpeg,image/webp"
        className="sr-only"
        tabIndex={-1}
        onChange={(event) => {
          const file = event.target.files?.[0];
          if (file !== undefined) onPick(file);
          event.target.value = "";
        }}
      />
    </div>
  );
}

/* ─── انتخاب لینک ────────────────────────────────────────────────── */

const GROUPS: Record<LinkOption["group"], { label: string; icon: typeof IconHome }> = {
  page: { label: "صفحه‌ها", icon: IconHome },
  category: { label: "دسته‌ها", icon: IconGrid },
  product: { label: "کالاها", icon: IconBox },
  package: { label: "پکیج‌ها", icon: IconTag },
};

/**
 * کادر لینک با پیشنهاد.
 *
 * با تایپ، صفحه‌های ثابت، دسته‌ها، کالاها و پکیج‌هایی که نامشان جور است
 * زیر کادر می‌آیند؛ انتخاب هر کدام نشانی‌اش را می‌نویسد. نشانی دلخواه
 * (مثلاً سایت دیگر) را هم می‌شود مستقیم نوشت.
 */
function LinkPicker({
  value,
  onChange,
  invalid,
}: {
  value: string;
  onChange: (value: string) => void;
  invalid: boolean;
}) {
  const id = useId();
  const [open, setOpen] = useState(false);
  const [query, setQuery] = useState("");
  const term = useDebouncedValue(query, 250);
  const options = useBannerLinkOptions(term);
  const box = useRef<HTMLDivElement>(null);

  useEffect(() => {
    if (!open) return;

    const close = (event: MouseEvent) => {
      if (box.current !== null && !box.current.contains(event.target as Node))
        setOpen(false);
    };

    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);

  const list = options.data ?? [];
  const grouped = (Object.keys(GROUPS) as LinkOption["group"][])
    .map((group) => ({ group, items: list.filter((one) => one.group === group) }))
    .filter((one) => one.items.length > 0);

  return (
    <div ref={box} className="relative space-y-1.5">
      <label className="block text-sm font-medium" htmlFor={id}>
        لینک
      </label>

      <input
        id={id}
        role="combobox"
        aria-expanded={open}
        aria-controls={`${id}-list`}
        aria-invalid={invalid && !open}
        autoComplete="off"
        className={cn(inputClass, invalid && !open && "border-red-500")}
        placeholder="نام صفحه، دسته یا کالا را بنویسید…"
        value={open ? query || value : value}
        onFocus={() => {
          setQuery("");
          setOpen(true);
        }}
        onChange={(event) => {
          const next = event.target.value;
          setQuery(next);
          // متنِ جستجو («ویلچر») لینک نیست؛ فقط نشانی واقعی یا خالی کردن
          // کادر، خودِ لینک را عوض می‌کند. بقیه فقط پیشنهادها را فیلتر می‌کنند.
          if (next.trim() === "" || /^(\/|https?:)/.test(next.trim())) onChange(next);
          setOpen(true);
        }}
      />

      {invalid && !open ? (
        <p className="text-xs text-red-600">
          لینک باید با «/» شروع شود یا یک نشانی کامل http باشد.
        </p>
      ) : (
        <p className="text-ink-muted text-xs">
          از پیشنهادها انتخاب کنید یا نشانی دلخواه بنویسید. خالی یعنی بنر لینک ندارد.
        </p>
      )}

      {open && (
        <div
          id={`${id}-list`}
          role="listbox"
          className="drop-in bg-surface ring-line absolute inset-x-0 top-[4.75rem] z-20 max-h-72 overflow-y-auto rounded-2xl p-1.5 shadow-xl ring-1"
        >
          {options.isLoading ? (
            <p className="text-ink-muted p-3 text-xs">در حال جستجو…</p>
          ) : grouped.length === 0 ? (
            <p className="text-ink-muted p-3 text-xs">پیشنهادی پیدا نشد.</p>
          ) : (
            grouped.map(({ group, items }) => {
              const Icon = GROUPS[group].icon;

              return (
                <div key={group} className="py-1">
                  <p className="text-brand-fg px-2 pb-1 text-[11px] font-bold">
                    {GROUPS[group].label}
                  </p>
                  {items.map((option) => (
                    <button
                      key={option.href}
                      type="button"
                      role="option"
                      aria-selected={option.href === value}
                      onClick={() => {
                        onChange(option.href);
                        setQuery("");
                        setOpen(false);
                      }}
                      className={cn(
                        "flex w-full items-center gap-2.5 rounded-xl px-2 py-2 text-start transition",
                        option.href === value ? "bg-brand-tint" : "hover:bg-page-tint",
                      )}
                    >
                      <span className="bg-page-tint text-ink-muted grid size-7 shrink-0 place-items-center rounded-lg">
                        <Icon className="size-4" />
                      </span>
                      <span className="min-w-0 flex-1 truncate text-sm">
                        {option.label}
                      </span>
                      <span
                        dir="ltr"
                        className="text-ink-muted max-w-[40%] truncate text-[11px]"
                      >
                        {option.href}
                      </span>
                      <IconArrowLeft className="text-ink-muted size-3.5 shrink-0" />
                    </button>
                  ))}
                </div>
              );
            })
          )}
        </div>
      )}
    </div>
  );
}
