const chatForm = document.getElementById("chatForm");
const messageInput = document.getElementById("messageInput");
const imageInput = document.getElementById("imageInput");
const imagePreviewBar = document.getElementById("imagePreviewBar");
const chatMessages = document.getElementById("chatMessages");
const sendBtn = document.getElementById("sendBtn");
const resetBtn = document.getElementById("resetBtn");
const newChatBtn = document.getElementById("newChatBtn");
const historyList = document.getElementById("historyList");
const aiSidebar = document.getElementById("aiSidebar");
const historyToggleBtn = document.getElementById("historyToggleBtn");

const MAX_AI_IMAGES = 5;

const initState = window.REVVY_AI_INIT || {
  activeConversationId: 0,
  conversations: [],
  messages: [],
};

let activeConversationId = Number(initState.activeConversationId || 0);
let conversations = Array.isArray(initState.conversations) ? initState.conversations : [];
let selectedFiles = [];

function escapeHtml(text) {
  const div = document.createElement("div");
  div.textContent = text;
  return div.innerHTML;
}

function formatText(text) {
  let html = escapeHtml(text);
  html = html.replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>");
  html = html.replace(/`([^`]+)`/g, "<code>$1</code>");
  html = html
    .split(/\n{2,}/)
    .map((block) => `<p>${block.replace(/\n/g, "<br>")}</p>`)
    .join("");
  return html;
}

function renderProductCards(products) {
  if (!products || !products.length) return "";
  const cards = products
    .map((p) => {
      const thumb = p.image_path
        ? `<img src="${escapeHtml(p.image_path)}" alt="${escapeHtml(p.name)}">`
        : `<span>${escapeHtml(p.scale || "DIECAST")}</span>`;
      const stockClass = p.in_stock ? "stock-in" : "stock-out";
      const stockLabel = p.in_stock ? `In stock (${p.stock})` : "Out of stock";
      const titleHtml = p.from_db
        ? `<a href="../product.php?id=${encodeURIComponent(p.id)}" style="text-decoration:underline;">${escapeHtml(p.name)}</a>`
        : escapeHtml(p.name);
      return `
        <article class="product-card">
          <div class="product-thumb">${thumb}</div>
          <span class="product-brand">${escapeHtml(p.brand)} • ${escapeHtml(p.scale)}</span>
          <div class="product-title">${titleHtml}</div>
          <div class="product-meta">${escapeHtml(p.category)}${p.color ? " • " + escapeHtml(p.color) : ""}</div>
          <div class="product-footer">
            <span class="product-price">₹${Number(p.price).toLocaleString("en-IN")}</span>
            <span class="stock-badge ${stockClass}">${stockLabel}</span>
          </div>
        </article>
      `;
    })
    .join("");
  return `<div class="product-cards">${cards}</div>`;
}

function appendMessage({ role, text, products = [], imageUrl = null, imageUrls = [], isError = false, onRetry = null }) {
  const wrapper = document.createElement("div");
  wrapper.className = `msg msg-${role}` + (isError ? " msg-error" : "");

  const avatar = document.createElement("div");
  avatar.className = "msg-avatar";
  avatar.textContent = role === "user" ? "YOU" : "AI";

  const body = document.createElement("div");
  body.className = "msg-body";

  let inner = "";
  const urls = Array.isArray(imageUrls) && imageUrls.length
    ? imageUrls
    : (imageUrl ? [imageUrl] : []);

  if (urls.length === 1) {
    inner += `<img class="uploaded-img" src="${escapeHtml(urls[0])}" alt="Uploaded photo">`;
  } else if (urls.length > 1) {
    const imgsHtml = urls
      .map((u) => `<img class="uploaded-img-grid-item" src="${escapeHtml(u)}" alt="Uploaded photo">`)
      .join("");
    inner += `<div class="uploaded-img-grid">${imgsHtml}</div>`;
  }

  inner += formatText(text);
  if (products && products.length) {
    inner += renderProductCards(products);
  }
  body.innerHTML = inner;

  if (isError && typeof onRetry === "function") {
    const retryRow = document.createElement("div");
    retryRow.className = "retry-row";
    const retryBtn = document.createElement("button");
    retryBtn.type = "button";
    retryBtn.className = "btn-retry";
    retryBtn.textContent = "↻ Retry";
    retryBtn.addEventListener("click", () => {
      wrapper.remove();
      onRetry();
    });
    retryRow.appendChild(retryBtn);
    body.appendChild(retryRow);
  }

  wrapper.appendChild(avatar);
  wrapper.appendChild(body);
  chatMessages.appendChild(wrapper);
  chatMessages.scrollTop = chatMessages.scrollHeight;
  return wrapper;
}

function showWelcomeMessage() {
  chatMessages.innerHTML = "";
  appendMessage({
    role: "assistant",
    text: "Welcome to **REVVY AI**! Ask me anything about diecast cars, model comparisons, valuations, collecting tips, revvy.in store stock, or upload up to 5 photos at once.",
  });
}

function renderMessagesList(messages) {
  chatMessages.innerHTML = "";
  if (!messages || !messages.length) {
    showWelcomeMessage();
    return;
  }
  messages.forEach((m) => {
    appendMessage({
      role: m.role,
      text: m.text,
      products: m.products || [],
      imageUrl: m.image_url || null,
      imageUrls: Array.isArray(m.image_urls) ? m.image_urls : [],
    });
  });
}

function formatShortDate(ts) {
  if (!ts) return "";
  const d = new Date(ts.replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return ts;
  return d.toLocaleDateString("en-IN", { day: "numeric", month: "short" });
}

function renderHistorySidebar() {
  if (!historyList) return;
  if (!conversations.length) {
    historyList.innerHTML = `<div class="history-empty">No saved chats yet.<br>Start a conversation below.</div>`;
    return;
  }

  historyList.innerHTML = "";
  conversations.forEach((c) => {
    const item = document.createElement("div");
    item.className = "history-item" + (Number(c.conversation_id) === activeConversationId ? " active" : "");

    const main = document.createElement("div");
    main.className = "history-item-main";
    main.innerHTML = `
      <div class="history-title">${escapeHtml(c.title || "New Chat")}</div>
      <div class="history-meta">${formatShortDate(c.updated_at)} • ${Number(c.message_count || 0)} msgs</div>
    `;
    main.addEventListener("click", () => loadConversation(Number(c.conversation_id)));

    const delBtn = document.createElement("button");
    delBtn.type = "button";
    delBtn.className = "history-del";
    delBtn.title = "Delete chat";
    delBtn.textContent = "×";
    delBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      deleteConversation(Number(c.conversation_id));
    });

    item.appendChild(main);
    item.appendChild(delBtn);
    historyList.appendChild(item);
  });
}

async function loadConversation(convId) {
  try {
    const res = await fetch(`api.php?action=messages&conversation_id=${encodeURIComponent(convId)}`);
    const data = await res.json();
    if (!res.ok || data.error) return;
    activeConversationId = convId;
    renderHistorySidebar();
    renderMessagesList(data.messages || []);
    if (aiSidebar) aiSidebar.classList.remove("open");
  } catch (err) {
    // Ignore transient errors
  }
}

async function startNewChat() {
  await fetch("api.php?action=new", { method: "POST" });
  activeConversationId = 0;
  renderHistorySidebar();
  showWelcomeMessage();
  if (aiSidebar) aiSidebar.classList.remove("open");
  messageInput.focus();
}

async function deleteConversation(convId) {
  try {
    await fetch("api.php?action=delete", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ conversation_id: convId }),
    });
    conversations = conversations.filter((c) => Number(c.conversation_id) !== convId);
    if (activeConversationId === convId) {
      if (conversations.length) {
        await loadConversation(Number(conversations[0].conversation_id));
      } else {
        activeConversationId = 0;
        renderHistorySidebar();
        showWelcomeMessage();
      }
    } else {
      renderHistorySidebar();
    }
  } catch (err) {
    // Ignore
  }
}

function renderSelectedPreviews() {
  if (!imagePreviewBar) return;
  imagePreviewBar.innerHTML = "";
  if (!selectedFiles.length) {
    imagePreviewBar.classList.add("hidden");
    return;
  }

  selectedFiles.forEach((file, idx) => {
    const chip = document.createElement("div");
    chip.className = "preview-chip";

    const img = document.createElement("img");
    img.src = URL.createObjectURL(file);
    img.alt = file.name;

    const rm = document.createElement("button");
    rm.type = "button";
    rm.className = "preview-chip-remove";
    rm.title = `Remove ${file.name}`;
    rm.textContent = "×";
    rm.addEventListener("click", () => {
      selectedFiles.splice(idx, 1);
      renderSelectedPreviews();
    });

    chip.appendChild(img);
    chip.appendChild(rm);
    imagePreviewBar.appendChild(chip);
  });

  const countNote = document.createElement("span");
  countNote.className = "preview-count";
  countNote.textContent = `${selectedFiles.length}/${MAX_AI_IMAGES}`;
  imagePreviewBar.appendChild(countNote);

  imagePreviewBar.classList.remove("hidden");
}

function clearSelectedImages() {
  selectedFiles = [];
  if (imageInput) imageInput.value = "";
  renderSelectedPreviews();
}

imageInput.addEventListener("change", () => {
  const incoming = Array.from(imageInput.files || []);
  for (const f of incoming) {
    if (selectedFiles.length >= MAX_AI_IMAGES) break;
    selectedFiles.push(f);
  }
  imageInput.value = "";
  renderSelectedPreviews();
});

if (resetBtn) resetBtn.addEventListener("click", startNewChat);
if (newChatBtn) newChatBtn.addEventListener("click", startNewChat);
if (historyToggleBtn && aiSidebar) {
  historyToggleBtn.addEventListener("click", () => {
    aiSidebar.classList.toggle("open");
  });
}

async function sendChatRequest(message, imageFiles, convIdSnapshot) {
  const formData = new FormData();
  formData.append("message", message);
  formData.append("conversation_id", String(convIdSnapshot));
  if (Array.isArray(imageFiles)) {
    imageFiles.forEach((f) => {
      formData.append("images[]", f);
    });
  }

  sendBtn.disabled = true;
  const loadingEl = appendMessage({ role: "assistant", text: "Thinking..." });

  try {
    const res = await fetch("api.php?action=chat", { method: "POST", body: formData });
    const data = await res.json();
    loadingEl.remove();

    if (!res.ok || data.error) {
      appendMessage({
        role: "assistant",
        text: data.error || "Something went wrong. Please try again.",
        isError: true,
        onRetry: () => sendChatRequest(message, imageFiles, convIdSnapshot),
      });
    } else {
      if (data.conversation_id) {
        activeConversationId = Number(data.conversation_id);
      }
      if (Array.isArray(data.conversations)) {
        conversations = data.conversations;
        renderHistorySidebar();
      }
      appendMessage({
        role: "assistant",
        text: data.reply,
        products: data.products || [],
      });
    }
  } catch (err) {
    loadingEl.remove();
    appendMessage({
      role: "assistant",
      text: "Network error: unable to reach the Revvy AI server.",
      isError: true,
      onRetry: () => sendChatRequest(message, imageFiles, convIdSnapshot),
    });
  } finally {
    sendBtn.disabled = false;
    messageInput.focus();
  }
}

chatForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  const message = messageInput.value.trim();
  const filesSnapshot = selectedFiles.slice();

  if (!message && !filesSnapshot.length) return;

  const previewUrls = filesSnapshot.map((f) => URL.createObjectURL(f));
  appendMessage({
    role: "user",
    text: message || (filesSnapshot.length > 1 ? "Identify these diecast cars." : "Identify this diecast car."),
    imageUrls: previewUrls,
  });

  const convIdSnapshot = activeConversationId;
  messageInput.value = "";
  clearSelectedImages();
  await sendChatRequest(message, filesSnapshot, convIdSnapshot);
});

// Initial render on page load
renderHistorySidebar();
renderMessagesList(initState.messages);
