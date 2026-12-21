<?php
require_once __DIR__ . '/dashboard_guard.php';
require_dashboard_access(['buyer']);
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="theme-color" content="#23483b" />
    <title>My account — AllMySkin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="styles.css" />
    <link rel="stylesheet" href="account.css" />
  </head>
  <body class="dashboard-page">
    <header class="dashboard-header">
      <button class="dashboard-menu-button" type="button" aria-label="Open account navigation" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
      </button>
      <a class="brand-logo brand-logo--header" href="index.html" aria-label="AllMySkin home"><img src="all-my-skin-logo-card.png" alt="AllMySkin" /></a>
      <nav class="dashboard-top-actions" aria-label="Account actions">
        <a href="index.html#featured" aria-label="Continue shopping">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 8h14l-1 13H6L5 8zM9 9V6a3 3 0 016 0v3" /></svg>
        </a>
        <button type="button" id="notification-button" aria-label="Notifications">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
          <span id="notification-count" hidden>0</span>
        </button>
        <button type="button" id="profile-menu-button" aria-label="Profile menu">
          <span class="dashboard-avatar" id="header-avatar">A</span>
        </button>
      </nav>
    </header>

    <div class="dashboard-shell">
      <aside class="dashboard-sidebar" id="dashboard-sidebar" aria-label="Buyer dashboard navigation">
        <div class="customer-card">
          <span class="dashboard-avatar" id="sidebar-avatar">A</span>
          <div><strong id="customer-name">AllMySkin member</strong><span>Buyer account</span></div>
        </div>
        <nav class="dashboard-nav">
          <button class="active" type="button" data-section="overview"><span class="nav-icon">⌂</span>Overview</button>
          <button type="button" data-section="orders"><span class="nav-icon">□</span>My Orders</button>
          <button type="button" data-section="tracking"><span class="nav-icon">⌖</span>Track Orders</button>
          <button type="button" data-section="wishlist"><span class="nav-icon">♡</span>My Wishlist <b id="nav-wishlist-count">0</b></button>
          <button type="button" data-section="cart"><span class="nav-icon">▢</span>Shopping Cart <b id="nav-cart-count">0</b></button>
          <button type="button" data-section="addresses"><span class="nav-icon">⌂</span>My Addresses</button>
          <button type="button" data-section="payments"><span class="nav-icon">◎</span>Payment History</button>
          <button type="button" data-section="reviews"><span class="nav-icon">☆</span>My Reviews</button>
          <button type="button" data-section="recent"><span class="nav-icon">◷</span>Recently Viewed</button>
          <button type="button" data-section="notifications"><span class="nav-icon">◯</span>My Notifications</button>
          <button type="button" data-section="profile"><span class="nav-icon">○</span>My Profile</button>
          <button type="button" data-section="security"><span class="nav-icon">♢</span>Account Security</button>
          <button type="button" data-section="support"><span class="nav-icon">?</span>Help and Support</button>
          <button type="button" data-section="privacy"><span class="nav-icon">◫</span>Privacy and Account</button>
        </nav>
        <a class="dashboard-signout" href="auth.html#customer-login" id="dashboard-signout">Sign out</a>
      </aside>
      <div class="dashboard-backdrop" aria-hidden="true"></div>

      <main class="dashboard-main">
        <section class="dashboard-section active" data-panel="overview">
          <div class="dashboard-welcome">
            <div><p class="eyebrow">Your account overview</p><h1 id="welcome-title">Welcome back.</h1><p>Your skincare discoveries and shopping activity, all in one place.</p></div>
            <a class="button button--outline" href="index.html#featured">Continue shopping</a>
          </div>

          <div class="summary-grid" id="summary-grid">
            <article><span>Total orders</span><strong id="summary-orders">0</strong><small>Across all purchases</small></article>
            <article><span>Orders in progress</span><strong id="summary-progress">0</strong><small>Processing or dispatched</small></article>
            <article><span>Delivered</span><strong id="summary-delivered">0</strong><small>Successfully received</small></article>
            <article><span>Saved products</span><strong id="summary-wishlist">0</strong><small>In your wishlist</small></article>
          </div>

          <div class="dashboard-columns">
            <section class="dashboard-content-card">
              <div class="card-heading"><div><p class="eyebrow">Recent purchases</p><h2>Recent orders</h2></div><button type="button" data-open-section="orders" class="text-link">View all <span>→</span></button></div>
              <div id="recent-orders" class="empty-state compact"><h3>No recent orders</h3><p>Your purchases will appear here once an order is placed.</p></div>
            </section>
            <aside class="dashboard-content-card notification-preview">
              <div class="card-heading"><div><p class="eyebrow">Updates</p><h2>Notifications</h2></div><button type="button" data-open-section="notifications" class="text-link">View all</button></div>
              <div id="notification-preview" class="notification-preview__body"><div class="notification-empty">You have no notifications.</div></div>
            </aside>
          </div>

          <section class="dashboard-content-card discovery-card">
            <div class="card-heading"><div><p class="eyebrow">Continue discovering</p><h2>Find your next skincare favourite</h2></div></div>
            <div class="discovery-links">
              <a href="index.html#concerns"><strong>Skin concerns</strong><span>Explore by skin need →</span></a>
              <a href="index.html#categories"><strong>Product types</strong><span>Browse the categories →</span></a>
              <a href="index.html#brands"><strong>Brands &amp; sellers</strong><span>Discover the marketplace →</span></a>
            </div>
          </section>

          <section class="dashboard-content-card">
            <div class="card-heading"><div><p class="eyebrow">Your browsing</p><h2>Recently viewed</h2></div><button type="button" id="clear-recent" class="text-link">Clear history</button></div>
            <div id="recent-products" class="empty-state compact"><p>No recently viewed products.</p></div>
          </section>

          <section class="shortcut-grid">
            <a href="index.html#featured"><span>01</span><strong>Continue shopping</strong></a>
            <button type="button" data-open-section="orders"><span>02</span><strong>View all orders</strong></button>
            <button type="button" data-open-section="wishlist"><span>03</span><strong>Manage wishlist</strong></button>
            <button type="button" data-open-section="addresses"><span>04</span><strong>Update address</strong></button>
            <button type="button" data-open-section="support"><span>05</span><strong>Contact support</strong></button>
          </section>
        </section>

        <section class="dashboard-section" data-panel="orders">
          <div class="section-heading-row"><div><p class="eyebrow">Purchase history</p><h1>My <em>orders.</em></h1></div></div>
          <div class="filter-row" id="order-filters">
            <button class="active" type="button" data-order-filter="all">All orders</button>
            <button type="button" data-order-filter="pending">Pending payment</button>
            <button type="button" data-order-filter="processing">Processing</button>
            <button type="button" data-order-filter="dispatched">Dispatched</button>
            <button type="button" data-order-filter="delivered">Delivered</button>
            <button type="button" data-order-filter="cancelled">Cancelled</button>
          </div>
          <div id="order-history" class="record-list empty-state"><h3>No orders yet</h3><p>Your complete order history will appear here after checkout.</p></div>
        </section>

        <section class="dashboard-section" data-panel="tracking">
          <div class="section-heading-row"><div><p class="eyebrow">Delivery progress</p><h1>Track <em>orders.</em></h1></div></div>
          <form class="tracking-search" id="tracking-form">
            <label>Order reference<input type="text" name="reference" placeholder="e.g. AMS-000123" /></label>
            <button class="button button--green" type="submit">Track order</button>
          </form>
          <div id="tracking-result" class="empty-state"><h3>Enter an order reference</h3><p>Verified delivery status and shipment events will appear here.</p></div>
        </section>

        <section class="dashboard-section" data-panel="wishlist">
          <div class="section-heading-row"><div><p class="eyebrow">Saved discoveries</p><h1>My <em>wishlist.</em></h1></div></div>
          <div id="wishlist-grid" class="wishlist-grid"></div>
        </section>

        <section class="dashboard-section" data-panel="cart">
          <div class="section-heading-row"><div><p class="eyebrow">Ready for checkout</p><h1>Shopping <em>cart.</em></h1></div></div>
          <div class="cart-layout"><div id="cart-items" class="record-list empty-state"><h3>Your cart is empty</h3><p>Add products from the marketplace to begin.</p></div><aside class="cart-summary" id="cart-summary"><h2>Estimated total</h2><p>UGX <strong id="cart-total">0</strong></p><button class="button button--green" type="button" id="checkout-button" disabled>Continue to checkout</button></aside></div>
        </section>

        <section class="dashboard-section" data-panel="addresses">
          <div class="section-heading-row"><div><p class="eyebrow">Delivery details</p><h1>My <em>addresses.</em></h1></div><button class="button button--outline" type="button" id="add-address">Add address</button></div>
          <div id="address-list" class="address-grid"><div class="empty-state"><h3>No saved addresses</h3><p>Add a delivery address for future orders.</p></div></div>
          <form class="dashboard-form" id="address-form" hidden>
            <div class="form-heading"><h2 id="address-form-title">Add delivery address</h2><button type="button" class="form-close" aria-label="Close address form">×</button></div>
            <div class="field-grid">
              <label>Recipient name<input name="recipient" autocomplete="name" required /></label>
              <label>Phone number<input name="phone" type="tel" autocomplete="tel" required /></label>
              <label>Country<select name="country" required><option>Uganda</option><option>Kenya</option><option>Rwanda</option><option>Tanzania</option></select></label>
              <label>Region or district<input name="region" required /></label>
              <label>City or town<input name="city" /></label>
              <label>Subcounty or division<input name="division" /></label>
              <label>Parish or neighbourhood<input name="parish" /></label>
              <label>Street or landmark<input name="landmark" /></label>
            </div>
            <label>Additional delivery instructions<textarea name="instructions"></textarea></label>
            <label class="check-label"><input type="checkbox" name="defaultAddress" /> Set as default address</label>
            <div class="form-actions"><button class="button button--outline form-close" type="button">Cancel</button><button class="button button--green" type="submit">Save address</button></div>
            <p class="form-status" role="status"></p>
          </form>
        </section>

        <section class="dashboard-section" data-panel="payments">
          <div class="section-heading-row"><div><p class="eyebrow">Verified transactions</p><h1>Payment <em>history.</em></h1></div></div>
          <div id="payment-history" class="record-list empty-state"><h3>No payment records</h3><p>Successful and unsuccessful payment transactions will appear here.</p></div>
        </section>

        <section class="dashboard-section" data-panel="reviews">
          <div class="section-heading-row"><div><p class="eyebrow">Your feedback</p><h1>My <em>reviews.</em></h1></div></div>
          <div id="review-history" class="empty-state"><h3>No eligible reviews</h3><p>You can review products only after a completed, verified purchase.</p></div>
        </section>

        <section class="dashboard-section" data-panel="recent">
          <div class="section-heading-row"><div><p class="eyebrow">Browsing history</p><h1>Recently <em>viewed.</em></h1></div><button class="text-link" type="button" id="clear-recent-full">Clear history</button></div>
          <div id="recent-full" class="empty-state"><p>No recently viewed products.</p></div>
        </section>

        <section class="dashboard-section" data-panel="notifications">
          <div class="section-heading-row"><div><p class="eyebrow">Account updates</p><h1>My <em>notifications.</em></h1></div><button class="text-link" type="button" id="mark-all-read">Mark all as read</button></div>
          <div id="notification-list" class="notification-list empty-state"><h3>No notifications</h3><p>Order, account and delivery updates will appear here.</p></div>
        </section>

        <section class="dashboard-section" data-panel="profile">
          <div class="section-heading-row"><div><p class="eyebrow">Personal information</p><h1>My <em>profile.</em></h1></div></div>
          <form class="dashboard-form visible" id="profile-form">
            <div class="profile-photo"><span class="profile-photo__avatar" id="profile-avatar">A</span><label>Profile photograph<input type="file" accept=".jpg,.jpeg,.png,.webp" name="photo" disabled /></label><p class="fieldset-note">Profile image uploads are not configured.</p></div>
            <div class="field-grid">
              <label>Full name<input type="text" name="name" autocomplete="name" /></label>
              <label>Email address<input type="email" name="email" autocomplete="email" /></label>
              <label>Phone number<input type="tel" name="phone" autocomplete="tel" /></label>
              <label>Country<select name="country"><option>Uganda</option><option>Kenya</option><option>Rwanda</option><option>Tanzania</option></select></label>
            </div>
            <h3>Communication preferences</h3>
            <label class="check-label"><input type="checkbox" name="productUpdates" /> Product and brand updates</label>
            <label class="check-label"><input type="checkbox" name="educationUpdates" /> Skincare education from AllMySkin</label>
            <div class="form-actions"><button class="button button--outline" type="reset">Cancel</button><button class="button button--green" type="submit">Save profile</button></div>
            <p class="form-status" role="status"></p>
          </form>
        </section>

        <section class="dashboard-section" data-panel="security">
          <div class="section-heading-row"><div><p class="eyebrow">Protect your account</p><h1>Account <em>security.</em></h1></div></div>
          <div class="security-grid">
            <form class="dashboard-form visible" id="password-form">
              <h2>Change password</h2>
              <label>Current password<input type="password" name="currentPassword" autocomplete="current-password" required /></label>
              <label>New password<input type="password" name="newPassword" autocomplete="new-password" minlength="10" required /></label>
              <label>Confirm new password<input type="password" name="confirmPassword" autocomplete="new-password" required /></label>
              <button class="button button--green" type="submit">Change password</button>
              <p class="form-status" role="status"></p>
            </form>
            <div class="dashboard-form visible">
              <h2>Two-factor authentication</h2>
              <p>Optional 2FA will be available when secure verification is configured.</p>
              <button class="button button--outline" type="button" id="enable-2fa" disabled>Configure 2FA</button>
              <h3>Recent account activity</h3>
              <p id="security-activity">No security activity is recorded in this demo.</p>
            </div>
          </div>
        </section>

        <section class="dashboard-section" data-panel="support">
          <div class="section-heading-row"><div><p class="eyebrow">We’re here to help</p><h1>Help &amp; <em>support.</em></h1></div></div>
          <div class="support-layout">
            <aside class="faq-list">
              <h2>Frequently asked questions</h2>
              <details><summary>Where is my order?</summary><p>Use Track Orders with your order reference when a verified shipment exists.</p></details>
              <details><summary>How do returns work?</summary><p>Return eligibility depends on the seller and marketplace policy.</p></details>
              <details><summary>How is my data protected?</summary><p>Account and payment information must only be handled through secure server operations.</p></details>
            </aside>
            <form class="dashboard-form visible" id="support-form">
              <h2>Submit a support ticket</h2>
              <label>Category<select name="category" required><option value="">Select category</option><option>Account problems</option><option>Payment problems</option><option>Order enquiries</option><option>Delivery delays</option><option>Returns and refunds</option><option>Product complaints</option><option>Seller complaints</option><option>Technical problems</option><option>Privacy requests</option><option>Other enquiries</option></select></label>
              <label>Related order (optional)<input name="orderReference" placeholder="e.g. AMS-000123" /></label>
              <label>Describe the issue<textarea name="message" required></textarea></label>
              <p class="fieldset-note">Private attachments are not accepted until protected file storage is configured. Do not include medical or highly sensitive personal details.</p>
              <button class="button button--green" type="submit">Submit ticket</button>
              <p class="form-status" role="status"></p>
            </form>
          </div>
          <div id="support-history" class="support-history"><h2>Previous support requests</h2><p>No support tickets submitted.</p></div>
          <div id="product-questions-history" class="support-history"><h2>Product questions</h2><p>No product questions submitted.</p></div>
        </section>

        <section class="dashboard-section" data-panel="privacy">
          <div class="section-heading-row"><div><p class="eyebrow">Control your account</p><h1>Privacy &amp; <em>account.</em></h1></div></div>
          <div class="privacy-list">
            <article><div><h2>Communication preferences</h2><p>Choose which optional marketing messages you receive.</p></div><label class="toggle-label"><input type="checkbox" id="marketing-consent" /><span></span></label></article>
            <article><div><h2>Optional analytics</h2><p>Allow non-essential analytics that improve the shopping experience.</p></div><label class="toggle-label"><input type="checkbox" id="analytics-consent" /><span></span></label></article>
            <article><div><h2>Account data copy</h2><p>Request a copy of account information stored about you.</p></div><button class="text-link" type="button" id="request-data">Request data</button></article>
            <article><div><h2>Request correction</h2><p>Submit a correction request for inaccurate account information.</p></div><button class="text-link" type="button" data-open-section="support">Contact support</button></article>
            <article class="danger"><div><h2>Delete account</h2><p>Submit a controlled deletion request. Required financial and legal records may be retained.</p></div><button class="button button--outline" type="button" id="delete-account">Request deletion</button></article>
          </div>
        </section>
      </main>
    </div>

    <dialog id="confirm-dialog">
      <form method="dialog">
        <p class="eyebrow">Please confirm</p><h2 id="confirm-title">Confirm action</h2><p id="confirm-message"></p>
        <div class="form-actions"><button class="button button--outline" value="cancel">Cancel</button><button class="button button--green" id="confirm-action" value="confirm">Confirm</button></div>
      </form>
    </dialog>
    <div class="toast" id="dashboard-toast" role="status" aria-live="polite"></div>
    <script src="account.js"></script>
  </body>
</html>
