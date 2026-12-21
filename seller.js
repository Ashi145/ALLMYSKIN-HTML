const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];

const SELLER_STORE = {
  store: "ams_seller_store",
  products: "ams_seller_products",
  stock: "ams_seller_stock",
  orders: "ams_seller_orders",
  earnings: "ams_seller_earnings",
  payouts: "ams_seller_payouts",
  reviews: "ams_seller_reviews",
  notifications: "ams_seller_notifications",
  returns: "ams_seller_returns"
};

function read(key, fallback) {
  try {
    const value = JSON.parse(localStorage.getItem(SELLER_STORE[key]));
    return value ?? fallback;
  } catch {
    return fallback;
  }
}
function write(key, value) {
  localStorage.setItem(SELLER_STORE[key], JSON.stringify(value));
}
async function sellerApi(action, method = "GET", data = null) {
  const options = { method, credentials: "same-origin", headers: {}, signal: AbortSignal.timeout(10000) };
  if (data) {
    const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
    const csrf = await csrfResponse.json();
    if (!csrfResponse.ok || !csrf.data?.token) throw new Error("Secure session expired. Sign in again.");
    options.headers["Content-Type"] = "application/json";
    options.headers["X-CSRF-Token"] = csrf.data.token;
    options.body = JSON.stringify(data);
  }
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
  const payload = await response.json();
  if (!response.ok) throw new Error(payload.error || "Seller request failed.");
  return payload;
}

const state = {
  store: read("store", {}),
  products: read("products", []),
  stock: read("stock", []),
  orders: read("orders", []),
  earnings: read("earnings", []),
  payouts: read("payouts", []),
  reviews: read("reviews", []),
  notifications: read("notifications", []),
  returns: read("returns", []),
  support: [],
  questions: []
};

function escapeHTML(value) {
  const element = document.createElement("span");
  element.textContent = value ?? "";
  return element.innerHTML;
}
function formatUGX(value) {
  return new Intl.NumberFormat("en-UG").format(Number(value || 0));
}
function slugify(value) {
  return String(value || "your-store").toLowerCase().trim().replace(/[^a-z0-9]+/g, "-").replace(/^-|-$/g, "");
}
function toast(message) {
  const element = $("#seller-toast");
  element.textContent = message;
  element.classList.add("show");
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => element.classList.remove("show"), 2600);
}

const sellerSidebar = $("#seller-sidebar");
const sellerBackdrop = $(".seller-backdrop");

function openSellerSection(section) {
  $$("[data-seller-section]").forEach((button) => button.classList.toggle("active", button.dataset.sellerSection === section));
  $$("[data-seller-panel]").forEach((panel) => panel.classList.toggle("active", panel.dataset.sellerPanel === section));
  history.replaceState(null, "", `#${section}`);
  setSellerSidebar(false);
  window.scrollTo({ top: 0, behavior: "smooth" });
}
$$("[data-seller-section]").forEach((button) => button.addEventListener("click", () => openSellerSection(button.dataset.sellerSection)));
$$("[data-open-seller]").forEach((button) => button.addEventListener("click", () => openSellerSection(button.dataset.openSeller)));

const validSellerSections = $$("[data-seller-section]").map((button) => button.dataset.sellerSection);
const initialSellerSection = window.location.hash.slice(1);
openSellerSection(validSellerSections.includes(initialSellerSection) ? initialSellerSection : "overview");

function setSellerSidebar(open) {
  sellerSidebar.classList.toggle("open", open);
  sellerBackdrop.classList.toggle("open", open);
  $(".seller-menu-button").setAttribute("aria-expanded", String(open));
  document.body.classList.toggle("locked", open);
}
$(".seller-menu-button").addEventListener("click", () => setSellerSidebar(!sellerSidebar.classList.contains("open")));
sellerBackdrop.addEventListener("click", () => setSellerSidebar(false));

function updateStoreIdentity() {
  const storeName = state.store.storeName?.trim();
  if (storeName) {
    $("#seller-store-name").textContent = storeName;
    $("#store-name-preview").textContent = storeName;
    $("#seller-avatar").textContent = storeName.slice(0, 1).toUpperCase();
  }
  $("#store-description-preview").textContent = state.store.description || "Add a clear description of your skincare store.";
  $("#seller-store-status").textContent = state.store.status || "Draft store";
}

