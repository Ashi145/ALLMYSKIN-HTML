const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];

const STORE = {
  profile: "ams_buyer_profile",
  addresses: "ams_buyer_addresses",
  wishlist: "ams_buyer_wishlist",
  cart: "ams_buyer_cart",
  orders: "ams_buyer_orders",
  payments: "ams_buyer_payments",
  reviews: "ams_buyer_reviews",
  recent: "ams_buyer_recent",
  notifications: "ams_buyer_notifications",
  support: "ams_buyer_support",
  privacy: "ams_buyer_privacy"
};

const API_RESOURCES = {
  addresses: ["addresses", "addresses"],
  cart: ["cart", "items"],
  wishlist: ["wishlist", "items"]
};
let serverSessionReady = false;

function read(key, fallback) {
  try {
    const value = JSON.parse(localStorage.getItem(STORE[key]));
    return value ?? fallback;
  } catch {
    return fallback;
  }
}

function write(key, value) {
  localStorage.setItem(STORE[key], JSON.stringify(value));
  if (serverSessionReady && API_RESOURCES[key]) {
    const [action, field] = API_RESOURCES[key];
    requestApi(action, "POST", { [field]: value }).catch((error) => toast(error.message));
  }
}

async function requestApi(action, method = "GET", data = null) {
  const options = { method, credentials: "same-origin", headers: {}, signal: AbortSignal.timeout(10000) };
  if (data) {
    const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
    const csrfPayload = await csrfResponse.json();
    if (!csrfResponse.ok || !csrfPayload.data?.token) throw new Error("Secure session expired. Refresh and sign in again.");
    options.headers["Content-Type"] = "application/json";
    options.headers["X-CSRF-Token"] = csrfPayload.data.token;
    options.body = JSON.stringify(data);
  }
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
  let payload;
  try { payload = await response.json(); } catch { throw new Error("The server returned an invalid response."); }
  if (!response.ok) throw new Error(payload.error || "The request could not be completed.");
  return payload;
}

const state = {
  profile: read("profile", {}),
  addresses: read("addresses", []),
  wishlist: read("wishlist", []),
  cart: read("cart", []),
  orders: read("orders", []),
  payments: read("payments", []),
  reviews: [],
  recent: read("recent", []),
  notifications: read("notifications", []),
  support: [],
  questions: [],
  privacy: read("privacy", { marketing: false, analytics: false })
};

function formatUGX(amount) {
  return new Intl.NumberFormat("en-UG").format(Number(amount || 0));
}

function toast(message) {
  const element = $("#dashboard-toast");
  element.textContent = message;
  element.classList.add("show");
  clearTimeout(toast.timer);
  toast.timer = setTimeout(() => element.classList.remove("show"), 2600);
}

function initials(name) {
  return name ? name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join("").toUpperCase() : "A";
}

const sidebar = $("#dashboard-sidebar");
const backdrop = $(".dashboard-backdrop");

function openSection(section) {
  if (!section) return;
  $$("[data-section]").forEach((button) => button.classList.toggle("active", button.dataset.section === section));
  $$("[data-panel]").forEach((panel) => panel.classList.toggle("active", panel.dataset.panel === section));
  history.replaceState(null, "", `#${section}`);
  setSidebar(false);
  window.scrollTo({ top: 0, behavior: "smooth" });
}

$$("[data-section]").forEach((button) => button.addEventListener("click", () => openSection(button.dataset.section)));
$$("[data-open-section]").forEach((button) => button.addEventListener("click", () => openSection(button.dataset.openSection)));

const validSections = $$("[data-section]").map((button) => button.dataset.section);
const initialSection = window.location.hash.slice(1);
openSection(validSections.includes(initialSection) ? initialSection : "overview");

function setSidebar(open) {
  sidebar.classList.toggle("open", open);
  backdrop.classList.toggle("open", open);
  $(".dashboard-menu-button").setAttribute("aria-expanded", String(open));
  document.body.classList.toggle("locked", open);
}
$(".dashboard-menu-button").addEventListener("click", () => setSidebar(!sidebar.classList.contains("open")));
backdrop.addEventListener("click", () => setSidebar(false));

