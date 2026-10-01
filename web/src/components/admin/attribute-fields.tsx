"use client";

import { Alert } from "@/components/ui/alert";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { fieldError } from "@/lib/api/errors";
import type { AttributeDefinition } from "@/lib/api/catalog";
import { toEnglishDigits } from "@/lib/format";

/**
 * ورودی مقدار مشخصه‌های یک محصول، ساخته‌شده از تعریف دسته.
 *
 * فهرست تعریف‌ها شامل مشخصه‌های به‌ارث‌رسیده از دسته‌های بالاتر هم است،
 * و ترتیبش از ریشه به پایین می‌آید تا مشخصه‌های عمومی‌تر بالاتر باشند.
 *
 * خطای هر مشخصه با کلید `attributes.<key>` از سرور می‌آید و کنار همان
 * ورودی نشان داده می‌شود.
 *
 * @see docs/SPEC.md بخش ۳ و ۴
 */
export function AttributeFields({
  definitions,
  values,
  loading,
  categoryChosen,
  error,
  onChange,
}: {
  definitions: AttributeDefinition[];
  values: Record<string, unknown>;
  loading: boolean;
  categoryChosen: boolean;
  error: unknown;
  onChange: (values: Record<string, unknown>) => void;
}) {
  if (!categoryChosen) {
    return (
      <Alert tone="warning">
        اول در مرحله «اطلاعات پایه» دسته را انتخاب کنید. مشخصه‌ها را همان دسته تعریف
        می‌کند.
      </Alert>
    );
  }

  if (loading) {
    return <LoadingBlock />;
  }

  if (definitions.length === 0) {
    return (
      <Alert tone="info">
        این دسته و دسته‌های بالاترش مشخصه‌ای تعریف نکرده‌اند. در صفحه «دسته‌ها و مشخصات»
        می‌توانید اضافه کنید.
      </Alert>
    );
  }

  const set = (key: string, value: unknown) => onChange({ ...values, [key]: value });

  return (
    <div className="space-y-4">
      {definitions.map((definition) => {
        const value = values[definition.key];
        const error_ = fieldError(error, `attributes.${definition.key}`);

        return (
          <Field
            key={definition.key}
            label={definition.name}
            required={definition.is_required}
            hint={
              definition.is_inherited === true
                ? "از دسته بالاتر به ارث رسیده است."
                : (definition.unit_label ?? undefined)
            }
            error={error_}
          >
            {(props) => {
              switch (definition.type) {
                case "boolean":
                  return (
                    <select
                      {...props}
                      className={inputClass}
                      value={value === true ? "1" : value === false ? "0" : ""}
                      onChange={(event) =>
                        set(
                          definition.key,
                          event.target.value === "" ? null : event.target.value === "1",
                        )
                      }
                    >
                      <option value="">—</option>
                      <option value="1">بله</option>
                      <option value="0">خیر</option>
                    </select>
                  );

                case "number":
                  return (
                    <input
                      {...props}
                      type="text"
                      inputMode="decimal"
                      dir="ltr"
                      className={inputClass}
                      value={value === null || value === undefined ? "" : String(value)}
                      onChange={(event) =>
                        // ادمین ممکن است با صفحه‌کلید فارسی عدد بنویسد.
                        set(definition.key, toEnglishDigits(event.target.value))
                      }
                    />
                  );

                case "select":
                  return (
                    <select
                      {...props}
                      className={inputClass}
                      value={typeof value === "string" ? value : ""}
                      onChange={(event) =>
                        set(
                          definition.key,
                          event.target.value === "" ? null : event.target.value,
                        )
                      }
                    >
                      <option value="">—</option>
                      {(definition.options ?? []).map((option) => (
                        <option key={option} value={option}>
                          {option}
                        </option>
                      ))}
                    </select>
                  );

                case "multiselect": {
                  const selected = Array.isArray(value) ? (value as string[]) : [];

                  return (
                    <div
                      {...props}
                      role="group"
                      className="border-line bg-surface flex flex-wrap gap-3 rounded-xl border p-3"
                    >
                      {(definition.options ?? []).map((option) => (
                        <label key={option} className="flex items-center gap-2 text-sm">
                          <input
                            type="checkbox"
                            className="border-line size-4 rounded"
                            checked={selected.includes(option)}
                            onChange={(event) =>
                              set(
                                definition.key,
                                event.target.checked
                                  ? [...selected, option]
                                  : selected.filter((item) => item !== option),
                              )
                            }
                          />
                          {option}
                        </label>
                      ))}
                    </div>
                  );
                }

                default:
                  return (
                    <input
                      {...props}
                      className={inputClass}
                      value={typeof value === "string" ? value : ""}
                      onChange={(event) => set(definition.key, event.target.value)}
                    />
                  );
              }
            }}
          </Field>
        );
      })}
    </div>
  );
}