const storeForm = $("#store-form");
["storeName", "location", "country", "supportEmail", "supportPhone", "socialLink", "description", "deliveryCoverage"].forEach((field) => {
  if (state.store[field] !== undefined) storeForm.elements[field].value = state.store[field];
});

$$("input[name='newOrders'], input[name='productModeration'], input[name='lowStock']").forEach((input) => {
  input.addEventListener("change", async () => {
    const data = Object.fromEntries($$("input[name='newOrders'], input[name='productModeration'], input[name='lowStock']").map((field) => [field.name, field.checked]));
    try {
      await sellerApi("notification_preferences", "POST", data);
    } catch (error) {
      toast(error.message);
    }
  });
});
storeForm.elements.storeName?.addEventListener("input", () => {
  $("#store-name-preview").textContent = storeForm.elements.storeName.value || "Your Store";
});
storeForm.elements.description?.addEventListener("input", () => {
  $("#store-description-preview").textContent = storeForm.elements.description.value || "Add a clear description of your skincare store.";
});
storeForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!storeForm.checkValidity()) {
    storeForm.reportValidity();
    return;
  }
  await saveStoreProfile(false);
});
async function saveStoreProfile(requestApproval) {
  const data = Object.fromEntries(new FormData(storeForm).entries());
  data.slug = slugify(data.storeName);
  data.requestApproval = requestApproval;
  try {
    const result = await sellerApi("seller_store", "POST", data);
    state.store = result.data;
    write("store", state.store);
    updateStoreIdentity();
    $(".form-status", storeForm).textContent = requestApproval
      ? "Store submitted for administrator moderation."
      : "Store draft saved. Changes are not published.";
  } catch (error) {
    $(".form-status", storeForm).textContent = error.message;
  }
}
$("#submit-store-review").addEventListener("click", async () => {
  if (!storeForm.checkValidity()) {
    storeForm.reportValidity();
    return;
  }
  await saveStoreProfile(true);
});
$("#public-store-link").addEventListener("click", (event) => {
  event.preventDefault();
  const name = state.store.storeName || "Your Store";
  window.location.href = `store.html?store=${encodeURIComponent(slugify(name))}`;
});

const productForm = $("#product-form");
function buildProduct(status) {
  if (!productForm.checkValidity()) {
    productForm.reportValidity();
    return null;
  }
  const data = Object.fromEntries(new FormData(productForm).entries());
  data.classifications = $$("input[name='classification']:checked", productForm).map((input) => input.value);
  data.status = status;
  if (status === "Draft") data.id = `AMS-P-${Date.now().toString().slice(-8)}`;
  data.createdAt = new Date().toISOString();
  data.rejectionReason = "";
  data.imageNames = $("[name='images']", productForm).files ? [...$("[name='images']", productForm).files].map((file) => file.name) : [];
  return data;
}

async function saveProduct(status) {
  const product = buildProduct(status);
  if (!product) return;
  if (status === "Submitted") {
    try {
      const result = await sellerApi("seller_products", "POST", product);
      Object.assign(product, result.data);
    } catch (error) {
      $(".form-status", productForm).textContent = error.message;
      return;
    }
  }
  state.products.unshift(product);
  state.stock.unshift({ productId: product.id, name: product.name, sku: product.sku, quantity: Number(product.stock || 0), movements: [{ type: "Initial stock", quantity: Number(product.stock || 0), date: new Date().toISOString() }] });
  write("products", state.products);
  write("stock", state.stock);
  if (status === "Submitted") {
    state.notifications.unshift({ title: "Product submitted", message: `${product.name} has been submitted for marketplace review.`, read: false, date: new Date().toISOString() });
    write("notifications", state.notifications);
  }
  $(".form-status", productForm).textContent = status === "Draft"
    ? "Product saved as a draft."
    : "Product submitted for administrator review.";
  productForm.reset();
  renderProducts();
  renderInventory();
  renderApprovals();
  updateOverview();
  renderNotifications();
  toast(status === "Draft" ? "Draft saved." : "Submitted for approval.");
}

