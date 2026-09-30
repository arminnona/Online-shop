import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";

/** ترکیب کلاس‌های Tailwind با حل تعارض (کلاس بعدی برنده است). */
export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs));
}
