const $ = (selector, scope = document) => scope.querySelector(selector);
const $$ = (selector, scope = document) => [...scope.querySelectorAll(selector)];

function selectHashView() {
  const hash = window.location.hash;
  if (hash === "#seller") {
    $('[data-account-view="seller"]').click();
  } else {
    $('[data-account-view="customer"]').click();
  }
  if (hash === "#customer-register") {
    $('[data-auth-tab="register"]').click();
  }
}

$$("[data-account-view]").forEach((button) => {
  button.addEventListener("click", () => {
    $$("[data-account-view]").forEach((item) => {
      item.classList.toggle("active", item === button);
      item.setAttribute("aria-selected", String(item === button));
    });
    $("#customer-view").classList.toggle("active", button.dataset.accountView === "customer");
    $("#seller-view").classList.toggle("active", button.dataset.accountView === "seller");
  });
});

$$("[data-auth-tab]").forEach((button) => {
  button.addEventListener("click", () => {
    $$("[data-auth-tab]").forEach((item) => {
      item.classList.toggle("active", item === button);
      item.setAttribute("aria-selected", String(item === button));
    });
    $$("[data-auth-form]").forEach((form) => form.classList.toggle("active", form.dataset.authForm === button.dataset.authTab));
  });
});

$$("[data-password-toggle]").forEach((button) => {
  button.addEventListener("click", () => {
    const input = button.parentElement.querySelector("input");
    const show = input.type === "password";
    input.type = show ? "text" : "password";
    button.textContent = show ? "Hide" : "Show";
    button.setAttribute("aria-label", show ? "Hide password" : "Show password");
  });
});

function passwordScore(password) {
  let score = 0;
  if (password.length >= 8) score++;
  if (/[A-Z]/.test(password) && /[a-z]/.test(password)) score++;
  if (/\d/.test(password)) score++;
  if (/[^A-Za-z0-9]/.test(password)) score++;
  return score;
}

const registrationPassword = $("#customer-register input[name='password']");
registrationPassword?.addEventListener("input", () => {
  $(".strength").dataset.score = String(passwordScore(registrationPassword.value));
});

function setStatus(form, message, success = false) {
  const status = $(".form-status", form);
  if (!status) return;
  status.textContent = message;
  status.classList.toggle("success", success);
}

function validateForm(form) {
  let valid = true;
  $$("input, select, textarea", form).forEach((field) => {
    if (field.type === "file") return;
    if (!field.checkValidity()) valid = false;
  });
  return valid;
}

async function phpApi(action, method = "GET", body = null) {
  const options = { method, credentials: "same-origin", headers: {}, signal: AbortSignal.timeout(10000) };
  if (body) {
    options.headers["Content-Type"] = "application/json";
    options.body = JSON.stringify(body);
    const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
    const csrfPayload = await csrfResponse.json();
    if (!csrfResponse.ok || !csrfPayload.data?.token) {
      throw new Error("Could not establish a secure session. Refresh and try again.");
    }
    options.headers["X-CSRF-Token"] = csrfPayload.data.token;
  }
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
  let payload;
  try {
    payload = await response.json();
  } catch {
    throw new Error("The server returned an invalid response.");
  }
  if (!response.ok) throw new Error(payload.error || "The request could not be completed.");
  return payload;
}

$("#customer-login").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!validateForm(form)) {
    setStatus(form, "Enter your email or phone and password.");
    return;
  }
  const identity = form.elements.identity.value.trim().toLowerCase();
  try {
    const result = await phpApi("login", "POST", {
      identity,
      password: form.elements.password.value
    });
    if (result.data.role !== "buyer") {
      setStatus(form, "This account does not have buyer access.");
      return;
    }
    localStorage.setItem("ams_buyer_profile", JSON.stringify({
      name: result.data.fullName,
      email: result.data.email,
      country: "Uganda",
      productUpdates: false,
      educationUpdates: false
    }));
    setStatus(form, "Sign-in complete.", true);
    setTimeout(() => { window.location.href = "account.php"; }, 500);
    return;
  } catch (error) {
    setStatus(form, error.message);
    return;
  }
});