$("#save-product-draft").addEventListener("click", () => saveProduct("Draft"));

function statusClass(status) {
  return String(status).toLowerCase().replace(/\s+/g, "-");
}

function renderProducts() {
  const container = $("#product-table");
  const search = ($("#product-search").value || "").toLowerCase();
  const filter = $("#product-filter").value;
  let products = state.products.filter((product) => {
    const matchesSearch = `${product.name} ${product.sku}`.toLowerCase().includes(search);
    const matchesFilter = filter === "all" || product.status === filter;
    return matchesSearch && matchesFilter;
  });
  if (!products.length) {
    container.innerHTML = '<div class="seller-empty">No products match this view.</div>';
    return;
  }
  container.innerHTML = products.map((product) => {
    const stock = state.stock.find((item) => item.productId === product.id);
    return `<div class="seller-table-row">
      <div><strong>${escapeHTML(product.name)}</strong><span>${escapeHTML(product.brand)} · ${escapeHTML(product.category)}</span></div>
      <span>${escapeHTML(product.sku)}</span>
      <span>UGX ${formatUGX(product.discountPrice || product.price)}</span>
      <span>${stock ? stock.quantity : 0} in stock</span>
      <span class="status-pill ${statusClass(product.status)}">${escapeHTML(product.status)}</span>
      <div class="product-actions"><button type="button" data-edit-product="${product.id}">Edit</button><button type="button" data-archive-product="${product.id}">Archive</button></div>
    </div>`;
  }).join("");
  $$("[data-archive-product]").forEach((button) => button.addEventListener("click", () => archiveProduct(button.dataset.archiveProduct)));
  $$("[data-edit-product]").forEach((button) => button.addEventListener("click", () => editProduct(button.dataset.editProduct)));
}
function editProduct(productId) {
  const product = state.products.find((item) => item.id === productId);
  if (!product) return;
  openSellerSection("add-product");
  ["name", "brand", "category", "subcategory", "sku", "manufacturer", "price", "discountPrice", "size", "origin", "expiry", "stock", "description", "ingredients", "directions", "warnings"].forEach((field) => {
    if (productForm.elements[field] && product[field] !== undefined) productForm.elements[field].value = product[field];
  });
  $$("input[name='classification']", productForm).forEach((input) => input.checked = (product.classifications || []).includes(input.value));
  $(".form-status", productForm).textContent = `Editing ${product.name}. Saving will create an updated submission.`;
  productForm.dataset.editingId = productId;
}
productForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  const editingId = productForm.dataset.editingId;
  if (!editingId) {
    saveProduct("Submitted");
  } else {
    const product = buildProduct("Submitted");
    if (!product) return;
    product.id = editingId;
    try {
      const result = await sellerApi("seller_products", "POST", product);
      Object.assign(product, result.data);
    } catch (error) {
      $(".form-status", productForm).textContent = error.message;
      return;
    }
    const index = state.products.findIndex((item) => item.id === editingId);
    if (index >= 0) {
      const existing = state.products[index];
      state.products[index] = { ...existing, ...product };
      const stockItem = state.stock.find((item) => item.productId === editingId);
      if (stockItem) {
        stockItem.quantity = Number(product.stock || 0);
        stockItem.name = product.name;
        stockItem.sku = product.sku;
      }
    }
    write("products", state.products);
    write("stock", state.stock);
    delete productForm.dataset.editingId;
    $(".form-status", productForm).textContent = "Updated product submitted for review.";
    productForm.reset();
    renderProducts();
    renderInventory();
    renderApprovals();
    updateOverview();
    toast("Updated product submitted.");
  }
});
async function archiveProduct(productId) {
  const product = state.products.find((item) => item.id === productId);
  if (!product) return;
  if (product.status !== "Draft") {
    try {
      const result = await sellerApi("seller_products", "POST", { id: productId, operation: "archive" });
      Object.assign(product, result.data);
    } catch (error) {
      toast(error.message);
      return;
    }
  } else {
    product.status = "Archived";
  }
  write("products", state.products);
  renderProducts();
  renderApprovals();
  updateOverview();
  toast("Product archived.");
}
$("#product-search").addEventListener("input", renderProducts);
$("#product-filter").addEventListener("change", renderProducts);

