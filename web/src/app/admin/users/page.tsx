"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import {
  useCreateRole,
  useDeactivateStaffUser,
  useDeleteRole,
  useRoleOptions,
  useRoles,
  useSaveStaffUser,
  useStaffUsers,
  useUpdateRolePermissions,
  type Role,
  type StaffUser,
} from "@/lib/api/users";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime, toEnglishDigits, toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

type View = "users" | "roles";

/**
 * کاربران و نقش‌ها — SPEC بخش ۱۷.
 *
 * فقط کاربران **کارمند** اینجایند. دسترسی‌ها همیشه سمت API بررسی
 * می‌شوند؛ این ماتریس فقط برای تنظیم همان‌هاست.
 */
export default function UsersPage() {
  const { can } = useAuth();
  // تب نقش‌ها فقط برای کسی که می‌تواند نقش‌ها را ببیند و تنظیم کند.
  const canRoles = can("roles.manage");
  const [chosen, setView] = useState<View>("users");
  const view: View = canRoles ? chosen : "users";

  return (
    <div className="space-y-6">
      <header>
        <h1 className="text-brand text-2xl font-bold">کاربران و نقش‌ها</h1>
        <p className="text-ink-muted mt-1 text-sm">
          هر کارمند یک یا چند نقش دارد؛ هر نقش مجموعه‌ای از دسترسی‌های جزئی است.
        </p>
      </header>

      <nav className="plain-surface flex gap-1 rounded-2xl p-1">
        <button
          type="button"
          className={cn(
            "flex-1 rounded-xl px-3 py-2 text-sm transition",
            view === "users" ? "bg-brand text-white" : "hover:bg-page-tint",
          )}
          onClick={() => setView("users")}
        >
          کاربران
        </button>
        {canRoles && (
          <button
            type="button"
            className={cn(
              "flex-1 rounded-xl px-3 py-2 text-sm transition",
              view === "roles" ? "bg-brand text-white" : "hover:bg-page-tint",
            )}
            onClick={() => setView("roles")}
          >
            نقش‌ها
          </button>
        )}
      </nav>

      {view === "users" ? <UsersView /> : <RolesView />}
    </div>
  );
}

/* ─── کاربران ─────────────────────────────────────────────────────────── */