const name = state.profile.name?.trim();
if (name) {
  $("#customer-name").textContent = name;
  $("#welcome-title").textContent = `Welcome back, ${name.split(/\s+/)[0]}.`;
  const shortInitials = initials(name);
  ["sidebar-avatar", "header-avatar", "profile-avatar"].forEach((id) => $("#" + id).textContent = shortInitials);
}

function updateCounts() {
  const inProgress = state.orders.filter((order) => ["pending", "processing", "confirmed", "dispatched", "out_for_delivery"].includes(order.status)).length;
  const delivered = state.orders.filter((order) => order.status === "delivered").length;
  $("#summary-orders").textContent = state.orders.length;
  $("#summary-progress").textContent = inProgress;
  $("#summary-delivered").textContent = delivered;
  $("#summary-wishlist").textContent = state.wishlist.length;
  $("#nav-wishlist-count").textContent = state.wishlist.length;
  $("#nav-cart-count").textContent = state.cart.reduce((sum, item) => sum + Number(item.quantity || 1), 0);
  const unread = state.notifications.filter((item) => !item.read).length;
  $("#notification-count").hidden = unread === 0;
  $("#notification-count").textContent = unread;
}

function renderAddresses() {
  const container = $("#address-list");
  if (!state.addresses.length) {
    container.innerHTML = '<div class="empty-state"><h3>No saved addresses</h3><p>Add a delivery address for future orders.</p></div>';
    return;
  }
  container.innerHTML = state.addresses.map((address, index) =>
    `<article class="dashboard-content-card"><p class="eyebrow">${address.defaultAddress ? "Default address" : "Saved address"}</p><h2>${escapeHTML(address.recipient)}</h2><p>${escapeHTML(address.landmark || address.parish || address.city || address.region)}</p><p>${escapeHTML(address.region)}, ${escapeHTML(address.country)}</p><p>${escapeHTML(address.phone)}</p><div class="form-actions"><button type="button" class="text-link" data-edit-address="${index}">Edit</button><button type="button" class="text-link" data-delete-address="${index}">Remove</button></div></article>`
  ).join("");
  $$("[data-edit-address]").forEach((button) => button.addEventListener("click", () => editAddress(Number(button.dataset.editAddress))));
  $$("[data-delete-address]").forEach((button) => button.addEventListener("click", () => removeAddress(Number(button.dataset.deleteAddress))));
}

function escapeHTML(value) {
  const element = document.createElement("span");
  element.textContent = value ?? "";
  return element.innerHTML;
}

const addressForm = $("#address-form");
let editingAddress = null;
$("#add-address").addEventListener("click", () => {
  editingAddress = null;
  addressForm.reset();
  $("#address-form-title").textContent = "Add delivery address";
  addressForm.hidden = false;
});
$$(".form-close", addressForm).forEach((button) => button.addEventListener("click", () => { addressForm.hidden = true; }));

function editAddress(index) {
  editingAddress = index;
  const address = state.addresses[index];
  if (!address) return;
  $$("[name]", addressForm).forEach((field) => {
    if (field.type === "checkbox") field.checked = Boolean(address[field.name]);
    else if (field.name in address) field.value = address[field.name];
  });
  $("#address-form-title").textContent = "Edit delivery address";
  addressForm.hidden = false;
}

function removeAddress(index) {
  openConfirm("Remove this address?", "It will no longer be available for future deliveries.", () => {
    state.addresses.splice(index, 1);
    write("addresses", state.addresses);
    renderAddresses();
    toast("Address removed.");
  });
}

addressForm.addEventListener("submit", (event) => {
  event.preventDefault();
  if (!addressForm.checkValidity()) {
    addressForm.reportValidity();
    return;
  }
  const data = Object.fromEntries(new FormData(addressForm).entries());
  data.defaultAddress = Boolean(addressForm.elements.defaultAddress.checked);
  if (data.defaultAddress) state.addresses.forEach((address) => address.defaultAddress = false);
  if (editingAddress === null) state.addresses.push(data);
  else state.addresses[editingAddress] = data;
  write("addresses", state.addresses);
  addressForm.hidden = true;
  renderAddresses();
  toast("Delivery address saved.");
});