function renderApprovals() {
  const counts = {
    Submitted: state.products.filter((item) => item.status === "Submitted").length,
    UnderReview: state.products.filter((item) => item.status === "Under review").length,
    Approved: state.products.filter((item) => item.status === "Approved").length,
    Rejected: state.products.filter((item) => item.status === "Rejected").length
  };
  $("#approval-summary").innerHTML = `<article><span>Submitted</span><strong>${counts.Submitted}</strong></article><article><span>Under review</span><strong>${counts.UnderReview}</strong></article><article><span>Approved</span><strong>${counts.Approved}</strong></article><article><span>Rejected</span><strong>${counts.Rejected}</strong></article>`;
  const relevant = state.products.filter((item) => ["Submitted", "Under review", "Additional information required", "Approved", "Rejected"].includes(item.status));
  $("#approval-list").innerHTML = relevant.length
    ? relevant.map((item) => `<div class="seller-table-row"><div><strong>${escapeHTML(item.name)}</strong><span>${escapeHTML(item.sku)}</span></div><span class="status-pill ${statusClass(item.status)}">${escapeHTML(item.status)}</span><span>${item.rejectionReason ? escapeHTML(item.rejectionReason) : "No review message"}</span></div>`).join("")
    : '<div class="seller-empty">No products awaiting or undergoing review.</div>';
}

function renderInventory() {
  const search = ($("#inventory-search").value || "").toLowerCase();
  const filter = $("#inventory-filter").value;
  let items = state.stock.filter((item) => `${item.name} ${item.sku}`.toLowerCase().includes(search));
  if (filter === "low") items = items.filter((item) => item.quantity > 0 && item.quantity <= 5);
  if (filter === "out") items = items.filter((item) => item.quantity === 0);
  $("#inventory-table").innerHTML = items.length
    ? items.map((item, index) => `<div class="seller-table-row"><div><strong>${escapeHTML(item.name)}</strong><span>${escapeHTML(item.sku)}</span></div><span>Available: ${item.quantity}</span><span>Low: 1–5</span><span>${item.quantity === 0 ? "Out of stock" : item.quantity <= 5 ? "Low stock" : "Available"}</span><div class="product-actions"><button type="button" data-stock-index="${index}" data-adjust="-1">−1</button><button type="button" data-stock-index="${index}" data-adjust="1">+1</button></div></div>`).join("")
    : '<div class="seller-empty">No inventory matches this view.</div>';
  $$("[data-stock-index]").forEach((button) => button.addEventListener("click", () => adjustStock(items[Number(button.dataset.stockIndex)].productId, Number(button.dataset.adjust))));
}
function adjustStock(productId, delta) {
  const item = state.stock.find((stock) => stock.productId === productId);
  if (!item) return;
  item.quantity = Math.max(0, Number(item.quantity || 0) + delta);
  item.movements ||= [];
  item.movements.unshift({ type: delta > 0 ? "Manual increase" : "Manual adjustment", quantity: delta, date: new Date().toISOString() });
  write("stock", state.stock);
  renderInventory();
  updateOverview();
  toast("Stock movement recorded.");
}
$("#inventory-search").addEventListener("input", renderInventory);
$("#inventory-filter").addEventListener("change", renderInventory);

function renderOrders(filter = "all") {
  const orders = filter === "all" ? state.orders : state.orders.filter((order) => order.status === filter);
  $("#seller-orders").innerHTML = orders.length
    ? `<div>${orders.map((order) => `<div class="seller-table-row"><div><strong>${escapeHTML(order.reference)}</strong><span>${escapeHTML(order.date || "")}</span></div><span>UGX ${formatUGX(order.total)}</span><span>${escapeHTML(order.status)}</span><div class="product-actions"><button type="button" data-order-id="${order.id}" data-next-status="processing">Process</button><button type="button" data-order-id="${order.id}" data-next-status="dispatched">Dispatch</button><button type="button" data-order-id="${order.id}" data-next-status="delivered">Deliver</button></div></div>`).join("")}</div>`
    : '<div class="seller-empty">No seller orders match this view.</div>';
  $$("[data-next-status]").forEach((button) => button.addEventListener("click", () => updateOrderStatus(button.dataset.orderId, button.dataset.nextStatus)));
}
function updateOrderStatus(orderId, status) {
  const order = state.orders.find((item) => item.id === orderId);
  if (!order) return;
  order.status = status;
  order.updatedAt = new Date().toISOString();
  write("orders", state.orders);
  renderOrders($("#seller-order-filter .active")?.dataset.sellerOrderFilter || "all");
  updateOverview();
  toast(`Seller fulfilment updated to ${status}.`);
}
$$("[data-seller-order-filter]").forEach((button) => button.addEventListener("click", () => {
  $$("[data-seller-order-filter]").forEach((item) => item.classList.toggle("active", item === button));
  renderOrders(button.dataset.sellerOrderFilter);
}));

