const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];

$("#year").textContent = new Date().getFullYear();

const announcement = $(".announcement");
$(".announcement__close").addEventListener("click", () => {
  announcement.remove();
});

const mobileMenu = $("#mobile-menu");
const menuBackdrop = $(".menu-backdrop");
const menuButton = $(".menu-button");

function setMobileMenu(open) {
  mobileMenu.classList.toggle("open", open);
  menuBackdrop.classList.toggle("open", open);
  mobileMenu.setAttribute("aria-hidden", String(!open));
  menuButton.setAttribute("aria-expanded", String(open));
  document.body.classList.toggle("locked", open);
}

menuButton.addEventListener("click", () => setMobileMenu(true));
$(".menu-close").addEventListener("click", () => setMobileMenu(false));
menuBackdrop.addEventListener("click", () => setMobileMenu(false));
$$( "[data-mobile-target]" ).forEach((button) => {
  button.addEventListener("click", () => {
    const target = $("#" + button.dataset.mobileTarget);
    target.classList.toggle("open");
    button.querySelector("span").textContent = target.classList.contains("open") ? "−" : "+";
  });
});
$$(".mobile-menu nav a").forEach((link) => link.addEventListener("click", () => setMobileMenu(false)));

const megaMenu = $("#mega-menu");
const megaContent = $("#mega-menu-content");
const megaData = {
  shop: {
    title: "Shop All",
    columns: [
      ["Shop", ["New Arrivals", "Bestsellers", "Offers", "Gift sets"]],
      ["Face", ["Cleansers", "Moisturisers", "Serums", "Sunscreens"]],
      ["Body", ["Body lotions", "Body washes", "Treatments", "Lip care"]],
      ["Discover", ["All brands", "Verified sellers", "Skin concerns", "Ingredients"]]
    ]
  },
  concerns: {
    title: "Skin Concerns",
    columns: [
      ["Dryness & eczema", ["Eczema-prone skin", "Very dry skin"]],
      ["Blemish care", ["Acne-prone skin", "Congested skin"]],
      ["Tone & texture", ["Hyperpigmentation", "Uneven skin tone"]],
      ["Sensitivity", ["Sensitive skin", "Rosacea and redness", "Psoriasis-related skincare"]]
    ]
  },
  categories: {
    title: "Categories",
    columns: [
      ["Face care", ["Cleansers", "Moisturisers", "Serums", "Sunscreens"]],
      ["Treatment", ["Exfoliators", "Face oils", "Masks", "Spot care"]],
      ["Body care", ["Body lotions", "Body washes", "Soaps", "Hand care"]],
      ["Special care", ["Sensitive skin", "Lip care", "Sun care", "Baby care"]]
    ]
  }
};

function renderMegaMenu(key) {
  const menu = megaData[key];
  if (!menu) return;
  megaContent.innerHTML = menu.columns.map(([heading, links]) =>
    `<div class="mega-column"><h3>${heading}</h3>${links.map((link) => `<a href="#featured">${link}</a>`).join("")}</div>`
  ).join("");
  megaMenu.classList.add("open");
  megaMenu.setAttribute("aria-hidden", "false");
}

$$(".nav-trigger").forEach((trigger) => {
  trigger.addEventListener("mouseenter", () => renderMegaMenu(trigger.dataset.menu));
  trigger.addEventListener("click", () => {
    const isOpen = megaMenu.classList.contains("open") && megaMenu.dataset.current === trigger.dataset.menu;
    megaMenu.dataset.current = trigger.dataset.menu;
    isOpen ? closeMegaMenu() : renderMegaMenu(trigger.dataset.menu);
  });
});

function closeMegaMenu() {
  megaMenu.classList.remove("open");
  megaMenu.setAttribute("aria-hidden", "true");
  delete megaMenu.dataset.current;
}

$(".header-inner").addEventListener("mouseleave", closeMegaMenu);
megaMenu.addEventListener("mouseleave", closeMegaMenu);

