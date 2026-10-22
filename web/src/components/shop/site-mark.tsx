import { cn } from "@/lib/cn";

/**
 * نشان فروشگاه در سربرگ و پانویس: لوگوی تنظیمات (همان لوگوی برچسب پست)،
 * وگرنه حرف اول نام فروشگاه در قاب گرد.
 *
 * لوگو **همان فایل PNG** است، بی قاب و زمینه: ارتفاعش ثابت است و عرضش به
 * نسبت خود تصویر آزاد، تا لوگوی مستطیلی بریده یا فشرده نشود.
 */
export function SiteMark({
  name,
  logoUrl,
  boxClassName,
  heightClassName = "h-10",
}: {
  name: string;
  logoUrl: string | null;
  /** قاب حرف اول، وقتی لوگویی نیست */
  boxClassName: string;
  /** ارتفاع ثابت لوگو */
  heightClassName?: string;
}) {
  if (logoUrl === null || logoUrl === "") {
    return <span className={boxClassName}>{name.slice(0, 1)}</span>;
  }

  return (
    // لوگو از سرور خودمان و کوچک است.
    // eslint-disable-next-line @next/next/no-img-element
    <img
      src={logoUrl}
      alt={name}
      className={cn(heightClassName, "w-auto max-w-48 shrink-0 object-contain")}
    />
  );
}