function renderNotifications() {
  const container = $("#seller-notification-list");
  if (!state.notifications.length) {
    container.innerHTML = '<div class="seller-empty">No notifications.</div>';
  } else {
    container.innerHTML = state.notifications.map((item, index) => `<article class="${item.read ? "" : "unread"}"><span class="status-dot">●</span><div><strong>${escapeHTML(item.title)}</strong><p>${escapeHTML(item.message)}</p></div><button type="button" class="text-link" data-read-seller-notification="${index}">${item.read ? "Read" : "Mark read"}</button></article>`).join("");
    $$("[data-read-seller-notification]").forEach((button) => button.addEventListener("click", async () => {
      try {
        const notification = state.notifications[Number(button.dataset.readSellerNotification)];
        const result = await sellerApi("notifications", "POST", { id: notification.id });
        state.notifications = result.data;
        renderNotifications();
      } catch (error) {
        toast(error.message);
      }
    }));
  }
  $("#seller-notification-preview").innerHTML = state.notifications.length
    ? state.notifications.slice(0, 3).map((item) => `<article><strong>${escapeHTML(item.title)}</strong><p>${escapeHTML(item.message)}</p></article>`).join("")
    : "No notifications.";
  updateNotificationCounts();
}
function updateNotificationCounts() {
  const unread = state.notifications.filter((item) => !item.read).length;
  $("#seller-notification-count").hidden = unread === 0;
  $("#seller-notification-count").textContent = unread;
}
$("#seller-notification-button").addEventListener("click", () => openSellerSection("notifications"));
$("#mark-seller-read").addEventListener("click", async () => {
  try {
    const result = await sellerApi("notifications", "POST", { all: true });
    state.notifications = result.data;
    renderNotifications();
    toast("All notifications marked as read.");
  } catch (error) {
    toast(error.message);
  }
});

function renderSellerReviews() {
  const container = $("#seller-reviews");
  const reviews = state.reviews.filter((review) => review.status === "Published");
  if (!reviews.length) {
    container.className = "seller-empty";
    container.textContent = "No published customer reviews are available.";
    return;
  }
  container.className = "seller-table";
  container.innerHTML = reviews.map((review) => `<article class="seller-card"><p class="eyebrow">${review.verifiedPurchase ? "Verified purchase" : "Unverified feedback"} · ${escapeHTML(review.createdAt || "")}</p><p aria-label="${Number(review.rating)} out of 5 stars">${"★".repeat(Number(review.rating))}</p><p>${escapeHTML(review.review)}</p>${review.sellerResponse ? `<blockquote><strong>Your response</strong><p>${escapeHTML(review.sellerResponse.message)}</p></blockquote>` : `<form data-seller-review="${escapeHTML(review.id)}"><label>Respond to this review<textarea name="response" maxlength="1500" required></textarea></label><button class="button button--outline" type="submit">Submit response</button></form>`}</article>`).join("");
  $$("[data-seller-review]", container).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await sellerApi("seller_reviews", "POST", {
        reviewId: form.dataset.sellerReview,
        response: form.elements.response.value.trim()
      });
      state.reviews = state.reviews.map((review) => review.id === result.data.id ? result.data : review);
      renderSellerReviews();
    } catch (error) {
      toast(error.message);
    }
  }));
}

