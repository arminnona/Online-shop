"use client";

import { zodResolver } from "@hookform/resolvers/zod";
import { useForm } from "react-hook-form";
import { z } from "zod";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useLogin } from "@/lib/auth";

/**
 * ورود کارمندان به پنل.
 *
 * ورود مشتری با کد پیامکی است و صفحه خودش را در فروشگاه دارد؛ اینجا
 * فقط نام کاربری (یا موبایل) و رمز است، چون کارمند همیشه رمز دارد.
 *
 * @see docs/SPEC.md بخش ۱
 */

const schema = z.object({
  identifier: z.string().trim().min(1, "شماره موبایل یا نام کاربری را وارد کنید."),
  password: z.string().min(1, "رمز را وارد کنید."),
});

type FormValues = z.infer<typeof schema>;

export function AdminLogin() {
  const login = useLogin();

  const form = useForm<FormValues>({
    resolver: zodResolver(schema),
    defaultValues: { identifier: "", password: "" },
  });

  return (
    <main className="mx-auto flex w-full max-w-md flex-1 flex-col justify-center px-4 py-16">
      <div className="glass rounded-3xl p-6 shadow-lg sm:p-8">
        <h1 className="text-brand text-xl font-bold">ورود به پنل ادمین</h1>
        <p className="text-ink-muted mt-2 text-sm">
          با نام کاربری یا شماره موبایل و رمز خود وارد شوید.
        </p>

        {login.isError && (
          <Alert tone="error" className="mt-4">
            {errorMessage(login.error)}
          </Alert>
        )}

        <form
          className="mt-6 space-y-4"
          onSubmit={form.handleSubmit((values) => login.mutate(values))}
          noValidate
        >
          <Field
            label="نام کاربری یا شماره موبایل"
            required
            error={
              form.formState.errors.identifier?.message ??
              fieldError(login.error, "identifier")
            }
          >
            {(props) => (
              <input
                {...props}
                {...form.register("identifier")}
                className={inputClass}
                autoComplete="username"
                // نام کاربری انگلیسی است و موبایل عدد؛ هر دو چپ‌به‌راست
                // خواناترند.
                dir="ltr"
                autoFocus
              />
            )}
          </Field>

          <Field
            label="رمز"
            required
            error={
              form.formState.errors.password?.message ??
              fieldError(login.error, "password")
            }
          >
            {(props) => (
              <input
                {...props}
                {...form.register("password")}
                type="password"
                className={inputClass}
                autoComplete="current-password"
                dir="ltr"
              />
            )}
          </Field>

          <Button type="submit" className="w-full" loading={login.isPending}>
            ورود
          </Button>
        </form>
      </div>
    </main>
  );
}