$("#customer-register").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!validateForm(form)) {
    setStatus(form, "Complete all required fields and accept the policies.");
    return;
  }
  const password = $("input[name='password']", form).value;
  const confirmation = $("input[name='confirmPassword']", form).value;
  if (password !== confirmation) {
    setStatus(form, "Password confirmation does not match.");
    return;
  }
  if (passwordScore(password) < 2) {
    setStatus(form, "Choose a stronger password with at least 8 characters.");
    return;
  }
  const account = {
    fullName: $("input[name='fullName']", form).value.trim(),
    email: $("input[name='email']", form).value.trim(),
    phone: $("input[name='phone']", form).value.trim(),
    country: $("select[name='country']", form).value
  };
  try {
    const result = await phpApi("register", "POST", { ...account, fullName: account.fullName, password });
    localStorage.setItem("ams_buyer_profile", JSON.stringify({
      name: result.data.fullName,
      email: result.data.email,
      country: account.country,
      productUpdates: false,
      educationUpdates: false
    }));
    setStatus(form, "Account created and signed in.", true);
    setTimeout(() => { window.location.href = "account.php"; }, 700);
    return;
  } catch (error) {
    setStatus(form, error.message);
    return;
  }
});

$("#seller-login").addEventListener("submit", async (event) => {
  event.preventDefault();
  const form = event.currentTarget;
  if (!validateForm(form)) {
    setStatus(form, "Enter your registered email or phone and password.");
    return;
  }
  try {
    const result = await phpApi("login", "POST", {
      identity: form.elements.identity.value.trim(),
      password: form.elements.password.value
    });
    if (result.data.role !== "seller") {
      setStatus(form, "This account has not been approved for seller access.");
      return;
    }
    setStatus(form, "Seller sign-in complete.", true);
    setTimeout(() => { window.location.href = "seller.php#overview"; }, 500);
  } catch (error) {
    setStatus(form, error.message);
  }
});

$("[data-seller-apply]").addEventListener("click", () => {
  $("#seller-login").hidden = true;
  $("#seller-application").hidden = false;
});

const sellerApplication = $("#seller-application");
let sellerStep = 1;

function showSellerStep(step) {
  sellerStep = step;
  $$(".seller-step").forEach((section) => section.classList.toggle("active", Number(section.dataset.sellerStep) === step));
  $$(".step-indicator button").forEach((button) => button.classList.toggle("active", Number(button.dataset.step) <= step));
  $('[data-step-back]').hidden = step === 1;
  $('[data-step-next]').textContent = step === 5 ? "Submit application" : "Continue";

  if (step === 5) {
    const fields = [
      ["Applicant", $("input[name='legalName']", sellerApplication).value],
      ["Business", $("input[name='businessName']", sellerApplication).value],
      ["Store", $("input[name='storeName']", sellerApplication).value],
      ["Country", $("select[name='sellerCountry']", sellerApplication).value],
      ["Email", $("input[name='sellerEmail']", sellerApplication).value]
    ];
    $("#seller-review").innerHTML = fields.map(([label, value]) =>
      `<p><strong>${label}</strong>${value || "Not provided"}</p>`
    ).join("");
  }
}

$$(".step-indicator button").forEach((button) => {
  button.addEventListener("click", () => showSellerStep(Number(button.dataset.step)));
});

$("[data-step-back]").addEventListener("click", () => showSellerStep(Math.max(1, sellerStep - 1)));
$("[data-step-next]").addEventListener("click", () => {
  const activeStep = $(`.seller-step[data-seller-step="${sellerStep}"]`);
  const requiredFields = $$("input, select, textarea", activeStep).filter((field) => field.required);
  const invalid = requiredFields.find((field) => !field.checkValidity());

  if (sellerStep < 5 && invalid) {
    invalid.reportValidity();
    setStatus(sellerApplication, "Complete the required information before continuing.");
    return;
  }

  if (sellerStep === 5) {
    if (!validateForm(activeStep)) {
      setStatus(sellerApplication, "Accept all required agreements before submission.");
      return;
    }
    setStatus(sellerApplication, "Seller applications are not connected to the server yet. Your details have not been submitted.");
    return;
  }
  showSellerStep(sellerStep + 1);
  setStatus(sellerApplication, "");
});

const recoveryDialog = $("#recovery-dialog");
$$("[data-recovery]").forEach((button) => {
  button.addEventListener("click", () => recoveryDialog.showModal());
});
$(".dialog-close").addEventListener("click", () => recoveryDialog.close());
$("#recovery-form").addEventListener("submit", (event) => {
  event.preventDefault();
  const identity = $("input[name='recoveryIdentity']", event.currentTarget);
  if (!identity.checkValidity()) {
    setStatus(event.currentTarget, "Enter an email address or phone number.");
    return;
  }
  setStatus(event.currentTarget, "Password reset delivery is not configured yet. No reset message was sent.");
});

$$("[data-google]").forEach((button) => {
  button.addEventListener("click", () => showToast("Google sign-in requires configured OAuth credentials."));
});

let toastTimer;
function showToast(message) {
  const toast = $("#toast");
  toast.textContent = message;
  toast.classList.add("show");
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => toast.classList.remove("show"), 2600);
}

selectHashView();
window.addEventListener("hashchange", selectHashView);
