import type { Metadata } from "next";
import type { ReactNode } from "react";

import { AccountShell } from "./account-shell";

export const metadata: Metadata = {
  title: "پنل من",
  robots: { index: false, follow: false },
};

export default function AccountLayout({ children }: { children: ReactNode }) {
  return <AccountShell>{children}</AccountShell>;
}
