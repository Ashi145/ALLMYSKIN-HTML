const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];
const allowedRoles = ["admin", "super_admin", "moderator", "support_staff"];
let currentRole = "";

function escapeHTML(value) {
  const element = document.createElement("span");
  element.textContent = value ?? "";
  return element.innerHTML;
}

async function adminApi(action, method = "GET", data = null) {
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
  if (!response.ok) throw new Error(payload.error || "Administrator request failed.");
  return payload;
}

function showConsole(user) {
  currentRole = user.role;
  $("#admin-console").hidden = false;
  $("#admin-signout").hidden = false;
  if (!["admin", "super_admin", "moderator"].includes(currentRole)) {
    $('[data-admin-view="reports"]').hidden = true;
    $('[data-admin-view="reviews"]').hidden = true;
    $('[data-admin-view="catalog"]').hidden = true;
    $('[data-admin-view="audit"]').hidden = true;
    $('[data-admin-view="help"]').hidden = true;
  }
  loadCurrentView("overview");
}

async function initialize() {
  try {
    const session = await adminApi("session");
    if (session.data && allowedRoles.includes(session.data.role)) showConsole(session.data);
    else window.location.replace("admin-login.html");
  } catch {
    $("#admin-load-error").hidden = false;
  }
}

$("#admin-signout").addEventListener("click", async () => {
  try {
    await adminApi("logout", "POST", {});
    window.location.replace("admin-login.html");
  } catch (error) {
    $("#admin-signout").textContent = error.message;
  }
});

$$("[data-admin-view]").forEach((button) => button.addEventListener("click", () => {
  $$("[data-admin-view]").forEach((item) => item.classList.toggle("active", item === button));
  $$("[data-admin-panel]").forEach((panel) => panel.classList.toggle("active", panel.dataset.adminPanel === button.dataset.adminView));
  loadCurrentView(button.dataset.adminView);
}));

function showError(container, error) {
  container.innerHTML = `<p class="admin-empty">${escapeHTML(error.message)}</p>`;
}

async function loadCurrentView(view) {
  const panel = $(`[data-admin-panel="${view}"]`);
  if (!panel) return;
  const container = panel.querySelector("[id$='-list'], #admin-metrics");
  if (container) container.innerHTML = '<p class="admin-empty">Loading verified records…</p>';
  try {
    if (view === "overview") return await loadAnalytics();
    if (view === "tickets") return await loadTickets();
    if (view === "reports") return await loadReports();
    if (view === "reviews") return await loadReviews();
    if (view === "catalog") return await loadCatalog();
    if (view === "help") return await loadHelp();
    if (view === "audit") return await loadAudit();
  } catch (error) {
    if (container) showError(container, error);
  }
}

async function loadAnalytics() {
  const { data } = await adminApi("admin_analytics");
  const metrics = [
    ["Published reviews", data.publishedReviews],
    ["Average published rating", data.averagePublishedRating ?? "No data"],
    ["Reviews awaiting moderation", data.reviewsAwaitingModeration],
    ["Reported content", data.reportedContent],
    ["Open support tickets", data.openSupportTickets],
    ["Resolved support tickets", data.resolvedSupportTickets]
  ];
  $("#admin-metrics").innerHTML = metrics.map(([label, value]) => `<article><span>${escapeHTML(label)}</span><strong>${escapeHTML(value)}</strong></article>`).join("");
}

