<?php
require_once __DIR__ . '/../db.php';
if (!isset($_SESSION['user_id'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/catalog.php';
require_once __DIR__ . '/history.php';

$userId = (int)$_SESSION['user_id'];
revvy_ai_ensure_tables($conn);

$catalogCount = 0;
try {
    $catalogCount = count(load_catalog_from_db($conn, CATALOG_PATH));
} catch (Throwable $e) {
    $catalogCount = 0;
}

$conversations = revvy_ai_list_conversations($conn, $userId);
$activeConvId = (int)($_SESSION['revvy_active_conversation_id'] ?? 0);
if ($activeConvId > 0) {
    $found = revvy_ai_get_conversation($conn, $activeConvId, $userId);
    if ($found === null) {
        $activeConvId = 0;
    }
}
if ($activeConvId === 0 && !empty($conversations)) {
    $activeConvId = (int)$conversations[0]['conversation_id'];
    $_SESSION['revvy_active_conversation_id'] = $activeConvId;
}

$initialMessages = $activeConvId > 0 ? revvy_ai_get_messages($conn, $activeConvId, $userId) : [];

$apiConfigured = GEMINI_API_KEY !== '';
$cartCount = array_sum($_SESSION['cart'] ?? []);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>REVVY AI — Collector Assistant | REVVY.IN</title>
  <link rel="stylesheet" href="../assets/style.css?v=7">
  <link rel="stylesheet" href="../assets/auth.css?v=2">
  <link rel="stylesheet" href="assets/ai.css?v=7">
</head>
<body>
  <header class="site-header">
    <a href="../home.php" class="logo">
      <img src="../assets/revvy-logo.png" alt="REVVY Logo" class="logo-image">
      <span class="logo-revvy">Revvy</span><span class="logo-in">.in</span>
    </a>
    <nav class="nav" id="mainNav">
      <a href="../home.php">Home</a>
      <a href="../shop.php">Shop</a>
      <a class="active" href="index.php">REVVY AI</a>
      <a href="../garage/index.php">Collector's Garage</a>
      <a href="../marketplace/index.php">Buy &amp; Sell</a>
      <a href="../choice/index.php">Community</a>
    </nav>
    <div class="header-actions">
      <span class="hello">Hi, <?php echo htmlspecialchars($_SESSION['full_name'] ?? 'Collector', ENT_QUOTES, 'UTF-8'); ?></span>
      <?php if (($_SESSION['role'] ?? '') === 'admin'): ?><a class="link" style="color:var(--red);" href="../admin/index.php">Admin</a><?php endif; ?>
      <a class="link" href="../logout.php">Log out</a>
      <a href="../wishlist.php" title="Wishlist" style="font-size:13px;font-weight:700;">♡</a>
      <a class="link" href="../orders.php">Orders</a>
      <a href="../cart.php" aria-label="Shopping cart">♧ <span class="cart-count"><?php echo (int)$cartCount; ?></span></a>
    </div>
    <button class="menu-toggle" id="menuToggle" aria-label="Toggle navigation">☰</button>
  </header>

  <main class="ai-workspace">
    <aside class="ai-sidebar" id="aiSidebar">
      <div class="sidebar-top">
        <button type="button" id="newChatBtn" class="btn-new-chat">+ New Chat</button>
      </div>
      <div class="sidebar-label">Chat History</div>
      <div id="historyList" class="history-list" aria-label="Chat history"></div>
    </aside>

    <section class="chat-shell">
      <?php if (!$apiConfigured): ?>
      <div class="config-banner" role="alert">
        <strong>API Key Missing:</strong> Set <code>GEMINI_API_KEY</code> in <code>ai/.env</code> to enable AI responses.
      </div>
      <?php endif; ?>

      <div class="chat-topbar">
        <div class="chat-topbar-left">
          <button type="button" id="historyToggleBtn" class="btn-history-toggle" aria-label="Toggle chat history">☰ History</button>
          <div>
            <span class="eyebrow">SMART COLLECTING • FULL AI ASSISTANT</span>
            <h1>REVVY <em>AI.</em></h1>
          </div>
        </div>
        <div class="header-meta">
          <span class="meta-pill"><?php echo (int)$catalogCount; ?> Store Models</span>
          <span class="meta-pill"><?php echo htmlspecialchars(MODEL_NAME, ENT_QUOTES, 'UTF-8'); ?></span>
          <button type="button" id="resetBtn" class="btn-reset">New Chat</button>
        </div>
      </div>

      <section id="chatMessages" class="chat-messages" aria-live="polite"></section>

      <form id="chatForm" class="chat-composer" enctype="multipart/form-data">
        <div id="imagePreviewBar" class="image-preview-bar hidden" aria-label="Selected photos"></div>
        <div class="composer-row">
          <label class="upload-btn" for="imageInput" title="Upload up to 5 photos">
            <input type="file" id="imageInput" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple hidden>
            <span>📷 Photos</span>
          </label>
          <input
            type="text"
            id="messageInput"
            name="message"
            placeholder="Ask anything — diecast models, valuations, comparisons, store stock, or upload up to 5 photos..."
            autocomplete="off"
          >
          <button type="submit" id="sendBtn" class="btn-send">Send ↗</button>
        </div>
      </form>
    </section>
  </main>

  <script>
    window.REVVY_AI_INIT = {
      activeConversationId: <?php echo (int)$activeConvId; ?>,
      conversations: <?php echo json_encode($conversations, JSON_UNESCAPED_UNICODE); ?>,
      messages: <?php echo json_encode($initialMessages, JSON_UNESCAPED_UNICODE); ?>
    };
  </script>
  <script src="../assets/app.js?v=2"></script>
  <script src="assets/ai.js?v=7"></script>
</body>
</html>