function renderWishlist() {
  const container = $("#wishlist-grid");
  if (!state.wishlist.length) {
    container.innerHTML = '<div class="empty-state"><h3>Your wishlist is empty</h3><p>Save products while you explore the marketplace.</p><a class="button button--outline" href="index.html#featured">Explore products</a></div>';
    return;
  }
  container.innerHTML = state.wishlist.map((item, index) =>
    `<article class="dashboard-content-card"><h2>${escapeHTML(item.name)}</h2><p>${escapeHTML(item.brand || "")}</p><p>UGX ${formatUGX(item.price)}</p><div class="form-actions"><button type="button" class="button button--outline" data-cart-index="${index}">Move to cart</button><button type="button" class="text-link" data-remove-wishlist="${index}">Remove</button></div></article>`
  ).join("");
  $$("[data-remove-wishlist]").forEach((button) => button.addEventListener("click", () => {
    state.wishlist.splice(Number(button.dataset.removeWishlist), 1);
    write("wishlist", state.wishlist);
    renderWishlist();
    updateCounts();
  }));
  $$("[data-cart-index]").forEach((button) => button.addEventListener("click", () => moveToCart(Number(button.dataset.cartIndex))));
}

function moveToCart(index) {
  const item = state.wishlist[index];
  if (!item) return;
  const existing = state.cart.find((cartItem) => cartItem.id === item.id);
  if (existing) existing.quantity = Number(existing.quantity || 1) + 1;
  else state.cart.push({ ...item, quantity: 1 });
  state.wishlist.splice(index, 1);
  write("cart", state.cart);
  write("wishlist", state.wishlist);
  renderWishlist();
  renderCart();
  updateCounts();
  toast("Product moved to your cart.");
}

function renderCart() {
  const container = $("#cart-items");
  if (!state.cart.length) {
    container.innerHTML = '<h3>Your cart is empty</h3><p>Add products from the marketplace to begin.</p>';
    container.className = "record-list empty-state";
    $("#checkout-button").disabled = true;
    $("#cart-total").textContent = "0";
    return;
  }
  container.className = "record-list";
  container.innerHTML = state.cart.map((item, index) =>
    `<article class="dashboard-content-card"><h2>${escapeHTML(item.name)}</h2><p>${escapeHTML(item.seller || "Seller not specified")}</p><p>UGX ${formatUGX(item.price)} × ${item.quantity}</p><div class="form-actions"><button type="button" class="text-link" data-decrease="${index}">−</button><button type="button" class="text-link" data-increase="${index}">+</button><button type="button" class="text-link" data-remove-cart="${index}">Remove</button></div></article>`
  ).join("");
  const total = state.cart.reduce((sum, item) => sum + Number(item.price || 0) * Number(item.quantity || 1), 0);
  $("#cart-total").textContent = formatUGX(total);
  $("#checkout-button").disabled = false;
  $$("[data-increase]").forEach((button) => button.addEventListener("click", () => changeQuantity(Number(button.dataset.increase), 1)));
  $$("[data-decrease]").forEach((button) => button.addEventListener("click", () => changeQuantity(Number(button.dataset.decrease), -1)));
  $$("[data-remove-cart]").forEach((button) => button.addEventListener("click", () => {
    state.cart.splice(Number(button.dataset.removeCart), 1);
    write("cart", state.cart);
    renderCart();
    updateCounts();
  }));
}

function changeQuantity(index, delta) {
  state.cart[index].quantity = Math.max(1, Number(state.cart[index].quantity || 1) + delta);
  write("cart", state.cart);
  renderCart();
  updateCounts();
}

$("#checkout-button").addEventListener("click", () => {
  if (!state.cart.length) {
    toast("Your cart is empty.");
    return;
  }
  window.location.href = "checkout.html";
});

