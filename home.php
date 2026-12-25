<?php
require_once "auth_check.php";   // only logged-in users can see this page
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="REVVY.IN — diecast cars, collector culture and automotive obsession.">
  <title>REVVY.IN — Small Cars. Big Obsession.</title>
  <link rel="stylesheet" href="assets/style.css?v=7">
  <link rel="stylesheet" href="assets/auth.css">
  <link rel="stylesheet" href="assets/home_scroll.css?v=3">
  <script type="module" src="https://ajax.googleapis.com/ajax/libs/model-viewer/3.5.0/model-viewer.min.js"></script>
</head>
<body>
  <header class="site-header">
    <a href="#home" class="logo">
    <img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
    <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
</a>
    <nav class="nav" id="mainNav">
      <a class="active" href="#home">Home</a>
      <a href="shop.php">Shop</a>
      <a href="ai/index.php">REVVY AI</a>
      <a href="garage/index.php">Collector's Garage</a>
      <a href="marketplace/index.php">Buy &amp; Sell</a>
      <a href="choice/index.php">Community</a>
    </nav>
    <div class="header-actions">
      <span class="hello">Hi, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
      <?php if (($_SESSION['role'] ?? '') === 'admin'): ?><a class="btn btn-primary" style="padding:8px 12px;font-size:10px;" href="admin/index.php">Admin</a><?php endif; ?>
      <a class="link" href="logout.php">Log out</a>
      <a href="wishlist.php" title="Wishlist" style="font-size:13px;font-weight:700;">♡</a>
      <a href="orders.php" title="My Orders" style="font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;">Orders</a>
      <a href="shop.php" aria-label="Shop">⌕</a>
      <a href="cart.php" aria-label="Shopping cart">♧ <span class="cart-count" id="cartCount"><?php echo array_sum($_SESSION["cart"] ?? []); ?></span></a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>
  <div class="header-progress" aria-hidden="true"><div class="header-progress-fill" id="progressFill"></div></div>

  <main class="home-scroll-main">
    <section class="video-hero" id="home">
      <video class="hero-video" autoplay muted loop playsinline poster="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1800&q=85">
        <source src="assets/hero-video.mp4" type="video/mp4">
      </video>
      <div class="video-overlay"></div>
      <div class="hero-topline"><span>THE COLLECTOR'S DESTINATION</span><span>EST. FOR THE OBSESSED</span></div>
      <div class="hero-content">
        <span class="eyebrow">DIECAST CULTURE • BUILT FOR COLLECTORS</span>
        <h1>SMALL CARS.<br><em>BIG OBSESSION.</em></h1>
        <p>Discover miniature machines, build your dream collection and connect with people who live and breathe automotive culture.</p>
        <div class="hero-buttons">
          <a class="btn btn-primary" href="shop.php">Explore collection <span>↗</span></a>
          <a class="btn btn-outline" href="garage/index.php">Enter the garage</a>
        </div>
      </div>
      <div class="hero-bottomline"><span>01 / COLLECT • CONNECT • REPEAT</span><a href="shop.php">SHOP THE COLLECTION ↓</a></div>
    </section>

    <div class="ticker"><div class="ticker-track">
      <span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b><span>BUILT FOR COLLECTORS</span><b>✦</b><span>SMALL CARS BIG OBSESSION</span><b>✦</b>
      <span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b><span>BUILT FOR COLLECTORS</span><b>✦</b><span>SMALL CARS BIG OBSESSION</span><b>✦</b>
      <span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b><span>BUILT FOR COLLECTORS</span><b>✦</b><span>SMALL CARS BIG OBSESSION</span><b>✦</b>
      <span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b><span>BUILT FOR COLLECTORS</span><b>✦</b><span>SMALL CARS BIG OBSESSION</span><b>✦</b>
    </div></div>

    <section class="orbit-runway" id="shop">
      <div class="orbit-sticky">
        <div class="orbit-head">
          <span class="eyebrow">YOUR NEXT OBSESSION STARTS HERE</span>
          <h2>EXPLORE THE <em>WORLD.</em></h2>
        </div>
        <div class="orbit-stage-3d" id="orbitStage">
          <a class="orb-card" href="shop.php">
            <img src="https://media.whichcar.com.au/uploads/2022/12/c8ebfae5-Hotwheels_hottest_wheels_on_earth_-_image003.jpg">
            <div class="visual-shade"></div><div class="visual-card-content"><span>01 / THE COLLECTION</span><h3>SHOP<br>DIECAST</h3><b>EXPLORE NOW ↗</b></div>
          </a>
          <a class="orb-card" href="ai/index.php">
            <img src="https://images.unsplash.com/photo-1486262715619-67b85e0b08d3?auto=format&fit=crop&w=900&q=85" alt="Automotive workshop">
            <div class="visual-shade"></div><div class="visual-card-content"><span>02 / SMART COLLECTING</span><h3>REVVY<br>AI</h3><b>MEET YOUR AI ↗</b></div>
          </a>
          <a class="orb-card" href="garage/index.php">
            <img src="https://m.media-amazon.com/images/I/71PI8QsnoRL._AC_UF1000,1000_QL80_.jpg" alt="Classic sports car">
            <div class="visual-shade"></div><div class="visual-card-content"><span>03 / YOUR PERSONAL SPACE</span><h3>COLLECTOR'S<br>GARAGE</h3><b>VIEW GARAGE ↗</b></div>
          </a>
          <a class="orb-card" href="marketplace/index.php">
            <img src="https://www.stmdiecast.com/cdn/shop/articles/202bbe75-09f3-465f-85b7-632b0026fc45.webp?v=1791772446&width=1100" alt="Sports car detail">
            <div class="visual-shade"></div><div class="visual-card-content"><span>04 / THE MARKETPLACE</span><h3>BUY<br>&amp; SELL</h3><b>START TRADING ↗</b></div>
          </a>
        </div>
        <div class="orb-index-strip">
          <button type="button" class="orb-dot active" data-orb="0" aria-label="Show Shop Diecast"></button>
          <button type="button" class="orb-dot" data-orb="1" aria-label="Show REVVY AI"></button>
          <button type="button" class="orb-dot" data-orb="2" aria-label="Show Collector's Garage"></button>
          <button type="button" class="orb-dot" data-orb="3" aria-label="Show Buy and Sell"></button>
        </div>
      </div>
    </section>

    <section class="ai-runway" id="revvy-ai">
      <div class="ai-sticky">
        <div class="scanner-frame" id="scannerFrame">
          <img id="scannerImg" src="assets\image-aii.png" alt="REVVY AI collector companion">
          <div class="scanner-wash" id="scannerWash"></div>
          <div class="scanner-beam" id="scannerBeam"></div>
          <div class="scan-tag t1" id="scanT1">CASTING MATCH</div>
          <div class="scan-tag t2" id="scanT2">1:64 SCALE • MINT</div>
          <div class="scan-tag t3" id="scanT3">VALUE &amp; RARITY INDEXED</div>
        </div>
        <div class="ai-copy">
          <span class="eyebrow">MEET YOUR NEW COLLECTING PARTNER</span>
          <h2>COLLECT<br>SMARTER WITH<br><em>REVVY AI.</em></h2>
          <p class="ai-scrub-copy" id="aiCopy">Need help identifying a model, learning about a casting or organising your collection? Your collector companion is just a conversation away.</p>
          <a class="text-link" href="ai/index.php">DISCOVER REVVY AI ↗</a>
        </div>
      </div>
    </section>

    <section class="acc-runway" id="products">
      <div class="acc-sticky">
        <div class="acc-head">
          <div><span class="eyebrow">HANDPICKED FOR YOUR SHELF</span><h2>FEATURED <em>FINDS.</em></h2></div>
          <p>A few machines to get your collection moving. Add your favourites to your cart.</p>
        </div>
        <div class="accordion" id="accordion">
          <a class="acc-panel is-open" href="shop.php?category=Hotwheels">
            <span class="acc-num">01</span>
            <img src="assets/hot.jpeg" alt="Hotwheels diecast">
            <div class="visual-shade"></div><span class="acc-vert-label">HOTWHEELS</span>
            <div class="acc-content"><span>MAINLINES &bull; SILVER &bull; PREMIUM &bull; TRANSPORT</span><h3>HOTWHEELS</h3><b>EXPLORE LINEUP ↗</b></div>
          </a>
          <a class="acc-panel" href="shop.php?category=Majorette">
            <span class="acc-num">02</span>
            <img src="assets/mj.jpeg" alt="Majorette diecast">
            <div class="visual-shade"></div><span class="acc-vert-label">MAJORETTE</span>
            <div class="acc-content"><span>DETAILED DIECAST</span><h3>MAJORETTE</h3><b>SHOP MAJORETTE ↗</b></div>
          </a>
          <a class="acc-panel" href="shop.php?category=CCA">
            <span class="acc-num">03</span>
            <img src="assets/cca.jpeg" alt="CCA diecast">
            <div class="visual-shade"></div><span class="acc-vert-label">CCA</span>
            <div class="acc-content"><span>COLLECTOR CASTINGS</span><h3>CCA</h3><b>SHOP CCA ↗</b></div>
          </a>
          <a class="acc-panel" href="shop.php?category=Mini+GT">
            <span class="acc-num">04</span>
            <img src="assets/gt.jpeg" alt="Mini GT diecast">
            <div class="visual-shade"></div><span class="acc-vert-label">MINI GT</span>
            <div class="acc-content"><span>TRUE 1:64 SCALE</span><h3>MINI GT</h3><b>SHOP MINI GT ↗</b></div>
          </a>
        </div>
        <div style="text-align:center;margin-top:24px"><a class="btn btn-primary" href="shop.php">View all diecast models ↗</a></div>
      </div>
    </section>

    <section class="garage-runway" id="garage">
      <div class="garage-sticky" id="garageSticky">
        <div class="garage-3d-copy">
          <span class="eyebrow">MORE THAN A COLLECTION</span>
          <h3>YOUR GARAGE.<br>YOUR STORY.</h3>
          <p>Keep track of your miniature fleet, show off your favourite finds and build a collection that reflects your passion.</p>
          <div class="g-telemetry">
            <div class="g-box"><span>Orbit</span><strong id="telOrbit">35°</strong></div>
            <div class="g-box"><span>Elevation</span><strong id="telElev">15°</strong></div>
            <div class="g-box"><span>Scale</span><strong>1:64</strong></div>
          </div>
          <a class="btn btn-primary" href="garage/index.php">Build your garage ↗</a>
        </div>
        <div class="garage-3d-stage" aria-label="Interactive 360 degree 3D Nissan Skyline GT-R R34">
          <?php if (is_file(__DIR__ . '/assets/models/nissan_skyline_r34_gt-r.glb')): ?>
            <model-viewer
              id="garageModelViewer"
              src="assets/models/nissan_skyline_r34_gt-r.glb"
              alt="Blue Nissan Skyline GT-R R34 1:64 3D model"
              auto-rotate
              rotation-per-second="20deg"
              camera-controls
              disable-zoom
              disable-pan
              touch-action="pan-y"
              shadow-intensity="1"
              exposure="1.15"
              environment-image="neutral"
              camera-orbit="35deg 75deg auto"
              interaction-prompt="none"
              style="width:100%;height:100%;background:transparent;--poster-color:transparent;"
            ></model-viewer>
            <span class="garage-3d-badge">360° 3D &bull; SCROLL OR DRAG</span>
          <?php else: ?>
            <div class="garage-3d-fallback">
              <strong>3D Model Not Found</strong>
              <p>Place <code>nissan_skyline_r34_gt-r.glb</code> inside <code>assets/models/</code> to enable the interactive 360° viewer.</p>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="mkt-section" id="marketplace">
      <div class="mkt-ghost-row top" id="mktGhostTop">FIND IT • TRADE IT • LOVE IT •</div>
      <div class="mkt-ghost-row bot" id="mktGhostBot">• BUY • SELL • COLLECT • REPEAT</div>
      <div class="mkt-grid">
        <div class="mkt-copy">
          <span class="eyebrow">THE COLLECTOR MARKETPLACE</span>
          <h2>FIND IT.<br>TRADE IT.<br><em class="love-underline" id="loveWord">LOVE IT.</em></h2>
          <p>Looking for that missing piece? Have a duplicate ready for a new home? Connect with fellow collectors and keep the passion moving.</p>
          <a class="text-link" href="marketplace/index.php">EXPLORE BUY &amp; SELL ↗</a>
        </div>
        <div class="blade-frame" id="bladeFrame"><img id="bladeImg" src="https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=1200&q=85" alt="Automotive marketplace"></div>
      </div>
    </section>

    <section class="community-section" id="community">
      <div class="section-heading">
        <div><span class="eyebrow">A COMMUNITY WITH PETROL IN ITS VEINS</span><h2>MADE FOR THE <em>OBSESSED.</em></h2></div>
        <p>Whether you collect one model or hundreds, there's a place for you here.</p>
      </div>
      <div class="community-slab" id="communitySlab">
        <div style="position:relative;z-index:2;"><h3>THE BEST PART OF<br>COLLECTING IS SHARING.</h3><p>Show your collection, discover other garages and celebrate the tiny details that make every model special.</p><a class="btn btn-primary" href="choice/index.php">Join the community ↗</a></div>
        <div class="community-stamp" id="communityStamp">01<span>/</span>01<small>ONE PASSION. MANY STORIES.</small></div>
      </div>
    </section>

    <section class="cta-runway" id="cart">
      <div class="cta-sticky">
        <img class="cta-bg" id="ctaBg" src="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=1800&q=85" alt="Collector sports car background">
        <div class="cta-inner">
          <span class="eyebrow">READY TO ADD TO YOUR COLLECTION?</span>
          <h2>
            <span class="cta-line-mask"><span>LET'S <em>REV</em></span></span>
            <span class="cta-line-mask"><span>THINGS UP.</span></span>
          </h2>
          <div class="cta-btn-wrap">
            <a class="btn btn-primary" href="shop.php">Start exploring ↗</a>
          </div>
        </div>
        <div class="cta-redline" aria-hidden="true"></div>
      </div>
    </section>
  </main>

  <footer>
    <div><a class="brand" href="#home">REVVY<span>.</span><small>IN</small></a><p>Small cars. Big obsession.</p></div>
    <div><a href="shop.php">Shop</a><a href="ai/index.php">REVVY AI</a><a href="garage/index.php">Garage</a><a href="marketplace/index.php">Buy &amp; Sell</a><a href="choice/index.php">Community</a><a href="choice/index.php#terms">Terms &amp; Policy</a></div>
    <small>© 2026 REVVY.IN. Made for collectors.</small>
  </footer>
  <script src="assets/app.js?v=3"></script>
  <script src="assets/home_scroll.js?v=2" defer></script>
</body>
</html>