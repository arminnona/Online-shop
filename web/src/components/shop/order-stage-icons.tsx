/**
 * آیکون‌های مرحله سفارش — همان سبک `Svg` در icons.tsx (خط ۱٫۸، گرد).
 */
import type { OrderStage } from "@/lib/api/orders";

type IconProps = { className?: string };

function Svg({
  className = "size-5",
  children,
}: IconProps & { children: React.ReactNode }) {
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      className={className}
      aria-hidden
    >
      {children}
    </svg>
  );
}

/** کیف پول + ساعت: در انتظار پرداخت. */
export function IconStageAwaitingPayment(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M3 8a2 2 0 0 1 2-2h11v3" />
      <path d="M3 8v9a2 2 0 0 0 2 2h5" />
      <circle cx="17" cy="16" r="4.5" />
      <path d="M17 13.8V16l1.5 1" />
    </Svg>
  );
}

/** رسید با ذره‌بین: بررسی پرداخت. */
export function IconStagePaymentReview(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M6 3h9l3 3v5" />
      <path d="M6 3v17l2-1.2 2 1.2 1.5-.9" />
      <path d="M9 8h5M9 11.5h2" />
      <circle cx="16" cy="16" r="3" />
      <path d="m18.2 18.2 2.3 2.3" />
    </Svg>
  );
}

/** سپر با تیک: تأیید سفارش. */
export function IconStageConfirmed(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6l-7-3Z" />
      <path d="m9 12 2.2 2.2L15.5 10" />
    </Svg>
  );
}

/** سبد: جمع‌آوری کالا. */
export function IconStagePicking(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M3 10h18l-1.6 8.2a2 2 0 0 1-2 1.6H6.6a2 2 0 0 1-2-1.6L3 10Z" />
      <path d="m8 10 3-6M16 10l-3-6" />
      <path d="M9.5 14v2.5M14.5 14v2.5" />
    </Svg>
  );
}

/** جعبه با چسب: بسته‌بندی. */
export function IconStagePacking(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="m12 3 8 4v10l-8 4-8-4V7l8-4Z" />
      <path d="m4 7 8 4 8-4M12 11v10" />
      <path d="m8 5 8 4" />
    </Svg>
  );
}

/** کامیون: ارسال. */
export function IconStageShipped(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M2.5 6.5h11v10h-11z" />
      <path d="M13.5 10h4l3 3v3.5h-7" />
      <circle cx="7" cy="17.5" r="1.8" />
      <circle cx="17" cy="17.5" r="1.8" />
    </Svg>
  );
}

/** خانه با تیک: تحویل. */
export function IconStageDelivered(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="m3 11 9-7.5 9 7.5" />
      <path d="M5.5 9.5V20h13V9.5" />
      <path d="m9.5 14 2 2 3.5-3.8" />
    </Svg>
  );
}

/** پرچم: بسته‌شده. */
export function IconStageClosed(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="M5 21V4" />
      <path d="M5 4.5c3-1.8 5 1.2 8 0s4-.5 6 .5v8c-2-1-3-1.5-6-.5s-5-1.8-8 0" />
    </Svg>
  );
}

/** دایره با ضربدر: لغو. */
export function IconStageCancelled(props: IconProps) {
  return (
    <Svg {...props}>
      <circle cx="12" cy="12" r="9" />
      <path d="m9 9 6 6M15 9l-6 6" />
    </Svg>
  );
}

export function IconCheck(props: IconProps) {
  return (
    <Svg {...props}>
      <path d="m5 12.5 4.5 4.5L19 7.5" />
    </Svg>
  );
}

export function stageIcon(stage: OrderStage): (props: IconProps) => React.JSX.Element {
  switch (stage) {
    case "placed":
    case "awaiting_payment":
      return IconStageAwaitingPayment;
    case "payment_review":
      return IconStagePaymentReview;
    case "confirmed":
      return IconStageConfirmed;
    case "picking":
      return IconStagePicking;
    case "packing":
      return IconStagePacking;
    case "shipped":
      return IconStageShipped;
    case "delivered":
      return IconStageDelivered;
    case "closed":
      return IconStageClosed;
    case "cancelled":
      return IconStageCancelled;
  }
}
