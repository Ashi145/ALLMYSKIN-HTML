const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];
function read(key, fallback) {
  try { return JSON.parse(localStorage.getItem(key)) ?? fallback; } catch { return fallback; }
}
function write(key, value) { localStorage.setItem(key, JSON.stringify(value)); }
function formatUGX(value) { return new Intl.NumberFormat("en-UG").format(Number(value || 0)); }
function escapeHTML(value) { const element = document.createElement("span"); element.textContent = value ?? ""; return element.innerHTML; }

const grid = $("#store-product-grid");
const slug = new URLSearchParams(location.search).get("store") || "";
let storeProducts = [];

function renderStore(store, products) {
  const storeName = store.storeName || "Store";
  $("#store-name").textContent = storeName;
  $("#store-logo").textContent = storeName.slice(0, 1).toUpperCase();
  $("#store-location").textContent = [store.location, store.country].filter(Boolean).join(", ");
  $("#store-description").textContent = store.description || "Approved skincare products and store information will appear here.";
  $("#store-rating").textContent = store.reviewCount
    ? `Store rating ${Number(store.ratingAverage).toFixed(1)} / 5 · ${store.reviewCount} verified reviews`
    : "No published seller ratings yet.";
  $("#store-details-description").textContent = store.description || "Store information is not available yet.";
  $("#store-delivery").textContent = store.deliveryCoverage || "Delivery coverage has not been published.";
  $("#store-contact").textContent = "Seller contact details are kept private.";
  $("#store-product-count").textContent = `${products.length} ${products.length === 1 ? "product" : "products"}`;
  if (!products.length) {
    grid.innerHTML = '<div class="store-empty">No approved products are available in this storefront.</div>';
    return;
  }
  grid.innerHTML = products.map((product) => {
    const quantity = Number(product.stock || 0);
    const rating = Number(product.ratingAverage);
    const reviewSummary = product.reviewCount
      ? `<p>${rating.toFixed(1)} / 5 · ${product.reviewCount} verified reviews</p>`
      : "<p>No published reviews yet</p>";
    return `<article class="store-product-card"><div class="store-product-card__image">${escapeHTML(product.category?.slice(0, 1) || "S")}</div><div class="store-product-card__body"><span>${escapeHTML(product.brand)}</span><h3>${escapeHTML(product.name)}</h3>${reviewSummary}<p>${quantity > 0 ? `${quantity} available` : "Out of stock"}</p><strong>UGX ${formatUGX(product.price)}</strong><button type="button" data-store-cart="${product.id}" ${quantity <= 0 ? "disabled" : ""}>Add to cart</button><button type="button" class="text-link" data-product-question="${product.id}">Ask a private question</button><button type="button" class="text-link" data-product-report="${product.id}">Report listing</button></div></article>`;
  }).join("");
  [...grid.querySelectorAll("[data-store-cart]")].forEach((button) => button.addEventListener("click", () => {
    const product = products.find((item) => item.id === button.dataset.storeCart);
    if (!product) return;
    const cart = read("ams_buyer_cart", []);
    const existing = cart.find((item) => item.id === product.id);
    if (existing) existing.quantity = Math.min(Number(product.stock), Number(existing.quantity || 1) + 1);
    else cart.push({ id: product.id, name: product.name, brand: product.brand, seller: storeName, price: Number(product.price), quantity: 1, stock: Number(product.stock || 0) });
    write("ams_buyer_cart", cart);
    button.textContent = "Added";
    setTimeout(() => { button.textContent = "Add to cart"; }, 1500);
  }));
  $$("[data-product-question]", grid).forEach((button) => button.addEventListener("click", () => openStoreAction(button.dataset.productQuestion, "question")));
  $$("[data-product-report]", grid).forEach((button) => button.addEventListener("click", () => openStoreAction(button.dataset.productReport, "report")));
}

const actionDialog = $("#store-action-dialog");
const actionForm = $("#store-action-form");
let actionContext = null;
function openStoreAction(productId, action) {
  const product = storeProducts.find((item) => item.id === productId);
  if (!product) return;
  actionContext = { productId, action };
  $("#store-action-title").textContent = action === "question" ? "Private product enquiry" : "Confidential marketplace report";
  $("#store-action-product").textContent = product.name;
  $("#store-action-category-label").hidden = action !== "report";
  $("#store-action-message-label").firstChild.textContent = action === "question" ? "Your question" : "Description";
  $("#store-action-status").textContent = "";
  actionForm.elements.message.value = "";
  actionDialog.showModal();
}

$("#store-action-cancel").addEventListener("click", () => actionDialog.close());
actionForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!actionContext || !actionForm.reportValidity()) return;
  const { action, productId } = actionContext;
  const isReport = action === "report";
  try {
    const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
    const csrf = await csrfResponse.json();
    if (!csrfResponse.ok || !csrf.data?.token) throw new Error("Secure session expired. Sign in again.");
    const response = await fetch(`api.php?action=${isReport ? "reports" : "questions"}`, {
      method: "POST",
      credentials: "same-origin",
      headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf.data.token },
      body: JSON.stringify(isReport
        ? { entityType: "product", entityId: productId, category: actionForm.elements.category.value, description: actionForm.elements.message.value.trim() }
        : { productId, message: actionForm.elements.message.value.trim() }),
      signal: AbortSignal.timeout(10000)
    });
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || "Your request could not be submitted.");
    $("#store-action-status").textContent = isReport
      ? `Report ${payload.data.reference} received confidentially.`
      : "Your private question was sent to the seller.";
    actionForm.reset();
  } catch (error) {
    $("#store-action-status").textContent = error.message;
  }
});

async function loadStore() {
  if (!slug) {
    grid.innerHTML = '<div class="store-empty">This store link is missing its store identifier.</div>';
    return;
  }
  try {
    const response = await fetch(`api.php?action=public_store&slug=${encodeURIComponent(slug)}`, {
      credentials: "same-origin",
      signal: AbortSignal.timeout(10000)
    });
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || "This store is unavailable.");
    storeProducts = payload.data.products || [];
    renderStore(payload.data.store, storeProducts);
  } catch (error) {
    grid.innerHTML = `<div class="store-empty">${escapeHTML(error.message)}</div>`;
  }
}

loadStore();