function renderRecent() {
  const container = $("#recent-full");
  if (!state.recent.length) {
    container.innerHTML = "<p>No recently viewed products.</p>";
    container.className = "empty-state";
  } else {
    container.className = "wishlist-grid";
    container.innerHTML = state.recent.map((item) => `<article class="dashboard-content-card"><h2>${escapeHTML(item.name)}</h2><p>${escapeHTML(item.brand || "")}</p></article>`).join("");
  }
  $("#recent-products").innerHTML = state.recent.length ? state.recent.slice(0, 4).map((item) => `<span>${escapeHTML(item.name)}</span>`).join("") : "<p>No recently viewed products.</p>";
}

function clearRecent() {
  openConfirm("Clear browsing history?", "Recently viewed products will be removed from this account.", () => {
    state.recent = [];
    write("recent", state.recent);
    renderRecent();
    toast("Browsing history cleared.");
  });
}
$("#clear-recent").addEventListener("click", clearRecent);
$("#clear-recent-full").addEventListener("click", clearRecent);

function renderNotifications() {
  const container = $("#notification-list");
  if (!state.notifications.length) {
    container.className = "notification-list empty-state";
    container.innerHTML = "<h3>No notifications</h3><p>Order, account and delivery updates will appear here.</p>";
  } else {
    container.className = "notification-list";
    container.innerHTML = state.notifications.map((item, index) =>
      `<article class="${item.read ? "" : "unread"}"><span class="notification-dot"></span><div><strong>${escapeHTML(item.title)}</strong><p>${escapeHTML(item.message)}</p></div><button type="button" class="text-link" data-read-notification="${index}">${item.read ? "Read" : "Mark read"}</button></article>`
    ).join("");
    $$("[data-read-notification]").forEach((button) => button.addEventListener("click", async () => {
      const notification = state.notifications[Number(button.dataset.readNotification)];
      try {
        const result = await requestApi("notifications", "POST", { id: notification.id });
        state.notifications = result.data;
        renderNotifications();
        updateCounts();
      } catch (error) {
        toast(error.message);
      }
    }));
  }
  $("#notification-preview").innerHTML = state.notifications.length
    ? state.notifications.slice(0, 3).map((item) => `<article><strong>${escapeHTML(item.title)}</strong><p>${escapeHTML(item.message)}</p></article>`).join("")
    : '<div class="notification-empty">You have no notifications.</div>';
}
$("#notification-button").addEventListener("click", () => openSection("notifications"));
$("#mark-all-read").addEventListener("click", async () => {
  try {
    const result = await requestApi("notifications", "POST", { all: true });
    state.notifications = result.data;
    renderNotifications();
    updateCounts();
    toast("All notifications marked as read.");
  } catch (error) {
    toast(error.message);
  }
});

function renderOrders(filter = "all") {
  const container = $("#order-history");
  const orders = filter === "all" ? state.orders : state.orders.filter((order) => order.status === filter);
  if (!orders.length) {
    container.className = "record-list empty-state";
    container.innerHTML = `<h3>No ${filter === "all" ? "" : filter + " "}orders</h3><p>Your order history will appear here after checkout.</p>`;
  } else {
    container.className = "record-list";
    container.innerHTML = orders.map((order) => `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(order.status)}</p><h2>${escapeHTML(order.reference)}</h2><p>Placed ${escapeHTML(order.date || "")}</p><p>UGX ${formatUGX(order.total)}</p><button type="button" class="text-link">View order</button></article>`).join("");
  }
  $("#recent-orders").innerHTML = state.orders.length
    ? state.orders.slice(0, 3).map((order) => `<article><strong>${escapeHTML(order.reference)}</strong><span>${escapeHTML(order.status)}</span></article>`).join("")
    : '<h3>No recent orders</h3><p>Your purchases will appear here once an order is placed.</p>';
}
$$("[data-order-filter]").forEach((button) => button.addEventListener("click", () => {
  $$("[data-order-filter]").forEach((item) => item.classList.toggle("active", item === button));
  renderOrders(button.dataset.orderFilter);
}));

function renderPayments() {
  if (!state.payments.length) return;
  $("#payment-history").className = "record-list";
  $("#payment-history").innerHTML = state.payments.map((payment) => `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(payment.status)}</p><h2>${escapeHTML(payment.reference)}</h2><p>UGX ${formatUGX(payment.amount)} · ${escapeHTML(payment.method)}</p></article>`).join("");
}

