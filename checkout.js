const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];

function read(key, fallback) {
  try {
    const value = JSON.parse(localStorage.getItem(key));
    return value ?? fallback;
  } catch {
    return fallback;
  }
}
function write(key, value) {
  localStorage.setItem(key, JSON.stringify(value));
}
async function postApi(action, data) {
  const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
  const csrf = await csrfResponse.json();
  if (!csrfResponse.ok || !csrf.data?.token) throw new Error("Secure session expired. Sign in again.");
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, {
    method: "POST",
    credentials: "same-origin",
    headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf.data.token },
    body: JSON.stringify(data),
    signal: AbortSignal.timeout(10000)
  });
  const payload = await response.json();
  if (!response.ok) throw new Error(payload.error || "Could not create the order.");
  return payload;
}

const cart = read("ams_buyer_cart", []);
const addresses = read("ams_buyer_addresses", []);
const profile = read("ams_buyer_profile", {});
let currentStep = 1;
let couponDiscount = 0;
const checkoutKeyStorage = "ams_checkout_key";
let checkoutKey = read(checkoutKeyStorage, "");
if (!/^[a-f0-9]{32}$/i.test(checkoutKey)) {
  const bytes = crypto.getRandomValues(new Uint8Array(16));
  checkoutKey = [...bytes].map((byte) => byte.toString(16).padStart(2, "0")).join("");
  write(checkoutKeyStorage, checkoutKey);
}

function formatUGX(amount) {
  return new Intl.NumberFormat("en-UG").format(Number(amount || 0));
}
function escapeHTML(value) {
  const element = document.createElement("span");
  element.textContent = value ?? "";
  return element.innerHTML;
}
function toast(message) {
  const element = $("#checkout-toast");
  element.textContent = message;
  element.classList.add("show");
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => element.classList.remove("show"), 2600);
}

if (profile.name) $("#checkout-form").elements.fullName.value = profile.name;
if (profile.email) $("#checkout-form").elements.email.value = profile.email;
if (profile.phone) $("#checkout-form").elements.phone.value = profile.phone;
if (profile.country) $("#checkout-form").elements.country.value = profile.country;

function renderSavedAddresses() {
  const container = $("#saved-addresses");
  if (!addresses.length) {
    container.innerHTML = '<p class="form-status">No saved address. Enter a delivery address below.</p>';
    return;
  }
  container.innerHTML = addresses.map((address, index) =>
    `<button type="button" class="saved-address-card ${index === 0 ? "selected" : ""}" data-address-index="${index}">
      <strong>${escapeHTML(address.recipient)}</strong>
      <span>${escapeHTML(address.landmark || address.street || address.area || address.region)}</span>
      <span>${escapeHTML(address.region)}, ${escapeHTML(address.country)}</span>
    </button>`
  ).join("");
  $$("[data-address-index]").forEach((button) => button.addEventListener("click", () => {
    $$("[data-address-index]").forEach((item) => item.classList.remove("selected"));
    button.classList.add("selected");
    const address = addresses[Number(button.dataset.addressIndex)];
    const form = $("#checkout-form");
    form.elements.recipient.value = address.recipient || "";
    form.elements.recipientPhone.value = address.phone || "";
    form.elements.region.value = address.region || "";
    form.elements.city.value = address.city || "";
    form.elements.area.value = address.parish || "";
    form.elements.street.value = address.landmark || "";
  }));
  const defaultAddress = addresses.findIndex((address) => address.defaultAddress) >= 0
    ? addresses.findIndex((address) => address.defaultAddress)
    : 0;
  $$("[data-address-index]")[defaultAddress]?.click();
}

function getDeliveryFee() {
  return 0;
}
function subtotal() {
  return cart.reduce((sum, item) => sum + Number(item.price || 0) * Number(item.quantity || 1), 0);
}
function total() {
  return Math.max(0, subtotal() + getDeliveryFee() - couponDiscount);
}
function renderSummary() {
  const itemCount = cart.reduce((sum, item) => sum + Number(item.quantity || 1), 0);
  $("#summary-item-count").textContent = itemCount;
  $("#summary-items").innerHTML = cart.length
    ? cart.map((item) => `<div class="summary-item"><div><strong>${escapeHTML(item.name)}</strong><span>${escapeHTML(item.brand || "")} · ${escapeHTML(item.seller || "Seller")} × ${item.quantity}</span></div><strong>UGX ${formatUGX(Number(item.price || 0) * Number(item.quantity || 1))}</strong></div>`).join("")
    : "<p>Your cart is empty.</p>";
  $("#summary-subtotal").textContent = `UGX ${formatUGX(subtotal())}`;
  $("#summary-delivery").textContent = `UGX ${formatUGX(getDeliveryFee())}`;
  $("#summary-discount").textContent = `−UGX ${formatUGX(couponDiscount)}`;
  $("#summary-total").textContent = `UGX ${formatUGX(total())}`;

  $("#review-cart").innerHTML = cart.length
    ? cart.map((item) => `<div class="review-cart-item"><div><strong>${escapeHTML(item.name)}</strong><span>${escapeHTML(item.seller || "Seller")} · Qty ${item.quantity}</span></div><strong>UGX ${formatUGX(Number(item.price || 0) * Number(item.quantity || 1))}</strong></div>`).join("")
    : '<div class="seller-empty">Your cart is empty.</div>';
}

