import type { Metadata } from "next";

import { AdminShell } from "@/components/admin/admin-shell";
import { AuthProvider } from "@/lib/auth";

export const metadata: Metadata = {
  title: {
    default: "پنل ادمین",
    template: "%s | پنل ادمین",
  },
  // پنل نباید در نتایج جستجو بیاید.
  robots: { index: false, follow: false },
};

export default function AdminLayout({
  children,
}: Readonly<{ children: React.ReactNode }>) {
  return (
    <AuthProvider>
      <AdminShell>{children}</AdminShell>
    </AuthProvider>
  );
}