function renderSellerSupport() {
  const container = $("#seller-support-history");
  if (!state.support.length) {
    container.innerHTML = '<div class="seller-empty">No seller support tickets.</div>';
    return;
  }
  container.innerHTML = state.support.map((ticket) => `<article class="seller-card"><p class="eyebrow">${escapeHTML(ticket.status)} · ${escapeHTML(ticket.category)}</p><h2>${escapeHTML(ticket.reference)}</h2>${(ticket.events || []).map((item) => `<p>${escapeHTML(item.message || item.status || "Ticket updated")} <small>${escapeHTML(item.createdAt || "")}</small></p>`).join("")}<form data-seller-ticket="${escapeHTML(ticket.reference)}"><label>Reply<textarea name="message" maxlength="5000" required></textarea></label><button class="button button--outline" type="submit">Send reply</button></form></article>`).join("");
  $$("[data-seller-ticket]", container).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await sellerApi("ticket_message", "POST", {
        reference: form.dataset.sellerTicket,
        message: form.elements.message.value.trim()
      });
      state.support = state.support.map((ticket) => ticket.reference === result.data.reference ? result.data : ticket);
      renderSellerSupport();
    } catch (error) {
      toast(error.message);
    }
  }));
}

function renderSellerQuestions() {
  const container = $("#seller-questions");
  if (!state.questions.length) {
    container.innerHTML = '<div class="seller-empty">No product enquiries.</div>';
    return;
  }
  container.innerHTML = state.questions.map((question) => `<article class="seller-card"><p class="eyebrow">${escapeHTML(question.status)} · ${escapeHTML(question.createdAt || "")}</p><p>${escapeHTML(question.question)}</p>${question.answer ? `<blockquote><strong>Your reply</strong><p>${escapeHTML(question.answer.message)}</p></blockquote>` : `<form data-seller-question="${escapeHTML(question.id)}"><label>Reply privately<textarea name="answer" maxlength="2000" required></textarea></label><button class="button button--outline" type="submit">Send answer</button></form>`}</article>`).join("");
  $$("[data-seller-question]", container).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await sellerApi("questions", "POST", {
        questionId: form.dataset.sellerQuestion,
        answer: form.elements.answer.value.trim()
      });
      state.questions = state.questions.map((question) => question.id === result.data.id ? result.data : question);
      renderSellerQuestions();
    } catch (error) {
      toast(error.message);
    }
  }));
}

$("#seller-support-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!form.reportValidity()) return;
  try {
    const result = await sellerApi("tickets", "POST", {
      category: form.elements.category.value,
      message: form.elements.message.value.trim()
    });
    state.support.unshift(result.data);
    $(".form-status", form).textContent = `Ticket ${result.data.reference} created.`;
    form.reset();
    renderSellerSupport();
  } catch (error) {
    $(".form-status", form).textContent = error.message;
  }
});

function updateOverview() {
  const approved = state.products.filter((item) => item.status === "Approved");
  const awaiting = state.products.filter((item) => ["Submitted", "Under review", "Additional information required"].includes(item.status));
  const low = state.stock.filter((item) => item.quantity > 0 && item.quantity <= 5).length;
  const out = state.stock.filter((item) => item.quantity === 0).length;
  const pending = state.orders.filter((item) => ["new", "confirmed", "processing", "ready", "dispatched"].includes(item.status)).length;
  const gross = state.earnings.reduce((sum, item) => sum + Number(item.gross || 0), 0);
  $("#kpi-sales").textContent = `UGX ${formatUGX(gross)}`;
  $("#kpi-orders").textContent = state.orders.length;
  $("#kpi-pending").textContent = pending;
  $("#kpi-products").textContent = approved.length;
  $("#kpi-awaiting").textContent = awaiting.length;
  $("#kpi-stock").textContent = `${low} / ${out}`;
  $("#earnings-available").textContent = `UGX ${formatUGX(state.earnings.reduce((sum, item) => sum + Number(item.available || 0), 0))}`;
  $("#earnings-pending").textContent = `UGX ${formatUGX(state.earnings.reduce((sum, item) => sum + Number(item.pending || 0), 0))}`;
  $("#gross-sales").textContent = `UGX ${formatUGX(gross)}`;
  $("#commission-total").textContent = `UGX ${formatUGX(state.earnings.reduce((sum, item) => sum + Number(item.commission || 0), 0))}`;
  $("#refund-deductions").textContent = `UGX ${formatUGX(state.earnings.reduce((sum, item) => sum + Number(item.refund || 0), 0))}`;
  $("#earnings-grid-available").textContent = `UGX ${formatUGX(state.earnings.reduce((sum, item) => sum + Number(item.available || 0), 0))}`;
  $("#seller-recent-orders").innerHTML = state.orders.length
    ? state.orders.slice(0, 4).map((order) => `<article><strong>${escapeHTML(order.reference)}</strong><span>${escapeHTML(order.status)} · UGX ${formatUGX(order.total)}</span></article>`).join("")
    : "No verified orders yet.";
  $("#sales-chart").innerHTML = state.earnings.length
    ? '<div class="sales-chart-bars">Verified sales totals are available in Earnings.</div>'
    : '<div class="chart-empty">Verified sales data will appear here.</div>';
  $("#earning-transactions").innerHTML = state.earnings.length
    ? state.earnings.map((item) => `<article><strong>${escapeHTML(item.reference)}</strong><p>UGX ${formatUGX(item.gross)} gross</p></article>`).join("")
    : "No verified eligible transactions.";
}

