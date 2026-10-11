import type { Metadata } from "next";
import { notFound } from "next/navigation";

import { serverGet } from "@/lib/api/server";
import type { ShopPackage } from "@/lib/api/shop";
import { decodeSlug } from "@/lib/format";

import { PackageView } from "./package-view";

export const revalidate = 60;

async function load(rawSlug: string) {
  const slug = decodeSlug(rawSlug);
  const result = await serverGet<{ package: ShopPackage }>(
    `/shop/packages/${encodeURIComponent(slug)}`,
  );

  return { slug, result, item: result?.data?.package ?? null };
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { item } = await load((await params).slug);

  if (item === null) return { title: "پکیج" };

  const description = (item.description ?? "").replace(/\s+/g, " ").slice(0, 160);

  return {
    title: item.name,
    description: description === "" ? undefined : description,
  };
}

export default async function PackagePage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug, result, item } = await load((await params).slug);

  if (result !== null && result.status === 404) notFound();

  return <PackageView slug={slug} initialData={item ?? undefined} />;
}
