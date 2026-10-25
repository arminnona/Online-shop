/**
 * ویدیوی خوش‌آمد: بار اول که کسی سایت را باز می‌کند، تمام‌صفحه و بی‌صدا پخش
 * می‌شود و وقتی تمام شد خودش کنار می‌رود. دکمهٔ «رد کردن» عمداً ندارد؛ خود
 * ویدیو اینترو است و کوتاه.
 *
 * منطقش یک اسکریپت کوچک درون صفحه است، نه کامپوننت React:
 * - پیش از اولین رنگ‌آمیزی تصمیم می‌گیرد پوشش نشان داده شود یا نه، پس
 *   بازدیدکنندهٔ قبلی حتی یک لحظه هم آن را نمی‌بیند و تازه‌وارد هم سایت را
 *   پیش از ویدیو نمی‌بیند؛
 * - `src` را فقط وقتی می‌گذارد که قرار است پخش شود، پس بازدیدکنندهٔ قبلی
 *   ویدیو را دانلود نمی‌کند؛
 * - منتظر بالا آمدن React نمی‌ماند.
 *
 * هیچ‌وقت سایت را قفل نمی‌کند: اگر ویدیو بار نشد، پخش خودکار را مرورگر
 * نگذاشت، یا گیر کرد، پوشش کنار می‌رود. کسی که «کاهش حرکت» را در سیستمش
 * روشن کرده اصلاً آن را نمی‌بیند.
 */

const VIDEO_SRC = "/intro/intro.mp4";
const SEEN_KEY = "shop.intro.seen";

/** اگر ویدیو تا این مدت شروع نشد (اینترنت کند)، سایت را نشان بده. */
const START_TIMEOUT_MS = 3000;

/** سقف کل، حتی اگر ویدیو گیر کند یا رویداد پایانش نرسد. */
const HARD_LIMIT_MS = 10000;

// متن ثابت و بدون ورودی کاربر. با `data-intro` روی <html>، CSS پوشش را نشان می‌دهد.
const DECIDE_SCRIPT = `try{if(!localStorage.getItem(${JSON.stringify(SEEN_KEY)})&&!matchMedia("(prefers-reduced-motion: reduce)").matches){document.documentElement.dataset.intro="1"}}catch(e){}`;

const PLAY_SCRIPT = `(function(){
var root=document.documentElement;if(root.dataset.intro!=="1")return;
var box=document.getElementById("intro-video"),v=box&&box.querySelector("video");if(!v)return;
var done=false;
function finish(){if(done)return;done=true;
try{localStorage.setItem(${JSON.stringify(SEEN_KEY)},"1")}catch(e){}
box.style.opacity="0";setTimeout(function(){delete root.dataset.intro;try{v.pause();v.removeAttribute("src");v.load()}catch(e){}},400)}
v.addEventListener("ended",finish);v.addEventListener("error",finish);
var start=setTimeout(finish,${START_TIMEOUT_MS});
v.addEventListener("playing",function(){clearTimeout(start)});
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
        className="intro-video fixed inset-0 z-[100] place-items-center bg-white transition-opacity duration-400"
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
