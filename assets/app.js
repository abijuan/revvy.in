// REVVY.IN — assets/app.js (with Red Curtain Sweep page navigation)
const supabaseUrl = 'https://kftoavpfhdlmalrttdxf.supabase.co/rest/v1/';
const supabaseKey = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJpc3MiOiJzdXBhYmFzZSIsInJlZiI6ImtmdG9hdnBmaGRsbWFscnR0ZHhmIiwicm9sZSI6ImFub24iLCJpYXQiOjE3OTgxMjUyMzEsImV4cCI6MjExMzcwMTIzMX0.GqXdek-4fJHOmCXRBu0ggUdfOH5Ig2J1F_Ljqxi2fkc';
const supabase = window.supabase.createClient(supabaseUrl, supabaseKey);

const menuToggle = document.getElementById('menuToggle');
const mainNav = document.getElementById('mainNav');
menuToggle?.addEventListener('click', () => {
  mainNav.classList.toggle('open');
  menuToggle.setAttribute('aria-expanded', mainNav.classList.contains('open'));
});
mainNav?.querySelectorAll('a').forEach(link =>
  link.addEventListener('click', () => mainNav.classList.remove('open'))
);

const revealItems = document.querySelectorAll('.reveal-on-scroll');
if ('IntersectionObserver' in window) {
  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.12 });
  revealItems.forEach(item => observer.observe(item));
} else {
  revealItems.forEach(item => item.classList.add('is-visible'));
}

document.querySelectorAll('a[href^="#"]').forEach(link => {
  link.addEventListener('click', event => {
    const target = document.querySelector(link.getAttribute('href'));
    if (target) {
      event.preventDefault();
      target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  });
});

/* =========================================================================
   RED CURTAIN SWEEP — Cross-page navigation transition
   Works automatically across Home, Shop, REVVY AI, Collector's Garage,
   Buy & Sell, Community, Wishlist, Orders, and Cart.
   ========================================================================= */
(function initRedCurtain() {
  const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (prefersReduced) return;

  const STORAGE_KEY = 'revvy_curtain_label';

  function getOrCreateCurtain() {
    let curtain = document.getElementById('revvyCurtain');
    if (curtain) return curtain;

    curtain = document.createElement('div');
    curtain.id = 'revvyCurtain';
    curtain.className = 'revvy-curtain';
    curtain.setAttribute('aria-hidden', 'true');
    curtain.innerHTML =
      '<div class="revvy-curtain-bg"></div>' +
      '<div class="revvy-curtain-label" id="revvyCurtainLabel">REVVY.IN</div>';
    document.body.appendChild(curtain);
    return curtain;
  }

  function resolveLabel(link) {
    const href = (link.getAttribute('href') || '').toLowerCase();
    if (href.includes('garage/')) return "COLLECTOR'S GARAGE";
    if (href.includes('marketplace/')) return 'BUY & SELL';
    if (href.includes('choice/')) return 'COMMUNITY';
    if (href.includes('ai/')) return 'REVVY AI';
    if (href.includes('shop.php')) return 'SHOP';
    const heading = link.querySelector('h3');
    if (heading) return heading.textContent.trim().replace(/\s+/g, ' ').toUpperCase().slice(0, 28);
    const raw = (link.getAttribute('aria-label') || link.textContent || '').trim().replace(/\s+/g, ' ');
    if (raw) {
      if (/^revvy\.in/i.test(raw)) return 'HOME';
      return raw.toUpperCase().slice(0, 28);
    }
    return 'REVVY.IN';
  }

  function clearCurtain() {
    const curtain = document.getElementById('revvyCurtain');
    if (!curtain) return;
    curtain.classList.remove('is-active', 'curtain-in', 'curtain-hold', 'curtain-out');
  }

  // On new page load: sweep the curtain OUT if we just navigated with it
  const pendingLabel = sessionStorage.getItem(STORAGE_KEY);
  if (pendingLabel) {
    sessionStorage.removeItem(STORAGE_KEY);
    const curtain = getOrCreateCurtain();
    const labelEl = document.getElementById('revvyCurtainLabel');
    if (labelEl) labelEl.textContent = pendingLabel;

    curtain.classList.add('is-active', 'curtain-hold');
    document.body.classList.add('revvy-page-enter');

    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        curtain.classList.remove('curtain-hold');
        curtain.classList.add('curtain-out');
        setTimeout(() => {
          clearCurtain();
          document.body.classList.remove('revvy-page-enter');
        }, 460);
      });
    });
  }

  // Safety reset when navigating via browser Back / Forward (bfcache)
  let isNavigating = false;
  window.addEventListener('pageshow', (e) => {
    isNavigating = false;
    if (e.persisted) clearCurtain();
  });

  // Intercept main header navigation links, module tabs & animated home CTAs/cards
  document.addEventListener('click', (event) => {
    const link = event.target.closest(
      'header .nav a, header .logo, .garage-tabs a, .market-tabs a, .choice-tabs a, .orb-card, .acc-panel, .ai-copy a, .garage-copy a, .cta-btn-wrap a, .hero-actions a'
    );
    if (!link) return;

    // Ignore modifier clicks, new tabs, downloads, hash links, or JS links
    if (
      event.defaultPrevented ||
      event.button !== 0 ||
      event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ||
      link.target === '_blank' ||
      link.hasAttribute('download')
    ) return;

    const href = link.getAttribute('href') || '';
    if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:')) return;

    // Skip if already on exact same URL
    const nextUrl = new URL(link.href, window.location.href);
    if (nextUrl.origin !== window.location.origin) return;
    if (nextUrl.pathname === window.location.pathname && nextUrl.search === window.location.search) return;

    if (isNavigating) {
      event.preventDefault();
      return;
    }

    event.preventDefault();
    isNavigating = true;

    const label = resolveLabel(link);
    sessionStorage.setItem(STORAGE_KEY, label);

    const curtain = getOrCreateCurtain();
    const labelEl = document.getElementById('revvyCurtainLabel');
    if (labelEl) labelEl.textContent = label;

    curtain.classList.remove('curtain-hold', 'curtain-out');
    curtain.classList.add('is-active', 'curtain-in');

    setTimeout(() => {
      window.location.href = nextUrl.href;
    }, 340);
  });
})();