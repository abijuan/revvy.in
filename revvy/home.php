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
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/auth.css">
</head>
<body>
  <header class="site-header">
    <a href="#home" class="logo">
    <img src="assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
    <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
</a>
    <nav class="nav" id="mainNav">
      <a class="active" href="#home">Home</a>
      <a href="#shop">Shop</a>
      <a href="#revvy-ai">REVVY AI</a>
      <a href="#garage">Collector's Garage</a>
      <a href="#marketplace">Buy &amp; Sell</a>
      <a href="#community">Community</a>
    </nav>
    <div class="header-actions">
      <span class="hello">Hi, <?php echo htmlspecialchars($_SESSION['full_name']); ?></span>
      <a class="link" href="logout.php">Log out</a>
      <a href="#shop" aria-label="Search">⌕</a>
      <a href="#cart" aria-label="Shopping cart">♧ <span class="cart-count" id="cartCount">0</span></a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>

  <main>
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
          <a class="btn btn-primary" href="#shop">Explore collection <span>↗</span></a>
          <a class="btn btn-outline" href="#garage">Enter the garage</a>
        </div>
      </div>
      <div class="hero-bottomline"><span>01 / COLLECT • CONNECT • REPEAT</span><a href="#shop">SCROLL TO EXPLORE ↓</a></div>
    </section>

    <div class="ticker"><div class="ticker-track">
      <span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b><span>BUILT FOR COLLECTORS</span><b>✦</b><span>SMALL CARS BIG OBSESSION</span><b>✦</b><span>COLLECT WHAT YOU LOVE</span><b>✦</b><span>CHASE THE RARE</span><b>✦</b>
    </div></div>

    <section class="section" id="shop">
      <div class="section-heading reveal-on-scroll">
        <div><span class="eyebrow">YOUR NEXT OBSESSION STARTS HERE</span><h2>EXPLORE THE <em>WORLD.</em></h2></div>
        <p>From your first diecast to the rarest chase piece, find something worth making room for.</p>
      </div>
      <div class="visual-grid">
        <a class="visual-card reveal-on-scroll" href="#products">
          <img src="https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=900&q=85" alt="Red performance car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>01 / THE COLLECTION</span><h3>SHOP<br>DIECAST</h3><b>EXPLORE NOW ↗</b></div>
        </a>
        <a class="visual-card reveal-on-scroll" href="#revvy-ai">
          <img src="https://images.unsplash.com/photo-1486262715619-67b85e0b08d3?auto=format&fit=crop&w=900&q=85" alt="Automotive workshop">
          <div class="visual-shade"></div><div class="visual-card-content"><span>02 / SMART COLLECTING</span><h3>REVVY<br>AI</h3><b>MEET YOUR AI ↗</b></div>
        </a>
        <a class="visual-card reveal-on-scroll" href="#garage">
          <img src="https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=900&q=85" alt="Classic sports car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>03 / YOUR PERSONAL SPACE</span><h3>COLLECTOR'S<br>GARAGE</h3><b>VIEW GARAGE ↗</b></div>
        </a>
        <a class="visual-card reveal-on-scroll" href="#marketplace">
          <img src="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=900&q=85" alt="Sports car detail">
          <div class="visual-shade"></div><div class="visual-card-content"><span>04 / THE MARKETPLACE</span><h3>BUY<br>&amp; SELL</h3><b>START TRADING ↗</b></div>
        </a>
      </div>
    </section>

    <section class="marquee-feature" id="revvy-ai">
      <div class="marquee-image"><img src="assets/image-ai.png"></div>
      <div class="marquee-copy reveal-on-scroll">
        <span class="eyebrow">MEET YOUR NEW COLLECTING PARTNER</span>
        <h2>COLLECT<br>SMARTER WITH<br><em>REVVY AI.</em></h2>
        <p>Need help identifying a model, learning about a casting or organising your collection? Your collector companion is just a conversation away.</p>
        <a class="text-link" href="#community">DISCOVER REVVY AI ↗</a>
      </div>
    </section>

    <section class="section" id="products">
      <div class="section-heading reveal-on-scroll">
        <div><span class="eyebrow">HANDPICKED FOR YOUR SHELF</span><h2>FEATURED <em>FINDS.</em></h2></div>
        <p>A few machines to get your collection moving. Add your favourites to your cart.</p>
      </div>
      <div class="visual-grid product-showcase">
        <article class="visual-card reveal-on-scroll">
          <img src="https://images.unsplash.com/photo-1552519507-da3b142c6e3d?auto=format&fit=crop&w=900&q=85" alt="Red sports car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>PERFORMANCE SERIES</span><h3>THE REDLINE</h3><b>COLLECTOR FAVOURITE</b></div>
        </article>
        <article class="visual-card reveal-on-scroll">
          <img src="https://images.unsplash.com/photo-1503376780353-7e6692767b70?auto=format&fit=crop&w=900&q=85" alt="Silver sports car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>STREET LEGENDS</span><h3>THE ICON</h3><b>TIMELESS DESIGN</b></div>
        </article>
        <article class="visual-card reveal-on-scroll">
          <img src="https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=900&q=85" alt="Classic car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>CLASSIC COLLECTION</span><h3>THE CLASSIC</h3><b>MADE TO BE DISPLAYED</b></div>
        </article>
        <article class="visual-card reveal-on-scroll">
          <img src="https://images.unsplash.com/photo-1511919884226-fd3cad34687c?auto=format&fit=crop&w=900&q=85" alt="Luxury car">
          <div class="visual-shade"></div><div class="visual-card-content"><span>LIMITED EDITION</span><h3>THE RARE ONE</h3><b>FIND YOUR CHASE</b></div>
        </article>
      </div>
    </section>

    <section class="section" id="garage">
      <div class="community-panel reveal-on-scroll">
        <div><span class="eyebrow">MORE THAN A COLLECTION</span><h3>YOUR GARAGE.<br>YOUR STORY.</h3><p>Keep track of your miniature fleet, show off your favourite finds and build a collection that reflects your passion.</p><a class="btn btn-primary" href="#community">Build your garage ↗</a></div>
        <div class="community-stamp">REV<span>VY</span><small>COLLECTOR CULTURE</small></div>
      </div>
    </section>

    <section class="marquee-feature" id="marketplace">
      <div class="marquee-copy reveal-on-scroll">
        <span class="eyebrow">THE COLLECTOR MARKETPLACE</span>
        <h2>FIND IT.<br>TRADE IT.<br><em>LOVE IT.</em></h2>
        <p>Looking for that missing piece? Have a duplicate ready for a new home? Connect with fellow collectors and keep the passion moving.</p>
        <a class="text-link" href="#community">EXPLORE BUY &amp; SELL ↗</a>
      </div>
      <div class="marquee-image"><img src="https://images.unsplash.com/photo-1492144534655-ae79c964c9d7?auto=format&fit=crop&w=1200&q=85" alt="Automotive marketplace"></div>
    </section>

    <section class="section" id="community">
      <div class="section-heading reveal-on-scroll">
        <div><span class="eyebrow">A COMMUNITY WITH PETROL IN ITS VEINS</span><h2>MADE FOR THE <em>OBSESSED.</em></h2></div>
        <p>Whether you collect one model or hundreds, there's a place for you here.</p>
      </div>
      <div class="community-panel reveal-on-scroll">
        <div><h3>THE BEST PART OF<br>COLLECTING IS SHARING.</h3><p>Show your collection, discover other garages and celebrate the tiny details that make every model special.</p><a class="btn btn-primary" href="mailto:hello@revvy.in">Join the community ↗</a></div>
        <div class="community-stamp">01<span>/</span>01<small>ONE PASSION. MANY STORIES.</small></div>
      </div>
    </section>

    <section class="final-cta" id="cart">
      <span class="eyebrow">READY TO ADD TO YOUR COLLECTION?</span>
      <h2>LET'S <em>REV</em><br>THINGS UP.</h2>
      <a class="btn btn-primary" href="#shop">Start exploring ↗</a>
    </section>
  </main>

  <footer>
    <div><a class="brand" href="#home">REVVY<span>.</span><small>IN</small></a><p>Small cars. Big obsession.</p></div>
    <div><a href="#shop">Shop</a><a href="#revvy-ai">REVVY AI</a><a href="#garage">Garage</a><a href="#marketplace">Buy &amp; Sell</a></div>
    <small>© 2026 REVVY.IN. Made for collectors.</small>
  </footer>
  <script src="assets/app.js"></script>
</body>
</html>