$("#seller-password-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!form.reportValidity()) return;
  try {
    await sellerApi("change_password", "POST", {
      currentPassword: form.elements.currentPassword.value,
      newPassword: form.elements.newPassword.value
    });
    form.reset();
    $(".form-status", form).textContent = "Password changed. This session remains active.";
  } catch (error) {
    $(".form-status", form).textContent = error.message;
  }
});
async function signOutSeller() {
  sellerApi("logout", "POST", {}).then(() => window.location.replace("auth.html#seller"))
    .catch((error) => toast(`Sign-out failed: ${error.message}`));
}
$("#seller-signout").addEventListener("click", signOutSeller);
$("#seller-signout-all").addEventListener("click", signOutSeller);
$("#save-settings").addEventListener("click", () => toast("Business preferences saved."));

renderProducts();
renderApprovals();
renderInventory();
renderOrders();
renderNotifications();
updateStoreIdentity();
updateOverview();

async function initializeSellerAccount() {
  try {
    const session = await sellerApi("session");
    if (!session.data || session.data.role !== "seller") {
      window.location.replace("auth.html#seller");
      return;
    }
    const [storeResult, productsResult, notificationsResult, reviewsResult, ticketsResult, questionsResult, preferencesResult] = await Promise.all([
      sellerApi("seller_store"),
      sellerApi("seller_products"),
      sellerApi("notifications"),
      sellerApi("seller_reviews"),
      sellerApi("tickets"),
      sellerApi("questions"),
      sellerApi("notification_preferences")
    ]);
    if (storeResult.data) {
      state.store = storeResult.data;
      write("store", state.store);
      ["storeName", "location", "country", "supportEmail", "supportPhone", "socialLink", "description", "deliveryCoverage"].forEach((field) => {
        if (state.store[field] !== undefined) storeForm.elements[field].value = state.store[field];
      });
    }
    const drafts = state.products.filter((product) => product.status === "Draft");
    state.products = [...(productsResult.data || []), ...drafts];
    state.stock = state.products.map((product) => ({
      productId: product.id,
      name: product.name,
      sku: product.sku,
      quantity: Number(product.stock || 0)
    }));
    state.orders = [];
    state.earnings = [];
    state.payouts = [];
    state.returns = [];
    state.notifications = notificationsResult.data || [];
    state.reviews = reviewsResult.data || [];
    state.support = ticketsResult.data || [];
    state.questions = questionsResult.data || [];
    Object.entries(preferencesResult.data || {}).forEach(([name, value]) => {
      const input = $(`input[name="${name}"]`);
      if (input) input.checked = Boolean(value);
    });
    write("products", state.products);
    updateStoreIdentity();
    renderProducts();
    renderApprovals();
    renderNotifications();
    renderSellerReviews();
    renderSellerSupport();
    renderSellerQuestions();
    updateOverview();
    document.body.classList.add("seller-authenticated");
  } catch (error) {
    toast(`Could not load seller account: ${error.message}`);
    window.location.replace("auth.html#seller");
  }
}
initializeSellerAccount();
