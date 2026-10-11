import type { MetadataRoute } from "next";

import { siteUrl } from "@/lib/api/server";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: ["/admin", "/account", "/cart", "/checkout", "/login"],
    },
    sitemap: `${siteUrl()}/sitemap.xml`,
  };
}
