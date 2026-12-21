const form = document.querySelector("#admin-login-form");
const allowedRoles = ["admin", "super_admin", "moderator", "support_staff"];

async function adminLoginApi(action, data = null) {
  const options = { method: data ? "POST" : "GET", credentials: "same-origin", headers: {} };
  if (data) {
    const csrfResponse = await fetch("api.php?action=csrf", { credentials: "same-origin" });
    const csrf = await csrfResponse.json();
    if (!csrfResponse.ok || !csrf.data?.token) throw new Error("Secure session unavailable. Refresh and try again.");
    options.headers = {
      "Content-Type": "application/json",
      "X-CSRF-Token": csrf.data.token
    };
    options.body = JSON.stringify(data);
  }
  const response = await fetch(`api.php?action=${encodeURIComponent(action)}`, options);
  const payload = await response.json();
  if (!response.ok) throw new Error(payload.error || "Could not sign in.");
  return payload;
}

form.addEventListener("submit", async (event) => {
  event.preventDefault();
  const status = form.querySelector(".form-status");
  const button = form.querySelector("button[type='submit']");
  button.disabled = true;
  try {
    const result = await adminLoginApi("login", {
      identity: form.elements.identity.value.trim(),
      password: form.elements.password.value
    });
    if (!allowedRoles.includes(result.data.role)) {
      await adminLoginApi("logout", {});
      throw new Error("This account does not have administration access.");
    }
    window.location.replace("admin.php");
  } catch (error) {
    status.textContent = error.message;
  } finally {
    button.disabled = false;
  }
});
