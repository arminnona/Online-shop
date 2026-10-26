import type { Metadata } from "next";

import { PartnerPanel } from "./partner-panel";

export const metadata: Metadata = {
  title: "پنل شریک",
  robots: { index: false, follow: false },
};

export default function Page() {
  return <PartnerPanel />;
}