const searchInput = $("#site-search");
const searchSuggestions = $("#search-suggestions");
const searchTerms = [
  "Sensitive skin", "Eczema-prone skin", "Acne-prone skin", "Hyperpigmentation",
  "Moisturisers", "Sunscreens", "Serums", "Cleansers",
  "Niacinamide", "Ceramides", "Vitamin C", "Glycerin"
];

async function updateSuggestions() {
  const query = searchInput.value.trim().toLowerCase();
  if (!query) {
    searchSuggestions.hidden = true;
    return;
  }
  const matches = searchTerms.filter((term) => term.toLowerCase().includes(query)).slice(0, 6);
  let backendMatches = [];
  try {
    const response = await fetch(`api.php?action=search&q=${encodeURIComponent(searchInput.value.trim())}`);
    if (response.ok) {
      const payload = await response.json();
      backendMatches = (payload.data || []).slice(0, 5).map((product) => product.name);
    }
  } catch {}
  const combinedMatches = [...new Set([...backendMatches, ...matches])].slice(0, 8);
  searchSuggestions.innerHTML = combinedMatches.length
    ? combinedMatches.map((term) => `<button type="button"><span>${term}</span></button>`).join("")
    : `<button type="button"><span>Search for “${searchInput.value.trim()}”</span></button>`;
  searchSuggestions.hidden = false;
  $$("#search-suggestions button").forEach((button) => {
    button.addEventListener("click", () => {
      searchInput.value = button.textContent.trim();
      searchSuggestions.hidden = true;
      showToast(`Showing discovery options for "${button.textContent.trim()}\"`);
      $("#featured").scrollIntoView({ behavior: "smooth" });
    });
  });
}

searchInput.addEventListener("input", updateSuggestions);
searchInput.addEventListener("focus", () => { if (searchInput.value) updateSuggestions(); });
document.addEventListener("click", (event) => {
  if (!event.target.closest(".search-shell")) searchSuggestions.hidden = true;
});
$("#header-search").addEventListener("click", () => {
  searchInput.scrollIntoView({ behavior: "smooth", block: "center" });
  setTimeout(() => searchInput.focus(), 350);
});
$("#search-submit").addEventListener("click", () => {
  if (!searchInput.value.trim()) {
    searchInput.focus();
    return;
  }
  searchSuggestions.hidden = true;
  showToast(`Showing discovery options for "${searchInput.value.trim()}\"`);
  $("#featured").scrollIntoView({ behavior: "smooth" });
});

const cartDrawer = $("#cart-drawer");
const drawerBackdrop = $(".drawer-backdrop");
function setCart(open) {
  cartDrawer.classList.toggle("open", open);
  drawerBackdrop.classList.toggle("open", open);
  cartDrawer.setAttribute("aria-hidden", String(!open));
  document.body.classList.toggle("locked", open);
}
$("#cart-button").addEventListener("click", () => setCart(true));
$(".cart-close").addEventListener("click", () => setCart(false));
drawerBackdrop.addEventListener("click", () => setCart(false));

let toastTimer;
function showToast(message) {
  const toast = $("#toast");
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove("show"), 2600);
}

$("#wishlist-button").addEventListener("click", () => showToast("Sign in to save products to your wishlist."));
$(".account-button").addEventListener("click", () => showToast("Account access will be available with marketplace checkout."));
$(".mobile-account").addEventListener("click", () => showToast("Account access will be available with marketplace checkout."));

$$("[data-concern]").forEach((card) => {
  card.addEventListener("click", () => {
    showToast(`${card.dataset.concern} discovery selected`);
  });
});

$("#newsletter-form").addEventListener("submit", (event) => {
  event.preventDefault();
  const emailInput = $("#newsletter-email");
  const status = $("#newsletter-status");
  const email = emailInput.value.trim();

  status.classList.remove("error", "success");
  if (!email || !emailInput.checkValidity()) {
    status.textContent = "Please enter a valid email address.";
    status.classList.add("error");
    emailInput.focus();
    return;
  }

  status.textContent = "Thank you — you’re on the AllMySkin list.";
  status.classList.add("success");
  emailInput.value = "";
});