function renderReviews() {
  const reviewed = new Set(state.reviews.map((review) => `${review.orderReference}:${review.productId}`));
  const eligible = state.orders.flatMap((order) => {
    const completed = order.paymentStatus === "Paid" && order.verified === true &&
      ["delivered", "completed"].includes(String(order.status).toLowerCase());
    if (!completed) return [];
    return (order.items || []).filter((item) =>
      item.id && !reviewed.has(`${order.reference}:${item.id}`)
    ).map((item) => ({ orderReference: order.reference, productId: item.id, productName: item.name }));
  });
  const submitted = state.reviews.map((review) => {
    const editable = Date.now() - Date.parse(review.createdAt) <= 604800000 && review.status !== "Removed";
    return `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(review.status)}${review.verifiedPurchase ? " · Verified purchase" : ""}</p><h2>${escapeHTML(review.productName || review.productId)}</h2><p>${"★".repeat(Number(review.rating))}</p><p>${escapeHTML(review.review)}</p>${review.sellerResponse ? `<blockquote><strong>Seller response · ${escapeHTML(review.sellerResponse.sellerName)}</strong><p>${escapeHTML(review.sellerResponse.message)}</p></blockquote>` : ""}${editable ? `<details><summary>Edit review</summary><form data-review-update="${escapeHTML(review.id)}"><label>Rating<select name="rating" required>${[1,2,3,4,5].map((rating) => `<option value="${rating}" ${Number(review.rating) === rating ? "selected" : ""}>${rating}</option>`).join("")}</select></label><label>Your review<textarea name="review" maxlength="3000" required>${escapeHTML(review.review)}</textarea></label><button class="button button--outline" type="submit">Save changes for moderation</button><p class="form-status" role="status"></p></form></details>` : ""}</article>`;
  }).join("");
  const forms = eligible.map((item) => `<form class="dashboard-content-card eligible-review-form" data-review-form data-order-reference="${escapeHTML(item.orderReference)}" data-product-id="${escapeHTML(item.productId)}"><p class="eyebrow">Eligible verified purchase</p><h2>${escapeHTML(item.productName || "Purchased product")}</h2><label>Rating<select name="rating" required><option value="">Choose a rating</option><option value="5">5 — Excellent</option><option value="4">4 — Good</option><option value="3">3 — Okay</option><option value="2">2 — Poor</option><option value="1">1 — Very poor</option></select></label><label>Your review<textarea name="review" minlength="5" maxlength="3000" required></textarea></label><button class="button button--green" type="submit">Submit review</button><p class="form-status" role="status"></p></form>`).join("");
  const container = $("#review-history");
  container.className = "review-list";
  container.innerHTML = submitted + forms || '<div class="empty-state"><h3>No eligible reviews</h3><p>A review becomes available after a paid order is delivered and verified.</p></div>';
  $$("[data-review-form]", container).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await requestApi("reviews", "POST", {
        productId: form.dataset.productId,
        orderReference: form.dataset.orderReference,
        rating: Number(form.elements.rating.value),
        review: form.elements.review.value.trim()
      });
      state.reviews.unshift(result.data);
      renderReviews();
      toast("Review submitted for moderation; it is not public yet.");
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
  $$("[data-review-update]", container).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await requestApi("review_update", "POST", {
        reviewId: form.dataset.reviewUpdate,
        rating: Number(form.elements.rating.value),
        review: form.elements.review.value.trim()
      });
      state.reviews = state.reviews.map((review) => review.id === result.data.id ? result.data : review);
      renderReviews();
      toast("Review changes submitted for moderation.");
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
}

const profileForm = $("#profile-form");
["name", "email", "phone", "country"].forEach((field) => {
  if (state.profile[field]) profileForm.elements[field].value = state.profile[field];
});
profileForm.elements.productUpdates.checked = Boolean(state.profile.productUpdates);
profileForm.elements.educationUpdates.checked = Boolean(state.profile.educationUpdates);
profileForm.addEventListener("submit", (event) => {
  event.preventDefault();
  saveProfile();
});