function UsersView() {
  const { can } = useAuth();
  const canManage = can("users.manage");

  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<StaffUser | null | undefined>(undefined);

  const debouncedSearch = useDebouncedValue(search);
  const users = useStaffUsers({ search: debouncedSearch || undefined, page });
  const deactivate = useDeactivateStaffUser();
  const reactivate = useSaveStaffUser();
  const [deactivating, setDeactivating] = useState<StaffUser | null>(null);

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <input
          className={inputClass + " max-w-xs"}
          placeholder="جستجوی نام، موبایل یا نام کاربری…"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
        />
        <span className="flex-1" />
        {canManage && <Button onClick={() => setEditing(null)}>کارمند تازه</Button>}
      </div>

      {users.isError && <Alert tone="error">{errorMessage(users.error)}</Alert>}
      {reactivate.isError && <Alert tone="error">{errorMessage(reactivate.error)}</Alert>}

      {users.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نام</th>
                <th className="px-4 py-3 text-start font-medium">موبایل</th>
                <th className="px-4 py-3 text-start font-medium">نام کاربری</th>
                <th className="px-4 py-3 text-start font-medium">نقش‌ها</th>
                <th className="px-4 py-3 text-start font-medium">آخرین ورود</th>
                <th className="px-4 py-3 text-start font-medium">وضعیت</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(users.data?.rows ?? []).map((user) => (
                <tr key={user.id}>
                  <td className="px-4 py-3 font-medium">{user.name}</td>
                  <td className="px-4 py-3" dir="ltr" data-numeric>
                    {user.mobile}
                  </td>
                  <td className="px-4 py-3" dir="ltr">
                    {user.username ?? "—"}
                  </td>
                  <td className="px-4 py-3">
                    <div className="flex flex-wrap gap-1">
                      {user.roles.map((role) => (
                        <Badge key={role}>{role}</Badge>
                      ))}
                    </div>
                  </td>
                  <td className="text-ink-muted px-4 py-3 text-xs" data-numeric>
                    {user.last_login_at !== null
                      ? formatJalaliDateTime(user.last_login_at)
                      : "هنوز وارد نشده"}
                  </td>
                  <td className="px-4 py-3">
                    {user.is_active ? (
                      <span className="text-ink-muted text-xs">فعال</span>
                    ) : (
                      <Badge tone="danger">غیرفعال</Badge>
                    )}
                  </td>
                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {canManage && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => setEditing(user)}
                        >
                          ویرایش
                        </Button>
                      )}
                      {canManage && user.is_active && (
                        <Button
                          variant="ghost"
                          size="sm"
                          onClick={() => {
                            deactivate.reset();
                            setDeactivating(user);
                          }}
                        >
                          غیرفعال
                        </Button>
                      )}
                      {canManage && !user.is_active && (
                        <Button
                          variant="ghost"
                          size="sm"
                          loading={
                            reactivate.isPending && reactivate.variables?.id === user.id
                          }
                          onClick={() =>
                            reactivate.mutate({ id: user.id, input: { is_active: true } })
                          }
                        >
                          فعال‌سازی
                        </Button>
                      )}
                    </span>
                  </td>
                </tr>
              ))}

              {(users.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={7} className="text-ink-muted px-4 py-8 text-center">
                    کارمندی پیدا نشد.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(users.data?.meta.page ?? 1)}
        lastPage={Number(users.data?.meta.last_page ?? 1)}
        total={Number(users.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {editing !== undefined && (
        <UserForm user={editing} onClose={() => setEditing(undefined)} />
      )}

      <ConfirmDialog
        open={deactivating !== null}
        title={`غیرفعال کردن «${deactivating?.name ?? ""}»`}
        description="این کارمند دیگر نمی‌تواند وارد شود. هر وقت لازم شد می‌شود دوباره فعالش کرد."
        confirmLabel="غیرفعال شود"
        loading={deactivate.isPending}
        error={deactivate.error ?? undefined}
        onClose={() => setDeactivating(null)}
        onConfirm={() => {
          if (deactivating === null) return;
          deactivate.mutate(deactivating.id, { onSuccess: () => setDeactivating(null) });
        }}
      />
    </div>
  );
}

function UserForm({ user, onClose }: { user: StaffUser | null; onClose: () => void }) {
  const save = useSaveStaffUser();
  const roleOptions = useRoleOptions();

  const [name, setName] = useState(user?.name ?? "");
  const [mobile, setMobile] = useState(user?.mobile ?? "");
  const [username, setUsername] = useState(user?.username ?? "");
  const [password, setPassword] = useState("");
  const [roles, setRoles] = useState<string[]>(user?.roles ?? []);
  const [isActive, setIsActive] = useState(user?.is_active ?? true);

  const toggleRole = (name: string) =>
    setRoles((current) =>
      current.includes(name) ? current.filter((r) => r !== name) : [...current, name],
    );

  return (
    <Modal
      open
      title={user === null ? "کارمند تازه" : `ویرایش «${user.name}»`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={save.isPending}
            onClick={() =>
              save.mutate(
                {
                  id: user?.id ?? null,
                  input: {
                    name,
                    mobile: toEnglishDigits(mobile).trim(),
                    // خالی یعنی «بدون نام کاربری» و صریحاً null می‌رود تا نام
                    // قبلی پاک شود؛ نفرستادنش آن را نگه می‌داشت.
                    username: username.trim() === "" ? null : username.trim(),
                    password: password || undefined,
                    is_active: isActive,
                    roles,
                  },
                },
                { onSuccess: onClose },
              )
            }
          >
            ذخیره
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {save.isError && <Alert tone="error">{errorMessage(save.error)}</Alert>}

        <Field label="نام" required error={fieldError(save.error, "name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>

        <Field label="موبایل" required error={fieldError(save.error, "mobile")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              value={mobile}
              onChange={(event) => setMobile(event.target.value)}
            />
          )}
        </Field>

        <Field
          label="نام کاربری"
          hint="برای ورود با رمز؛ اختیاری است."
          error={fieldError(save.error, "username")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              value={username}
              onChange={(event) => setUsername(event.target.value)}
            />
          )}
        </Field>

        <Field
          label={user === null ? "رمز عبور" : "رمز تازه"}
          required={user === null}
          hint={user !== null ? "خالی بگذارید تا رمز فعلی عوض نشود." : undefined}
          error={fieldError(save.error, "password")}
        >
          {(props) => (
            <input
              {...props}
              type="password"
              className={inputClass}
              value={password}
              onChange={(event) => setPassword(event.target.value)}
            />
          )}
        </Field>

        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={isActive}
            onChange={(event) => setIsActive(event.target.checked)}
          />
          حساب فعال است
        </label>

        <div>
          <p className="mb-2 text-sm font-medium">نقش‌ها</p>
          <div className="flex flex-wrap gap-2">
            {(roleOptions.data ?? []).map((role) => (
              <label key={role.id} className="flex items-center gap-1.5 text-sm">
                <input
                  type="checkbox"
                  checked={roles.includes(role.name)}
                  onChange={() => toggleRole(role.name)}
                />
                {role.name}
              </label>
            ))}
          </div>
        </div>
      </div>
    </Modal>
  );
}

/* ─── نقش‌ها ──────────────────────────────────────────────────────────── */

/**
 * فهرست نقش‌ها.
 *
 * **ماتریس دسترسی‌ها در پنجره است و نه روی صفحه.** نسخهٔ اول هر نقش را
 * یک `details` باز می‌کرد با چهل چک‌باکس داخلش؛ با پنج نقش، صفحه دویست
 * چک‌باکس می‌شد و پیدا کردن خودِ نقش‌ها سخت‌تر از تنظیم کردنشان. اینجا
 * هر نقش **یک ردیف** است با دو عدد — چند کاربر دارد و چند دسترسی — و
 * تنظیم دسترسی‌ها یک کلیک آن‌طرف‌تر.
 *
 * این کار یک چیز را هم آشکار می‌کند که قبلاً گم بود: نقشی که ناخواسته
 * خالی مانده، در ستون «دسترسی‌ها» عددش صفر است و در یک نگاه دیده
 * می‌شود.
 */
function RolesView() {
  const { can } = useAuth();
  const canManage = can("roles.manage");

  const roles = useRoles();
  const remove = useDeleteRole();

  const [editing, setEditing] = useState<Role | null>(null);
  const [creating, setCreating] = useState(false);
  const [deleting, setDeleting] = useState<Role | null>(null);

  const rows = roles.data?.roles ?? [];

  return (
    <div className="space-y-4">
      {roles.isError && <Alert tone="error">{errorMessage(roles.error)}</Alert>}

      {canManage && (
        <div className="flex justify-end">
          <Button onClick={() => setCreating(true)}>نقش تازه</Button>
        </div>
      )}

      {roles.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">نقش</th>
                <th className="px-4 py-3 text-start font-medium">کاربران</th>
                <th className="px-4 py-3 text-start font-medium">دسترسی‌ها</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {rows.map((role) => (
                <tr key={role.id}>
                  <td className="px-4 py-3">
                    <span className="font-medium">{role.label}</span>
                    <span className="text-ink-muted block text-xs" dir="ltr">
                      {role.name}
                    </span>
                  </td>

                  <td className="px-4 py-3" data-numeric>
                    {toPersianDigits(role.users_count)}
                  </td>

                  <td className="px-4 py-3">
                    {role.is_super_admin ? (
                      <Badge tone="brand">همه دسترسی‌ها</Badge>
                    ) : (
                      <span data-numeric>{toPersianDigits(role.permissions.length)}</span>
                    )}
                  </td>

                  <td className="px-4 py-3">
                    <span className="flex justify-end gap-1">
                      {/*
                        نقش ابرمدیر ویرایش و حذف ندارد: دسترسی‌هایش ثابت
                        است و سرور هم تغییرشان را نمی‌پذیرد. دکمه‌ای که
                        همیشه خطا می‌دهد، بدتر از نبودنش است.
                      */}
                      {canManage && !role.is_super_admin && (
                        <>
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => setEditing(role)}
                          >
                            ویرایش دسترسی‌ها
                          </Button>

                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                              remove.reset();
                              setDeleting(role);
                            }}
                          >
                            حذف
                          </Button>
                        </>
                      )}
                    </span>
                  </td>
                </tr>
              ))}

              {rows.length === 0 && (
                <tr>
                  <td colSpan={4} className="text-ink-muted px-4 py-8 text-center">
                    هنوز نقشی ساخته نشده است.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {editing !== null && (
        <RolePermissionsModal
          role={editing}
          allPermissions={roles.data?.allPermissions ?? {}}
          canManage={canManage}
          onClose={() => setEditing(null)}
        />
      )}

      {creating && <NewRoleModal onClose={() => setCreating(false)} />}

      <ConfirmDialog
        open={deleting !== null}
        title={`حذف نقش «${deleting?.label ?? ""}»`}
        description="کاربرانی که این نقش را دارند آن را از دست می‌دهند."
        confirmLabel="حذف نقش"
        loading={remove.isPending}
        error={remove.error ?? undefined}
        onClose={() => setDeleting(null)}
        onConfirm={() => {
          if (deleting === null) return;
          remove.mutate(deleting.id, { onSuccess: () => setDeleting(null) });
        }}
      />
    </div>
  );
}

/**
 * پنجرهٔ دسترسی‌های یک نقش.
 *
 * چون با هر بار باز شدن تازه ساخته می‌شود، تیک‌ها همیشه از آخرین دادهٔ
 * سرور شروع می‌کنند — نسخهٔ قبلی برای همین کار یک همگام‌سازی دستی با
 * امضای آرایه داشت که دیگر لازم نیست.
 *
 * هر گروه یک کلید «همه» دارد: نقشی مثل انباردار معمولاً یک گروه کامل را
 * می‌خواهد و زدن هشت تیک پشت سر هم کار بیهوده‌ای است.
 */
function RolePermissionsModal({
  role,
  allPermissions,
  canManage,
  onClose,
}: {
  role: Role;
  allPermissions: Record<string, Record<string, string>>;
  canManage: boolean;
  onClose: () => void;
}) {
  const update = useUpdateRolePermissions();
  const [permissions, setPermissions] = useState<string[]>(role.permissions);

  const toggle = (name: string) =>
    setPermissions((current) =>
      current.includes(name) ? current.filter((one) => one !== name) : [...current, name],
    );

  const toggleGroup = (names: string[], allOn: boolean) =>
    setPermissions((current) =>
      allOn
        ? current.filter((one) => !names.includes(one))
        : [...new Set([...current, ...names])],
    );

  return (
    <Modal
      open
      size="xl"
      title={`دسترسی‌های «${role.label}»`}
      description={`${toPersianDigits(permissions.length)} دسترسی انتخاب شده است.`}
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>

          {canManage && (
            <Button
              loading={update.isPending}
              onClick={() =>
                update.mutate({ id: role.id, permissions }, { onSuccess: onClose })
              }
            >
              ذخیره دسترسی‌ها
            </Button>
          )}
        </>
      }
    >
      <div className="space-y-4">
        {update.isError && <Alert tone="error">{errorMessage(update.error)}</Alert>}

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {Object.entries(allPermissions).map(([group, items]) => {
            const names = Object.keys(items);
            const allOn = names.every((name) => permissions.includes(name));

            return (
              <section key={group} className="plain-surface rounded-2xl p-3">
                <div className="mb-2 flex items-center gap-2">
                  <p className="flex-1 text-xs font-medium">{group}</p>

                  {canManage && (
                    <button
                      type="button"
                      onClick={() => toggleGroup(names, allOn)}
                      className="text-brand text-[11px] hover:underline"
                    >
                      {allOn ? "هیچ‌کدام" : "همه"}
                    </button>
                  )}
                </div>

                <div className="space-y-1.5">
                  {Object.entries(items).map(([name, label]) => (
                    <label key={name} className="flex items-center gap-2 text-sm">
                      <input
                        type="checkbox"
                        disabled={!canManage}
                        checked={permissions.includes(name)}
                        onChange={() => toggle(name)}
                      />
                      {label}
                    </label>
                  ))}
                </div>
              </section>
            );
          })}
        </div>
      </div>
    </Modal>
  );
}

/** ساخت نقش تازه — خالی ساخته می‌شود و دسترسی‌هایش بعد تنظیم می‌شود. */
function NewRoleModal({ onClose }: { onClose: () => void }) {
  const create = useCreateRole();
  const [name, setName] = useState("");

  return (
    <Modal
      open
      title="نقش تازه"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            انصراف
          </Button>
          <Button
            loading={create.isPending}
            disabled={name.trim() === ""}
            onClick={() =>
              create.mutate(
                { name: name.trim(), permissions: [] },
                { onSuccess: onClose },
              )
            }
          >
            ساخت نقش
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {create.isError && <Alert tone="error">{errorMessage(create.error)}</Alert>}

        <Field
          label="نام نقش"
          required
          hint="انگلیسی و با خط تیره، مثلاً sales-assistant. دسترسی‌ها را بعد از ساخت تنظیم کنید."
          error={fieldError(create.error, "name")}
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}