async function loadTickets() {
  const { data } = await adminApi("admin_tickets");
  const target = $("#admin-ticket-list");
  if (!data.length) return target.innerHTML = '<p class="admin-empty">No support tickets.</p>';
  target.innerHTML = data.map((ticket) => {
    const statuses = ["Assigned", "Under review", "Awaiting customer response", "Awaiting seller response", "Resolved", "Closed", "Escalated"];
    const priorities = ["Low", "Normal", "High", "Urgent"];
    const statusOptions = statuses.map((status) => `<option ${ticket.status === status ? "selected" : ""}>${status}</option>`).join("");
    const priorityOptions = priorities.map((priority) => `<option ${ticket.priority === priority ? "selected" : ""}>${priority}</option>`).join("");
    return `<article class="admin-record"><p class="eyebrow">${escapeHTML(ticket.status)} · ${escapeHTML(ticket.priority)} · ${escapeHTML(ticket.category)}</p><h2>${escapeHTML(ticket.reference)}</h2><p>Owner role: ${escapeHTML(ticket.ownerRole)} · Order: ${escapeHTML(ticket.orderReference || "Not linked")}</p>${(ticket.events || []).map((item) => `<blockquote><strong>${escapeHTML(item.type)} · ${escapeHTML(item.actorRole)}</strong><p>${escapeHTML(item.message || item.status || "")}</p><small>${escapeHTML(item.createdAt)}</small></blockquote>`).join("")}<form data-admin-ticket="${escapeHTML(ticket.reference)}"><label>Public message<textarea name="message" maxlength="5000"></textarea></label><button class="button button--outline" name="operation" value="message">Send public message</button><label>Private internal note<textarea name="internalNote" maxlength="5000"></textarea></label><button class="button button--outline" name="operation" value="internal_note">Add private note</button><label>Status<select name="status">${statusOptions}</select></label><label>Priority<select name="priority">${priorityOptions}</select></label><label>Assign to staff account ID<input name="assignee" value="${escapeHTML(ticket.assignedTo || "")}" /></label><button class="button button--green" name="operation" value="status">Update ticket</button><p class="form-status" role="status"></p></form></article>`;
  }).join("");
  $$("[data-admin-ticket]", target).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    const operation = event.submitter.value;
    const data = { reference: form.dataset.adminTicket, operation };
    if (operation === "message") data.message = form.elements.message.value.trim();
    if (operation === "internal_note") data.message = form.elements.internalNote.value.trim();
    if (operation === "status") {
      data.status = form.elements.status.value;
      data.priority = form.elements.priority.value;
      data.assignee = form.elements.assignee.value.trim();
    }
    try {
      await adminApi("admin_tickets", "POST", data);
      await loadTickets();
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
}

async function loadReports() {
  const { data } = await adminApi("admin_reports");
  const target = $("#admin-report-list");
  if (!data.length) return target.innerHTML = '<p class="admin-empty">No marketplace reports.</p>';
  target.innerHTML = data.map((report) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(report.status)} · ${escapeHTML(report.category)}</p><h2>${escapeHTML(report.reference)}</h2><p>Reported ${escapeHTML(report.entityType)} reference ${escapeHTML(report.entityId)}</p><p>${escapeHTML(report.description)}</p><form data-admin-report="${escapeHTML(report.reference)}"><label>Resolution<select name="status"><option>Under review</option><option>Additional information required</option><option>Action taken</option><option>No violation found</option><option>Closed</option></select></label><label>Resolution notes<textarea name="resolutionNotes" maxlength="3000" required></textarea></label><button class="button button--green" type="submit">Record decision</button><p class="form-status" role="status"></p></form></article>`).join("");
  $$("[data-admin-report]", target).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    try {
      await adminApi("admin_reports", "POST", {
        reference: form.dataset.adminReport,
        status: form.elements.status.value,
        resolutionNotes: form.elements.resolutionNotes.value.trim()
      });
      await loadReports();
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
}

async function loadReviews() {
  const { data } = await adminApi("admin_reviews");
  const target = $("#admin-review-list");
  if (!data.length) return target.innerHTML = '<p class="admin-empty">No customer reviews.</p>';
  target.innerHTML = data.map((review) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(review.status)} · ${review.verifiedPurchase ? "Verified purchase" : "Unverified"}</p><h2>${escapeHTML(review.productId)}</h2><p>${Number(review.rating)} / 5</p><p>${escapeHTML(review.review)}</p><form data-admin-review="${escapeHTML(review.id)}"><label>Action<select name="status"><option>Published</option><option>Hidden</option><option>Removed</option></select></label><label>Moderation reason<textarea name="reason" maxlength="1000" required></textarea></label><button class="button button--green" type="submit">Record moderation</button><p class="form-status" role="status"></p></form></article>`).join("");
  $$("[data-admin-review]", target).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    try {
      await adminApi("admin_reviews", "POST", {
        reviewId: form.dataset.adminReview,
        status: form.elements.status.value,
        reason: form.elements.reason.value.trim()
      });
      await loadReviews();
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
}

async function loadCatalog() {
  const [stores, products] = await Promise.all([
    adminApi("admin_stores"),
    adminApi("admin_products")
  ]);
  $("#admin-store-list").innerHTML = stores.data.length
    ? stores.data.map((store) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(store.status)} store · ${escapeHTML(store.country)}</p><h2>${escapeHTML(store.storeName)}</h2><p>${escapeHTML(store.description)}</p><form data-admin-store="${escapeHTML(store.sellerId)}"><label>Decision<select name="status"><option>Approved</option><option>Rejected</option><option>Under review</option></select></label><label>Reason<textarea name="reason" maxlength="1500" required></textarea></label><button class="button button--green" type="submit">Record store decision</button><p class="form-status" role="status"></p></form></article>`).join("")
    : '<p class="admin-empty">No stores awaiting approval.</p>';
  $("#admin-product-list").innerHTML = products.data.length
    ? products.data.map((product) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(product.status)} product · ${escapeHTML(product.category)}</p><h2>${escapeHTML(product.name)} · ${escapeHTML(product.brand)}</h2><p>UGX ${escapeHTML(product.price)} · Stock ${escapeHTML(product.stock)}</p><p>${escapeHTML(product.description)}</p><p><strong>Ingredients:</strong> ${escapeHTML(product.ingredients || "Not supplied")}</p><p><strong>Warnings:</strong> ${escapeHTML(product.warnings || "Not supplied")}</p><form data-admin-product="${escapeHTML(product.id)}"><label>Decision<select name="status"><option>Approved</option><option>Rejected</option><option>Under review</option></select></label><label>Reason<textarea name="reason" maxlength="1500" required></textarea></label><button class="button button--green" type="submit">Record product decision</button><p class="form-status" role="status"></p></form></article>`).join("")
    : '<p class="admin-empty">No products awaiting approval.</p>';
  $$("[data-admin-store]", $("#admin-store-list")).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    try {
      await adminApi("admin_stores", "POST", {
        sellerId: form.dataset.adminStore,
        status: form.elements.status.value,
        reason: form.elements.reason.value.trim()
      });
      await loadCatalog();
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
  $$("[data-admin-product]", $("#admin-product-list")).forEach((form) => form.addEventListener("submit", async (event) => {
    event.preventDefault();
    try {
      await adminApi("admin_products", "POST", {
        productId: form.dataset.adminProduct,
        status: form.elements.status.value,
        reason: form.elements.reason.value.trim()
      });
      await loadCatalog();
    } catch (error) {
      $(".form-status", form).textContent = error.message;
    }
  }));
}

async function loadHelp() {
  const { data } = await adminApi("help_articles");
  const target = $("#admin-help-list");
  target.innerHTML = data.length ? data.map((article) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(article.category)} · ${escapeHTML(article.status)}</p><h2>${escapeHTML(article.title)}</h2><p>${escapeHTML(article.body.slice(0, 240))}</p><button class="button button--outline" type="button" data-edit-help="${escapeHTML(article.id)}">Edit</button></article>`).join("") : '<p class="admin-empty">No published help articles. Create the first article above.</p>';
  $$("[data-edit-help]", target).forEach((button) => button.addEventListener("click", () => {
    const article = data.find((item) => item.id === button.dataset.editHelp);
    if (!article) return;
    Object.entries(article).forEach(([key, value]) => {
      if (adminHelpForm.elements[key]) adminHelpForm.elements[key].value = value;
    });
  }));
}

const adminHelpForm = $("#admin-help-form");
adminHelpForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  try {
    await adminApi("help_articles", "POST", Object.fromEntries(new FormData(adminHelpForm).entries()));
    adminHelpForm.reset();
    $(".form-status", adminHelpForm).textContent = "Article saved.";
    await loadHelp();
  } catch (error) {
    $(".form-status", adminHelpForm).textContent = error.message;
  }
});

async function loadAudit() {
  const { data } = await adminApi("audit_events");
  const target = $("#admin-audit-list");
  target.innerHTML = data.length ? data.map((item) => `<article class="admin-record"><p class="eyebrow">${escapeHTML(item.timestamp)} · ${escapeHTML(item.action)}</p><p>${escapeHTML(item.actorId || "Unauthenticated actor")} · ${escapeHTML(item.entityType)} ${escapeHTML(item.entityId)}</p></article>`).join("") : '<p class="admin-empty">No audit events have been recorded.</p>';
}

initialize();