async function saveProfile() {
  const data = Object.fromEntries(new FormData(profileForm).entries());
  data.productUpdates = profileForm.elements.productUpdates.checked;
  data.educationUpdates = profileForm.elements.educationUpdates.checked;
  try {
    const result = await requestApi("profile", "POST", {
      fullName: data.name,
      email: data.email,
      phone: data.phone,
      country: data.country
    });
    await requestApi("privacy_preferences", "POST", {
      ...state.privacy,
      productUpdates: data.productUpdates,
      educationUpdates: data.educationUpdates
    });
    state.profile = { ...data, name: result.data.fullName };
    localStorage.setItem(STORE.profile, JSON.stringify(state.profile));
    const displayName = state.profile.name?.trim();
    if (displayName) {
      $("#customer-name").textContent = displayName;
      $("#welcome-title").textContent = `Welcome back, ${displayName.split(/\s+/)[0]}.`;
      const shortInitials = initials(displayName);
      ["sidebar-avatar", "header-avatar", "profile-avatar"].forEach((id) => $("#" + id).textContent = shortInitials);
    }
    $(".form-status", profileForm).textContent = "Profile changes saved to your account.";
  } catch (error) {
    $(".form-status", profileForm).textContent = error.message;
  }
}
profileForm.addEventListener("reset", () => setTimeout(() => {
  $(".form-status", profileForm).textContent = "Unsaved changes cancelled.";
}));

$("#password-form").addEventListener("submit", (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!form.checkValidity()) {
    form.reportValidity();
    return;
  }
  if (form.elements.newPassword.value !== form.elements.confirmPassword.value) {
    $(".form-status", form).textContent = "The new passwords do not match.";
    return;
  }
  requestApi("change_password", "POST", {
    currentPassword: form.elements.currentPassword.value,
    newPassword: form.elements.newPassword.value
  }).then(() => {
    form.reset();
    $(".form-status", form).textContent = "Password changed. This session remains active.";
  }).catch((error) => {
    $(".form-status", form).textContent = error.message;
  });
});

function renderSupportHistory() {
  const history = $("#support-history");
  if (!state.support.length) {
    history.innerHTML = "<h2>Previous support requests</h2><p>No support tickets submitted.</p>";
    return;
  }
  history.innerHTML = `<h2>Previous support requests</h2>${state.support.map((ticket) => {
    const events = (ticket.events || []).map((item) =>
      `<article class="ticket-event"><p>${escapeHTML(item.message || item.status || "Ticket updated")}</p><small>${escapeHTML(item.actorRole || "")} · ${escapeHTML(item.createdAt || "")}</small></article>`
    ).join("");
    const reply = !["Closed"].includes(ticket.status)
      ? `<form data-ticket-reply="${escapeHTML(ticket.reference)}"><label>Reply<textarea name="message" maxlength="5000" required></textarea></label><button class="button button--outline" type="submit">Send reply</button></form>`
      : "";
    const statusButton = ["Resolved", "Closed"].includes(ticket.status)
      ? `<button class="text-link" type="button" data-ticket-status="${escapeHTML(ticket.reference)}" data-next-status="${ticket.status === "Closed" ? "Open" : "Closed"}">${ticket.status === "Closed" ? "Reopen ticket" : "Close resolved ticket"}</button>`
      : "";
    return `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(ticket.status)} · ${escapeHTML(ticket.category)}</p><h2>${escapeHTML(ticket.reference)}</h2>${ticket.orderReference ? `<p>Order ${escapeHTML(ticket.orderReference)}</p>` : ""}<div class="ticket-timeline">${events}</div>${reply}${statusButton}</article>`;
  }).join("")}`;
  $$("[data-ticket-reply]", history).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (!form.reportValidity()) return;
    try {
      const result = await requestApi("ticket_message", "POST", {
        reference: form.dataset.ticketReply,
        message: form.elements.message.value.trim()
      });
      state.support = state.support.map((ticket) => ticket.reference === result.data.reference ? result.data : ticket);
      renderSupportHistory();
    } catch (error) {
      toast(error.message);
    }
  }));
  $$("[data-ticket-status]", history).forEach((button) => button.addEventListener("click", async () => {
    try {
      const result = await requestApi("ticket_status", "POST", {
        reference: button.dataset.ticketStatus,
        status: button.dataset.nextStatus
      });
      state.support = state.support.map((ticket) => ticket.reference === result.data.reference ? result.data : ticket);
      renderSupportHistory();
    } catch (error) {
      toast(error.message);
    }
  }));
}

