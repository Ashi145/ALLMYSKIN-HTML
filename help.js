const $ = (selector) => document.querySelector(selector);

function escapeHTML(value) {
  const element = document.createElement("span");
  element.textContent = value ?? "";
  return element.innerHTML;
}

async function loadArticles(query = "") {
  $("#help-status").textContent = "Loading published articles…";
  try {
    const response = await fetch(`api.php?action=help_articles${query ? `&q=${encodeURIComponent(query)}` : ""}`, {
      credentials: "same-origin",
      signal: AbortSignal.timeout(10000)
    });
    const payload = await response.json();
    if (!response.ok) throw new Error(payload.error || "Help articles are unavailable.");
    $("#help-results").innerHTML = payload.data.length
      ? payload.data.map((article) => `<article class="help-article"><p class="eyebrow">${escapeHTML(article.category)}</p><h2>${escapeHTML(article.title)}</h2><p class="help-article__body">${escapeHTML(article.body)}</p></article>`).join("")
      : '<p class="help-empty">No published articles match your search. You can contact support from your account.</p>';
    $("#help-status").textContent = "";
  } catch (error) {
    $("#help-results").innerHTML = "";
    $("#help-status").textContent = error.message;
  }
}

$("#help-search").addEventListener("submit", (event) => {
  event.preventDefault();
  loadArticles($("#help-query").value.trim());
});
loadArticles();
