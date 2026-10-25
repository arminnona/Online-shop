/**
 * ویدیوی خوش‌آمد: تمام‌صفحه و بی‌صدا پخش می‌شود و وقتی تمام شد خودش کنار
 * می‌رود. دکمهٔ «رد کردن» عمداً ندارد؛ خود ویدیو اینترو است و کوتاه.
 *
 * چند بار:
 * - در مرورگر، **روزی یک بار**: امروز یک بار، فردا دوباره. هر صفحه و هر
 *   بازگشت در همان روز بی‌ویدیو است (روز از ساعت خود دستگاه).
 * - در اپ نصب‌شده (PWA)، **هر بار که اپ باز می‌شود**؛ ولی جابه‌جایی بین
 *   صفحه‌ها یا تازه‌سازی در همان نوبت دوباره پخشش نمی‌کند (sessionStorage).
 *
 * منطقش یک اسکریپت کوچک درون صفحه است، نه کامپوننت React:
 * - پیش از اولین رنگ‌آمیزی تصمیم می‌گیرد پوشش نشان داده شود یا نه، پس
 *   کسی که امروز دیده حتی یک لحظه هم آن را نمی‌بیند و بقیه هم سایت را
 *   پیش از ویدیو نمی‌بینند؛
 * - `src` را فقط وقتی می‌گذارد که قرار است پخش شود، پس بی‌دلیل دانلود نمی‌شود؛
 * - منتظر بالا آمدن React نمی‌ماند.
 *
 * هیچ‌وقت سایت را قفل نمی‌کند: اگر ویدیو بار نشد، پخش خودکار را مرورگر
 * نگذاشت، یا گیر کرد، پوشش کنار می‌رود. کسی که «کاهش حرکت» را در سیستمش
 * روشن کرده اصلاً آن را نمی‌بیند.
 */

const VIDEO_SRC = "/intro/intro.mp4";

/** مرورگر: تاریخ آخرین پخش (localStorage). اپ: «این نوبت دیده شد» (sessionStorage). */
const DAY_KEY = "shop.intro.day";
const SESSION_KEY = "shop.intro.session";

/** اگر ویدیو تا این مدت شروع نشد (اینترنت کند)، سایت را نشان بده. */
const START_TIMEOUT_MS = 3000;

/** سقف کل، حتی اگر ویدیو گیر کند یا رویداد پایانش نرسد. */
const HARD_LIMIT_MS = 10000;

/** لوگو در ثانیهٔ ۲ کامل است: از ثانیهٔ ۳ کم‌رنگ می‌شود و در ثانیهٔ ۴ رفته است (ویدیو ۵ ثانیه است). */
const FADE_AT_MS = 3000;
const FADE_MS = 1000;

// تکه‌های مشترک دو اسکریپت: اپ نصب‌شده است؟ امروز چه روزی است (ساعت دستگاه)؟
const HELPERS = `function pwa(){return matchMedia("(display-mode: standalone)").matches||navigator.standalone===true}
function today(){var d=new Date();return d.getFullYear()+"-"+(d.getMonth()+1)+"-"+d.getDate()}`;

// متن ثابت و بدون ورودی کاربر. با `data-intro` روی <html>، CSS پوشش را نشان می‌دهد.
const DECIDE_SCRIPT = `try{(function(){${HELPERS}
if(matchMedia("(prefers-reduced-motion: reduce)").matches)return;
var due=pwa()?!sessionStorage.getItem(${JSON.stringify(SESSION_KEY)}):localStorage.getItem(${JSON.stringify(DAY_KEY)})!==today();
if(due)document.documentElement.dataset.intro="1"})()}catch(e){}`;

const PLAY_SCRIPT = `(function(){${HELPERS}
var root=document.documentElement;if(root.dataset.intro!=="1")return;
var box=document.getElementById("intro-video"),v=box&&box.querySelector("video");if(!v)return;
var done=false,fadeAt=0;
function finish(){if(done)return;done=true;
try{if(pwa())sessionStorage.setItem(${JSON.stringify(SESSION_KEY)},"1");else localStorage.setItem(${JSON.stringify(DAY_KEY)},today())}catch(e){}
box.style.opacity="0";setTimeout(function(){delete root.dataset.intro;try{v.pause();v.removeAttribute("src");v.load()}catch(e){}},${FADE_MS})}
v.addEventListener("ended",finish);v.addEventListener("error",finish);
var start=setTimeout(finish,${START_TIMEOUT_MS});
v.addEventListener("playing",function(){clearTimeout(start);if(!fadeAt)fadeAt=setTimeout(finish,${FADE_AT_MS})});
setTimeout(finish,${HARD_LIMIT_MS});
v.src=${JSON.stringify(VIDEO_SRC)};
var p=v.play();if(p&&p.catch)p.catch(finish);
})();`;

export function IntroVideo() {
  return (
    <>
      <script dangerouslySetInnerHTML={{ __html: DECIDE_SCRIPT }} />

      <div
        id="intro-video"
        aria-hidden
        suppressHydrationWarning
        className="intro-video fixed inset-0 z-[100] place-items-center bg-white transition-opacity duration-1000"
      >
        <video
          muted
          playsInline
          preload="none"
          disablePictureInPicture
          suppressHydrationWarning
          className="h-auto max-h-full w-full object-contain"
        />
      </div>

      <script dangerouslySetInnerHTML={{ __html: PLAY_SCRIPT }} />
    </>
  );
}