function showStep(step) {
  currentStep = step;
  $$("[data-step-panel]").forEach((panel) => panel.classList.toggle("active", Number(panel.dataset.stepPanel) === step));
  $$("[data-checkout-step]").forEach((button) => button.classList.toggle("active", Number(button.dataset.checkoutStep) <= step));
  $("#checkout-back").hidden = step === 1;
  $("#checkout-next").textContent = step === 4 ? "Prepare order" : "Continue";
  $("#checkout-status").textContent = "";
  window.scrollTo({ top: 0, behavior: "smooth" });
}
$$("[data-checkout-step]").forEach((button) => button.addEventListener("click", () => {
  const target = Number(button.dataset.checkoutStep);
  if (target <= currentStep) showStep(target);
}));

function validateStep(step) {
  const panel = $(`[data-step-panel="${step}"]`);
  if (step === 1) {
    const required = $$("input, select", panel).filter((field) => field.required);
    const invalid = required.find((field) => !field.checkValidity());
    if (invalid) {
      invalid.reportValidity();
      return false;
    }
  }
  if (step === 2) {
    const form = $("#checkout-form");
    const recipient = form.elements.recipient;
    const phone = form.elements.recipientPhone;
    const region = form.elements.region;
    if (!recipient.value.trim() || !phone.value.trim() || !region.value.trim()) {
      $("#checkout-status").textContent = "Add a recipient, phone number, and region or district before continuing.";
      return false;
    }
  }
  if (step === 3) {
    if (!$("#checkout-form").elements.confirmDetails.checked) {
      $("#checkout-status").textContent = "Confirm the order details before continuing.";
      return false;
    }
  }
  return true;
}

$("#checkout-back").addEventListener("click", () => showStep(Math.max(1, currentStep - 1)));
$("#checkout-next").addEventListener("click", () => {
  if (!cart.length) {
    $("#checkout-status").textContent = "Your cart is empty. Add products before checkout.";
    return;
  }
  if (!validateStep(currentStep)) return;
  if (currentStep < 4) showStep(currentStep + 1);
  else prepareOrder();
});

$("#use-new-address").addEventListener("click", () => {
  $$("[data-address-index]").forEach((item) => item.classList.remove("selected"));
  $("#address-fields").scrollIntoView({ behavior: "smooth" });
});

$("#apply-coupon").addEventListener("click", () => {
  couponDiscount = 0;
  $("#coupon-status").textContent = "Promotional codes are not available until verified server-side promotions are configured.";
  renderSummary();
});

async function prepareOrder() {
  const form = $("#checkout-form");
  const delivery = form.querySelector("input[name='delivery']:checked")?.value;
  const payload = {
    idempotencyKey: checkoutKey,
    items: cart.map((item) => ({ id: item.id, quantity: Number(item.quantity || 1) })),
    deliveryMethod: delivery,
    address: {
      recipient: form.elements.recipient.value,
      phone: form.elements.recipientPhone.value,
      country: form.elements.country.value,
      region: form.elements.region.value,
      city: form.elements.city.value,
      area: form.elements.area.value,
      street: form.elements.street.value,
      landmark: form.elements.landmark.value
    }
  };

  $("#checkout-next").disabled = true;
  $("#checkout-status").textContent = "Verifying product availability and creating your pending order…";
  try {
    const result = await postApi("create_order", payload);
    const order = result.data;
    const orders = read("ams_buyer_orders", []);
    orders.unshift(order);
    write("ams_buyer_orders", orders);
    cart.splice(0, cart.length);
    write("ams_buyer_cart", cart);
    localStorage.removeItem(checkoutKeyStorage);
    checkoutKey = "";
    $("#summary-items").innerHTML = "<p>Your cart is empty.</p>";
    $("#confirmation-reference").textContent = `Order reference ${order.reference}`;
    $("#confirmation-details").innerHTML = `<p>${order.fulfilments.length} seller fulfilment ${order.fulfilments.length === 1 ? "group" : "groups"} prepared.</p><p>Status: Pending payment; no payment was taken.</p><p>Verified server total: UGX ${formatUGX(order.total)}</p>`;
    $("#order-confirmation").showModal();
  } catch (error) {
    $("#checkout-status").textContent = error.message;
  } finally {
    $("#checkout-next").disabled = false;
  }
}

$("#print-receipt").addEventListener("click", () => window.print());

renderSavedAddresses();
renderSummary();
