import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { Suspense } from "react";

import { serverGet } from "@/lib/api/server";
import type { CategoryPageData } from "@/lib/api/shop";
import { decodeSlug } from "@/lib/format";

import { CategoryView } from "./category-view";

export const revalidate = 60;

async function load(rawSlug: string) {
  const slug = decodeSlug(rawSlug);
  const result = await serverGet<Omit<CategoryPageData, "meta">>(
    `/shop/categories/${encodeURIComponent(slug)}`,
  );

  const data: CategoryPageData | null =
    result?.data == null ? null : { ...result.data, meta: result.meta ?? {} };

  return { slug, result, data };
}

export async function generateMetadata({
  params,
}: {
  params: Promise<{ slug: string }>;
}): Promise<Metadata> {
  const { data } = await load((await params).slug);

  if (data === null) return { title: "دسته" };

  return {
    title: data.category.name,
    description: data.category.description ?? undefined,
  };
}

export default async function CategoryPage({
  params,
}: {
  params: Promise<{ slug: string }>;
}) {
  const { slug, result, data } = await load((await params).slug);

  if (result !== null && result.status === 404) notFound();

  return (
    <Suspense fallback={null}>
      <CategoryView slug={slug} initialData={data ?? undefined} />
    </Suspense>
  );
}
