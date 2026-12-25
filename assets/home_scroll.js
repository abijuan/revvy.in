// REVVY.IN — Optimized Flagship Home Scroll Animations (v2)
// Hero video & infinite red marquee stay completely untouched.
// Includes idle-throttled RAF loop & smooth non-blocking Skyline 3D orbit.
(function () {
  const header = document.querySelector('.site-header');
  const progressFill = document.getElementById('progressFill');
  const orbitRunway = document.getElementById('shop');
  const orbCards = Array.from(document.querySelectorAll('.orb-card'));
  const orbDots = Array.from(document.querySelectorAll('.orb-dot'));
  const aiRunway = document.getElementById('revvy-ai');
  const scannerFrame = document.getElementById('scannerFrame');
  const scannerImg = document.getElementById('scannerImg');
  const scannerBeam = document.getElementById('scannerBeam');
  const scannerWash = document.getElementById('scannerWash');
  const scanTags = [document.getElementById('scanT1'), document.getElementById('scanT2'), document.getElementById('scanT3')].filter(Boolean);
  const aiCopy = document.getElementById('aiCopy');
  const accRunway = document.getElementById('products');
  const accPanels = Array.from(document.querySelectorAll('.acc-panel'));
  const accordion = document.getElementById('accordion');
  const garageRunway = document.getElementById('garage');
  const garageSticky = document.getElementById('garageSticky');
  const garageViewer = document.getElementById('garageModelViewer');
  const telOrbit = document.getElementById('telOrbit');
  const telElev = document.getElementById('telElev');
  const mktSection = document.getElementById('marketplace');
  const mktGhostTop = document.getElementById('mktGhostTop');
  const mktGhostBot = document.getElementById('mktGhostBot');
  const bladeFrame = document.getElementById('bladeFrame');
  const bladeImg = document.getElementById('bladeImg');
  const loveWord = document.getElementById('loveWord');
  const communitySlab = document.getElementById('communitySlab');
  const communityStamp = document.getElementById('communityStamp');
  const ctaRunway = document.getElementById('cart');
  const ctaBg = document.getElementById('ctaBg');

  const reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const clamp = (v, a, b) => Math.min(b, Math.max(a, v));
  const lerp = (a, b, t) => a + (b - a) * t;
  const runwayP = el => {
    if (!el) return 0;
    const r = el.getBoundingClientRect();
    return clamp(-r.top / Math.max(1, el.offsetHeight - window.innerHeight), 0, 1);
  };
  const viewP = el => {
    if (!el) return 0;
    const r = el.getBoundingClientRect();
    const vh = window.innerHeight;
    return clamp((vh - r.top) / (vh + r.height), 0, 1);
  };

  let aiWordEls = [];
  if (aiCopy) {
    const words = aiCopy.textContent.trim().split(/\s+/);
    aiCopy.innerHTML = words.map(w => '<span class="ai-word">' + w + '</span>').join(' ');
    aiWordEls = Array.from(aiCopy.querySelectorAll('.ai-word'));
  }

  orbDots.forEach(d => d.addEventListener('click', () => {
    if (!orbitRunway) return;
    const idx = parseInt(d.dataset.orb, 10);
    const top = orbitRunway.offsetTop + (orbitRunway.offsetHeight - window.innerHeight) * (idx / 3);
    window.scrollTo({ top, behavior: reduced ? 'auto' : 'smooth' });
  }));

  let manualAcc = null;
  const setAcc = idx => accPanels.forEach((p, i) => p.classList.toggle('is-open', i === idx));
  accPanels.forEach((p, idx) => p.addEventListener('mouseenter', () => { manualAcc = idx; setAcc(idx); }));
  accordion?.addEventListener('mouseleave', () => { manualAcc = null; });

  const smooth = { orb: 0, ai: 0, gar: 0, mkt: 0, club: 0, cta: 0, total: 0 };
  let lastOrbitDeg = -999;
  let rafId = null;

  function tick() {
    rafId = null;
    const vh = window.innerHeight;
    const maxS = Math.max(1, document.documentElement.scrollHeight - vh);
    const k = reduced ? 1 : 0.14;
    let moving = false;

    const step = (key, target) => {
      const next = lerp(smooth[key], target, k);
      if (Math.abs(target - next) > 0.0008) moving = true;
      smooth[key] = Math.abs(target - next) <= 0.0008 ? target : next;
      return smooth[key];
    };

    const sTotal = step('total', clamp(window.scrollY / maxS, 0, 1));
    if (progressFill) progressFill.style.transform = 'scaleX(' + sTotal.toFixed(4) + ')';
    header?.classList.toggle('is-scrolled', window.scrollY > 36);

    // 1. 3D Orbital Carousel Fan (#shop)
    if (orbitRunway && orbCards.length) {
      const sOrb = step('orb', runwayP(orbitRunway));
      const pos = sOrb * 3;
      const spreadX = Math.min(340, window.innerWidth * 0.28);
      orbCards.forEach((card, i) => {
        const d = i - pos;
        const ad = Math.abs(d);
        if (reduced) {
          card.style.transform = 'translateX(' + (d * 290).toFixed(1) + 'px)';
          card.style.opacity = '1';
          card.style.filter = 'none';
        } else {
          card.style.transform = 'translate3d(' + (d * spreadX).toFixed(1) + 'px,' + (ad * 14).toFixed(1) + 'px,' + (-ad * 165).toFixed(1) + 'px) rotateY(' + clamp(-d * 26, -52, 52).toFixed(1) + 'deg) scale(' + clamp(1.02 - ad * 0.16, 0.62, 1.02).toFixed(3) + ')';
          card.style.opacity = clamp(1.12 - ad * 0.34, 0.2, 1).toFixed(3);
          card.style.filter = 'brightness(' + clamp(1 - ad * 0.26, 0.45, 1).toFixed(2) + ')';
        }
        card.style.zIndex = String(ad < 0.45 ? 40 : 20 - Math.round(ad * 4));
        card.style.pointerEvents = ad < 0.65 ? 'auto' : 'none';
      });
      const idx = Math.round(pos);
      orbDots.forEach((d, i) => d.classList.toggle('active', i === idx));
    }

    // 2. Pinned Laser Scan Aperture (#revvy-ai)
    if (aiRunway && scannerFrame && !reduced) {
      const sAi = step('ai', runwayP(aiRunway));
      const fh = scannerFrame.offsetHeight || 420;
      const by = sAi * (fh - 4);
      if (scannerBeam) scannerBeam.style.transform = 'translateY(' + by.toFixed(1) + 'px)';
      if (scannerWash) scannerWash.style.transform = 'translateY(' + (by - 88).toFixed(1) + 'px)';
      scannerFrame.style.borderRadius = (32 - sAi * 16).toFixed(1) + 'px';
      if (scannerImg) scannerImg.style.transform = 'scale(' + (1.12 - sAi * 0.1).toFixed(3) + ')';
      if (scanTags[0]) scanTags[0].classList.toggle('lit', sAi > 0.18);
      if (scanTags[1]) scanTags[1].classList.toggle('lit', sAi > 0.46);
      if (scanTags[2]) scanTags[2].classList.toggle('lit', sAi > 0.72);
      const litN = Math.floor(sAi * 1.15 * aiWordEls.length);
      aiWordEls.forEach((w, i) => w.classList.toggle('lit', i < litN));
    }

    // 3. Accordion Shutter (#products)
    if (accRunway && manualAcc === null && window.innerWidth > 760) {
      setAcc(Math.min(3, Math.floor(runwayP(accRunway) * 3.99)));
    }

    // 4. Non-blocking 3D Skyline R34 Orbit (natural scroll flow, zero sticky trap)
    if (garageRunway) {
      const sGar = step('gar', viewP(garageRunway));
      const deg = Math.round(35 + sGar * 240) % 360;
      const elev = Math.round(78 - Math.sin(sGar * Math.PI) * 14);
      garageSticky?.style.setProperty('--gx', (22 + sGar * 56).toFixed(1) + '%');
      if (telOrbit) telOrbit.textContent = deg + '°';
      if (telElev) telElev.textContent = (90 - elev) + '°';
      // Throttle model-viewer updates to every >= 2deg change for silky scroll performance
      if (garageViewer && !reduced && Math.abs(deg - lastOrbitDeg) >= 2) {
        lastOrbitDeg = deg;
        garageViewer.setAttribute('camera-orbit', deg + 'deg ' + elev + 'deg auto');
      }
    }

    // 5. Marketplace opposing ghosts & diagonal blade wipe (#marketplace)
    if (mktSection && !reduced) {
      const sMkt = step('mkt', viewP(mktSection));
      if (mktGhostTop) mktGhostTop.style.transform = 'translateX(' + ((sMkt - 0.5) * -220).toFixed(1) + 'px)';
      if (mktGhostBot) mktGhostBot.style.transform = 'translateX(' + ((sMkt - 0.5) * 220).toFixed(1) + 'px)';
      if (bladeFrame) {
        const wp = clamp((sMkt - 0.12) / 0.52, 0, 1);
        const rt = (1 - wp) * 100;
        const rb = Math.max(0, rt - 18);
        bladeFrame.style.clipPath = 'polygon(0 0,' + (100 - rt).toFixed(1) + '% 0,' + (100 - rb).toFixed(1) + '% 100%,0 100%)';
        if (bladeImg) bladeImg.style.transform = 'scale(' + (1.16 - wp * 0.16).toFixed(3) + ')';
      }
      loveWord?.classList.toggle('is-in', sMkt > 0.36);
    }

    // 6. Community 3D slab tilt-in (#community)
    if (communitySlab && !reduced) {
      const sClub = step('club', viewP(communitySlab));
      const tp = clamp(sClub / 0.52, 0, 1);
      communitySlab.style.transform = 'rotateX(' + ((1 - tp) * 22).toFixed(2) + 'deg) scale(' + (0.92 + tp * 0.08).toFixed(3) + ')';
      if (communityStamp) {
        communityStamp.style.transform = 'rotate(' + (-14 + sClub * 18).toFixed(1) + 'deg) translateY(' + ((sClub - 0.5) * -40).toFixed(1) + 'px)';
      }
    }

    // 7. Kinetic Mask Lift + Redline Rule CTA (#cart)
    if (ctaRunway) {
      const sCta = step('cta', viewP(ctaRunway));
      if (reduced) {
        ctaRunway.classList.add('is-lit');
      } else {
        ctaRunway.classList.toggle('is-lit', sCta > 0.2);
        if (ctaBg) ctaBg.style.transform = 'translateY(' + ((sCta - 0.5) * -60).toFixed(1) + 'px)';
      }
    }

    if (moving) rafId = requestAnimationFrame(tick);
  }

  function schedule() {
    if (rafId === null) rafId = requestAnimationFrame(tick);
  }

  window.addEventListener('scroll', schedule, { passive: true });
  window.addEventListener('resize', schedule, { passive: true });
  schedule();
})();
