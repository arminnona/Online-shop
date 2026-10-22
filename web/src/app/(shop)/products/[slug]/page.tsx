import type { Metadata } from "next";
import { notFound } from "next/navigation";

import { serverGet, siteUrl } from "@/lib/api/server";
import type { ShopProduct } from "@/lib/api/shop";
import { decodeSlug } from "@/lib/format";

import { ProductView } from "./product-view";

export const revalidate = 60;

async function load(rawSlug: string) {
  const slug = decodeSlug(rawSlug);
  const result = await serverGet<{ product: ShopProduct }>(
    `/shop/products/${encodeURIComponent(slug)}`,
  );

  return { slug, result, product: result?.data?.product ?? null };
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { product } = await load((await params).slug);

  if (product === null) return { title: "محصول" };

  const description = (product.description ?? "").replace(/\s+/g, " ").slice(0, 160);
  const image = product.gallery[0]?.url;

  return {
    title: product.name,
    description: description === "" ? undefined : description,
    openGraph: {
      title: product.name,
      description: description === "" ? undefined : description,
      images: image === undefined ? undefined : [image],
    },
  };
}

export default async function ProductPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug, result, product } = await load((await params).slug);

  if (result !== null && result.status === 404) notFound();

  const jsonLd =
    product === null
      ? null
      : {
          "@context": "https://schema.org",
          "@type": "Product",
          name: product.name,
          description: product.description ?? undefined,
          image: product.gallery.map((one) => one.url),
          brand:
            product.brand === null
              ? undefined
              : { "@type": "Brand", name: product.brand.name },
          url: `${siteUrl()}/products/${encodeURIComponent(product.slug)}`,
          aggregateRating:
            product.rating.count > 0
              ? {
                  "@type": "AggregateRating",
                  ratingValue: product.rating.average,
                  reviewCount: product.rating.count,
                }
              : undefined,
          offers: {
            "@type": "Offer",
            priceCurrency: "IRR",
            price: product.unit_price_rial,
            availability: product.is_available
              ? "https://schema.org/InStock"
              : "https://schema.org/OutOfStock",
          },
        };

  return (
    <>
      {jsonLd !== null && (
        <script
          type="application/ld+json"
          // JSON ساخته‌شده از داده سرور؛ `<` برای جلوگیری از بستن تگ escape می‌شود.
          dangerouslySetInnerHTML={{
            __html: JSON.stringify(jsonLd).replace(/</g, "\\u003c"),
          }}
        />
      )}

      <ProductView slug={slug} initialData={product ?? undefined} />
    </>
  );
}