function renderProductQuestions() {
  const container = $("#product-questions-history");
  if (!state.questions.length) {
    container.innerHTML = "<h2>Product questions</h2><p>No product questions submitted.</p>";
    return;
  }
  container.innerHTML = `<h2>Product questions</h2>${state.questions.map((question) => `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(question.status)} · ${escapeHTML(question.createdAt || "")}</p><p>${escapeHTML(question.question)}</p>${question.answer ? `<blockquote><strong>Seller reply · ${escapeHTML(question.answer.sellerName)}</strong><p>${escapeHTML(question.answer.message)}</p></blockquote>` : "<p>Awaiting a seller response.</p>"}</article>`).join("")}`;
}

$("#support-form").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!form.checkValidity()) {
    form.reportValidity();
    return;
  }
  const data = Object.fromEntries(new FormData(form).entries());
  try {
    const result = await requestApi("tickets", "POST", {
    category: data.category,
    orderReference: data.orderReference || "",
    message: data.message,
    });
    state.support.unshift(result.data);
    $(".form-status", form).textContent = `Support ticket ${result.data.reference} submitted.`;
    renderSupportHistory();
    form.reset();
  } catch (error) {
    $(".form-status", form).textContent = error.message;
  }
});

$("#tracking-form").addEventListener("submit", (event) => {
  event.preventDefault();
  const reference = event.currentTarget.elements.reference.value.trim();
  if (!reference) {
    event.currentTarget.elements.reference.focus();
    return;
  }
  const order = state.orders.find((item) => item.reference.toLowerCase() === reference.toLowerCase());
  $("#tracking-result").innerHTML = order
    ? `<article class="dashboard-content-card"><p class="eyebrow">${escapeHTML(order.status)}</p><h2>${escapeHTML(order.reference)}</h2><p>Verified status data must come from shipment records.</p></article>`
    : '<div class="empty-state"><h3>Order not found</h3><p>Check the reference or wait until the server has confirmed the order.</p></div>';
});

let pendingConfirmAction = null;
function openConfirm(title, message, action) {
  $("#confirm-title").textContent = title;
  $("#confirm-message").textContent = message;
  const dialog = $("#confirm-dialog");
  pendingConfirmAction = action;
  dialog.returnValue = "";
  dialog.addEventListener("close", () => {
    if (dialog.returnValue === "confirm" && typeof pendingConfirmAction === "function") {
      pendingConfirmAction();
    }
    pendingConfirmAction = null;
  }, { once: true });
  dialog.showModal();
}
$("#delete-account").addEventListener("click", () => openConfirm(
  "Request account deletion?",
  "This submits a deletion request for review. It does not immediately delete records that may need to be retained.",
  async () => {
    try {
      const result = await requestApi("privacy_requests", "POST", { type: "deletion" });
      toast(`Deletion request ${result.data.reference} submitted for review.`);
    } catch (error) {
      toast(error.message);
    }
  }
));

$("#request-data").addEventListener("click", async () => {
  try {
    const result = await requestApi("privacy_export");
    const blob = new Blob([JSON.stringify(result.data, null, 2)], { type: "application/json" });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = "allmyskin-account-data.json";
    link.click();
    URL.revokeObjectURL(url);
    toast("Your account data export has been downloaded.");
  } catch (error) {
    toast(error.message);
  }
});

$("#marketing-consent").checked = Boolean(state.privacy.marketing);
$("#analytics-consent").checked = Boolean(state.privacy.analytics);
$("#marketing-consent").addEventListener("change", (event) => {
  state.privacy.marketing = event.target.checked;
  requestApi("privacy_preferences", "POST", state.privacy)
    .catch((error) => toast(error.message));
});
$("#analytics-consent").addEventListener("change", (event) => {
  state.privacy.analytics = event.target.checked;
  requestApi("privacy_preferences", "POST", state.privacy)
    .catch((error) => toast(error.message));
});

