<?php
require_once __DIR__ . '/dashboard_guard.php';
require_dashboard_access(['admin', 'super_admin', 'moderator', 'support_staff']);
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Marketplace administration — AllMySkin</title>
    <link rel="stylesheet" href="styles.css" />
    <link rel="stylesheet" href="admin.css" />
  </head>
  <body class="admin-page">
    <header class="admin-header">
      <a class="brand-logo" href="index.html" aria-label="AllMySkin home"><img src="all-my-skin-logo-card.png" alt="AllMySkin" /></a>
      <span>Marketplace administration</span>
      <button type="button" id="admin-signout" hidden>Sign out</button>
    </header>
    <main>
      <p id="admin-load-error" class="admin-empty" role="alert" hidden>Could not verify the administrator session. Refresh or sign in again.</p>
      <section id="admin-console" hidden>
        <nav class="admin-nav" aria-label="Administration">
          <button class="active" type="button" data-admin-view="overview">Overview</button>
          <button type="button" data-admin-view="tickets">Support tickets</button>
          <button type="button" data-admin-view="reports">Marketplace reports</button>
          <button type="button" data-admin-view="reviews">Review moderation</button>
          <button type="button" data-admin-view="catalog">Store &amp; product approvals</button>
          <button type="button" data-admin-view="help">Help articles</button>
          <button type="button" data-admin-view="audit">Audit trail</button>
        </nav>
        <section class="admin-view active" data-admin-panel="overview">
          <div class="admin-heading"><p class="eyebrow">Verified records only</p><h1>Marketplace <em>trust overview.</em></h1></div>
          <div id="admin-metrics" class="admin-metrics"></div>
        </section>
        <section class="admin-view" data-admin-panel="tickets">
          <div class="admin-heading"><p class="eyebrow">Private cases</p><h1>Support <em>tickets.</em></h1></div>
          <div id="admin-ticket-list" class="admin-record-list"></div>
        </section>
        <section class="admin-view" data-admin-panel="reports">
          <div class="admin-heading"><p class="eyebrow">Confidential investigations</p><h1>Marketplace <em>reports.</em></h1></div>
          <div id="admin-report-list" class="admin-record-list"></div>
        </section>
        <section class="admin-view" data-admin-panel="reviews">
          <div class="admin-heading"><p class="eyebrow">Preserve authentic customer feedback</p><h1>Review <em>moderation.</em></h1></div>
          <div id="admin-review-list" class="admin-record-list"></div>
        </section>
        <section class="admin-view" data-admin-panel="catalog">
          <div class="admin-heading"><p class="eyebrow">Evidence-based moderation</p><h1>Store &amp; product <em>approvals.</em></h1></div>
          <h2>Submitted stores</h2><div id="admin-store-list" class="admin-record-list"></div>
          <h2>Submitted products</h2><div id="admin-product-list" class="admin-record-list"></div>
        </section>
        <section class="admin-view" data-admin-panel="help">
          <div class="admin-heading"><p class="eyebrow">Self-service knowledge</p><h1>Help <em>articles.</em></h1></div>
          <form id="admin-help-form" class="admin-card">
            <input type="hidden" name="id" />
            <label>Title<input name="title" maxlength="180" required /></label>
            <label>Category<input name="category" maxlength="80" required /></label>
            <label>Article<textarea name="body" maxlength="20000" required></textarea></label>
            <label>Publication<select name="status"><option>Draft</option><option>Published</option></select></label>
            <button class="button button--green" type="submit">Save article</button>
            <p class="form-status" role="status"></p>
          </form>
          <div id="admin-help-list" class="admin-record-list"></div>
        </section>
        <section class="admin-view" data-admin-panel="audit">
          <div class="admin-heading"><p class="eyebrow">Accountability record</p><h1>Administrative <em>audit trail.</em></h1></div>
          <div id="admin-audit-list" class="admin-record-list"></div>
        </section>
      </section>
    </main>
    <script src="admin.js"></script>
  </body>
</html>