renderAddresses();
renderWishlist();
renderCart();
renderRecent();
renderNotifications();
renderOrders();
renderPayments();
renderReviews();
renderSupportHistory();
updateCounts();

$("#dashboard-signout").addEventListener("click", async (event) => {
  event.preventDefault();
  try {
    await requestApi("logout", "POST", {});
    localStorage.removeItem("ams_buyer_profile");
    window.location.replace("auth.html#customer-login");
  } catch (error) {
    toast(`Sign-out failed: ${error.message}`);
  }
});

async function initializeBuyerAccount() {
  try {
    const session = await requestApi("session");
    if (!session.data || session.data.role !== "buyer") {
      window.location.replace("auth.html#customer-login");
      return;
    }
    const [profileResult, addressesResult, cartResult, wishlistResult, ordersResult, reviewsResult, notificationsResult, ticketsResult, questionsResult, preferencesResult] = await Promise.all([
      requestApi("profile"),
      requestApi("addresses"),
      requestApi("cart"),
      requestApi("wishlist"),
      requestApi("orders"),
      requestApi("reviews"),
      requestApi("notifications"),
      requestApi("tickets"),
      requestApi("questions"),
      requestApi("privacy_preferences")
    ]);
    state.profile = {
      ...state.profile,
      name: profileResult.data.fullName,
      email: profileResult.data.email,
      phone: profileResult.data.phone,
      country: profileResult.data.country
    };
    state.addresses = addressesResult.data || [];
    const serverCart = Array.isArray(cartResult.data) ? cartResult.data : [];
    const mergedCart = [...serverCart];
    state.cart.forEach((localItem) => {
      const savedItem = mergedCart.find((item) => item.id === localItem.id);
      if (savedItem) {
        savedItem.quantity = Math.max(Number(savedItem.quantity || 1), Number(localItem.quantity || 1));
      } else {
        mergedCart.push(localItem);
      }
    });
    state.cart = mergedCart;
    state.wishlist = wishlistResult.data || [];
    state.orders = ordersResult.data || [];
    state.reviews = reviewsResult.data || [];
    state.notifications = notificationsResult.data || [];
    state.support = ticketsResult.data || [];
    state.questions = questionsResult.data || [];
    state.privacy = preferencesResult.data || { marketing: false, analytics: false };
    Object.entries({
      profile: state.profile,
      addresses: state.addresses,
      cart: state.cart,
      wishlist: state.wishlist,
      orders: state.orders
    }).forEach(([key, value]) => localStorage.setItem(STORE[key], JSON.stringify(value)));
    serverSessionReady = true;
    if (JSON.stringify(state.cart) !== JSON.stringify(serverCart)) {
      await requestApi("cart", "POST", { items: state.cart });
    }

    profileForm.elements.name.value = state.profile.name || "";
    profileForm.elements.email.value = state.profile.email || "";
    profileForm.elements.phone.value = state.profile.phone || "";
    profileForm.elements.country.value = state.profile.country || "Uganda";
    profileForm.elements.productUpdates.checked = Boolean(state.privacy.productUpdates);
    profileForm.elements.educationUpdates.checked = Boolean(state.privacy.educationUpdates);
    $("#customer-name").textContent = state.profile.name || "Buyer";
    $("#welcome-title").textContent = `Welcome back, ${(state.profile.name || "Buyer").split(/\s+/)[0]}.`;
    const avatar = initials(state.profile.name || "");
    ["sidebar-avatar", "header-avatar", "profile-avatar"].forEach((id) => $("#" + id).textContent = avatar);
    renderAddresses();
    renderWishlist();
    renderCart();
    renderOrders();
    renderReviews();
    renderNotifications();
    renderSupportHistory();
    renderProductQuestions();
    $("#marketing-consent").checked = Boolean(state.privacy.marketing);
    $("#analytics-consent").checked = Boolean(state.privacy.analytics);
    updateCounts();
    document.body.classList.add("dashboard-authenticated");
  } catch (error) {
    toast(`Could not load your account: ${error.message}`);
    window.location.replace("auth.html#customer-login");
  }
}

initializeBuyerAccount();
