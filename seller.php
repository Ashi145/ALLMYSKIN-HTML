<?php
require_once __DIR__ . '/dashboard_guard.php';
require_dashboard_access(['seller']);
?>
<!doctype html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Seller workspace — AllMySkin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com" />
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Playfair+Display:wght@500;600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="styles.css" />
    <link rel="stylesheet" href="seller.css" />
  </head>
  <body class="seller-page">
    <header class="seller-header">
      <button class="seller-menu-button" type="button" aria-label="Open seller navigation" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16" /></svg>
      </button>
      <a class="brand-logo brand-logo--header" href="index.html" aria-label="AllMySkin home"><img src="all-my-skin-logo-card.png" alt="AllMySkin" /></a>
      <div class="seller-header-actions">
        <a class="header-store-link" href="#store">View store</a>
        <button type="button" id="seller-notification-button" aria-label="Notifications">
          <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 00-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" /></svg>
          <span id="seller-notification-count" hidden>0</span>
        </button>
        <span class="seller-avatar" id="seller-avatar">S</span>
      </div>
    </header>

    <div class="seller-shell">
      <aside class="seller-sidebar" id="seller-sidebar" aria-label="Seller navigation">
        <div class="seller-store-card"><span class="seller-avatar">S</span><div><strong id="seller-store-name">Your Store</strong><span id="seller-store-status">Draft store</span></div></div>
        <nav class="seller-nav">
          <button class="active" type="button" data-seller-section="overview"><span>⌂</span>Overview</button>
          <button type="button" data-seller-section="store"><span>□</span>My Store</button>
          <button type="button" data-seller-section="products"><span>▦</span>Products</button>
          <button type="button" data-seller-section="add-product"><span>＋</span>Add Product</button>
          <button type="button" data-seller-section="approvals"><span>✓</span>Product Approvals</button>
          <button type="button" data-seller-section="inventory"><span>◫</span>Inventory</button>
          <button type="button" data-seller-section="orders"><span>↗</span>Orders</button>
          <button type="button" data-seller-section="returns"><span>↶</span>Returns &amp; Cancellations</button>
          <button type="button" data-seller-section="earnings"><span>₵</span>Earnings</button>
          <button type="button" data-seller-section="payouts"><span>◎</span>Payouts</button>
          <button type="button" data-seller-section="reviews"><span>☆</span>Reviews</button>
          <button type="button" data-seller-section="support"><span>?</span>Seller Support</button>
          <button type="button" data-seller-section="notifications"><span>◯</span>Notifications</button>
          <button type="button" data-seller-section="settings"><span>⚙</span>Business Settings</button>
          <button type="button" data-seller-section="security"><span>♢</span>Security and Account</button>
        </nav>
        <button class="seller-signout" type="button" id="seller-signout">Sign out</button>
      </aside>
      <div class="seller-backdrop" aria-hidden="true"></div>

      <main class="seller-main">
        <section class="seller-section active" data-seller-panel="overview">
          <div class="seller-heading"><div><p class="eyebrow">Business command centre</p><h1>Good to see you, <em id="overview-owner">Seller.</em></h1></div><button class="button button--green" type="button" data-open-seller="add-product">Add product</button></div>
          <div class="seller-kpis">
            <article><span>Gross sales</span><strong id="kpi-sales">UGX 0</strong><small>Completed sales</small></article>
            <article><span>Total orders</span><strong id="kpi-orders">0</strong><small>Marketplace orders</small></article>
            <article><span>Pending orders</span><strong id="kpi-pending">0</strong><small>Require fulfilment</small></article>
            <article><span>Listed products</span><strong id="kpi-products">0</strong><small>Approved listings</small></article>
            <article><span>Awaiting approval</span><strong id="kpi-awaiting">0</strong><small>Pending review</small></article>
            <article><span>Low / out of stock</span><strong id="kpi-stock">0 / 0</strong><small>Inventory alerts</small></article>
          </div>
          <div class="seller-overview-grid">
            <article class="seller-card"><div class="seller-card-heading"><div><p class="eyebrow">Sales performance</p><h2>Sales overview</h2></div><select id="sales-range" aria-label="Sales date range"><option value="30">Last 30 days</option><option value="90">Last 90 days</option><option value="365">This year</option></select></div><div class="sales-chart" id="sales-chart"><div class="chart-empty">Verified sales data will appear here.</div></div></article>
            <article class="seller-card"><div class="seller-card-heading"><div><p class="eyebrow">Available balance</p><h2>Earnings</h2></div></div><div class="earnings-preview"><span>Available</span><strong id="earnings-available">UGX 0</strong><span>Pending payout</span><strong id="earnings-pending">UGX 0</strong></div></article>
          </div>
          <div class="seller-overview-grid seller-overview-grid--wide">
            <article class="seller-card"><div class="seller-card-heading"><div><p class="eyebrow">Latest activity</p><h2>Recent orders</h2></div><button type="button" class="text-link" data-open-seller="orders">View all →</button></div><div id="seller-recent-orders" class="seller-empty">No verified orders yet.</div></article>
            <article class="seller-card"><div class="seller-card-heading"><div><p class="eyebrow">Account updates</p><h2>Notifications</h2></div><button type="button" class="text-link" data-open-seller="notifications">View all →</button></div><div id="seller-notification-preview" class="seller-empty">No notifications.</div></article>
          </div>
        </section>

        <section class="seller-section" data-seller-panel="store">
          <div class="seller-heading"><div><p class="eyebrow">Public identity</p><h1>My <em>store.</em></h1></div><a class="button button--outline" id="public-store-link" href="#store-preview">Preview storefront</a></div>
          <form class="seller-form" id="store-form">
            <div class="store-preview" id="store-preview"><div class="store-cover"></div><div class="store-preview-card"><span class="store-logo" id="store-logo-preview">S</span><div><h2 id="store-name-preview">Your Store</h2><p id="store-description-preview">Add a clear description of your skincare store.</p></div></div></div>
            <div class="field-grid">
              <label>Store name<input name="storeName" required /></label>
              <label>Store location<input name="location" required /></label>
              <label>Country<select name="country"><option>Uganda</option><option>Kenya</option><option>Rwanda</option><option>Tanzania</option></select></label>
              <label>Support email<input type="email" name="supportEmail" /></label>
              <label>Support phone<input type="tel" name="supportPhone" /></label>
              <label>Website or social link<input type="url" name="socialLink" /></label>
            </div>
            <label>Store description<textarea name="description" required></textarea></label>
            <label>Delivery coverage<textarea name="deliveryCoverage" placeholder="Districts or regions you serve"></textarea></label>
            <div class="field-grid">
              <label>Store logo<input type="file" name="storeLogo" accept=".jpg,.jpeg,.png,.webp" disabled /></label>
              <label>Cover image<input type="file" name="storeCover" accept=".jpg,.jpeg,.png,.webp" disabled /></label>
            </div>
            <p class="fieldset-note">Store image uploads are disabled until private, validated image storage is configured.</p>
            <div class="form-actions"><button class="button button--outline" type="reset">Cancel</button><button class="button button--outline" type="submit">Save draft</button><button class="button button--green" type="button" id="submit-store-review">Submit for approval</button></div>
            <p class="form-status" role="status"></p>
          </form>
        </section>

        <section class="seller-section" data-seller-panel="products">
          <div class="seller-heading"><div><p class="eyebrow">Your catalogue</p><h1><em>Products.</em></h1></div><button class="button button--green" type="button" data-open-seller="add-product">Add product</button></div>
          <div class="seller-toolbar"><label class="search-field"><span>⌕</span><input id="product-search" type="search" placeholder="Search products or SKU" /></label><select id="product-filter"><option value="all">All statuses</option><option value="Draft">Draft</option><option value="Submitted">Submitted</option><option value="Under review">Under review</option><option value="Approved">Approved</option><option value="Rejected">Rejected</option><option value="Archived">Archived</option></select></div>
          <div id="product-table" class="seller-table"><div class="seller-empty">No products created yet.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="add-product">
          <div class="seller-heading"><div><p class="eyebrow">Digital catalogue</p><h1>Add <em>product.</em></h1></div></div>
          <form class="seller-form" id="product-form">
            <div class="product-form-grid">
              <fieldset><legend>Product identity</legend>
                <label>Product name<input name="name" required /></label>
                <label>Brand<input name="brand" required /></label>
                <label>Category<select name="category" required><option value="">Select category</option><option>Facial cleansers</option><option>Moisturisers</option><option>Serums</option><option>Sunscreens</option><option>Body care</option><option>Treatments</option></select></label>
                <label>Subcategory<input name="subcategory" /></label>
                <label>SKU<input name="sku" required /></label>
                <label>Manufacturer or supplier<input name="manufacturer" /></label>
              </fieldset>
              <fieldset><legend>Product information</legend>
                <label>Price (UGX)<input type="number" name="price" min="1" required /></label>
                <label>Discounted price (optional)<input type="number" name="discountPrice" min="0" /></label>
                <label>Size or volume<input name="size" placeholder="e.g. 50 ml" /></label>
                <label>Country of origin<input name="origin" /></label>
                <label>Expiry date<input type="date" name="expiry" /></label>
                <label>Stock quantity<input type="number" name="stock" min="0" value="0" required /></label>
              </fieldset>
              <fieldset class="full-fieldset"><legend>Description and use</legend>
                <label>Product description<textarea name="description" required></textarea></label>
                <label>Ingredients<textarea name="ingredients"></textarea></label>
                <label>Directions for use<textarea name="directions"></textarea></label>
                <label>Storage instructions and warnings<textarea name="warnings"></textarea></label>
              </fieldset>
              <fieldset class="full-fieldset"><legend>Skincare discovery classifications</legend>
                <p class="fieldset-note">Select shopping categories only. Do not imply a medical treatment or cure.</p>
                <div class="classification-grid">
                  <label><input type="checkbox" name="classification" value="Acne-prone skin" /> Acne-prone skin</label>
                  <label><input type="checkbox" name="classification" value="Dry skin" /> Dry skin</label>
                  <label><input type="checkbox" name="classification" value="Sensitive skin" /> Sensitive skin</label>
                  <label><input type="checkbox" name="classification" value="Oily skin" /> Oily skin</label>
                  <label><input type="checkbox" name="classification" value="Combination skin" /> Combination skin</label>
                  <label><input type="checkbox" name="classification" value="Eczema-prone skin" /> Eczema-prone skin</label>
                  <label><input type="checkbox" name="classification" value="Hyperpigmentation" /> Hyperpigmentation</label>
                  <label><input type="checkbox" name="classification" value="General skincare" /> General skincare</label>
                </div>
              </fieldset>
              <fieldset class="full-fieldset"><legend>Product images</legend>
                <label>Upload product images<input type="file" name="images" accept=".jpg,.jpeg,.png,.webp" multiple disabled /></label>
                <p class="fieldset-note">Image uploads are disabled until secure file validation and storage are configured.</p>
              </fieldset>
            </div>
            <div class="form-actions"><button class="button button--outline" type="button" id="save-product-draft">Save as draft</button><button class="button button--green" type="submit">Submit for review</button></div>
            <p class="form-status" role="status"></p>
          </form>
        </section>

        <section class="seller-section" data-seller-panel="approvals">
          <div class="seller-heading"><div><p class="eyebrow">Moderation workflow</p><h1>Product <em>approvals.</em></h1></div></div>
          <div class="approval-summary" id="approval-summary"></div>
          <div id="approval-list" class="seller-table"></div>
        </section>

        <section class="seller-section" data-seller-panel="inventory">
          <div class="seller-heading"><div><p class="eyebrow">Stock management</p><h1><em>Inventory.</em></h1></div></div>
          <div class="seller-toolbar"><label class="search-field"><span>⌕</span><input id="inventory-search" type="search" placeholder="Search inventory" /></label><select id="inventory-filter"><option value="all">All stock</option><option value="low">Low stock</option><option value="out">Out of stock</option></select></div>
          <div id="inventory-table" class="seller-table"></div>
        </section>

        <section class="seller-section" data-seller-panel="orders">
          <div class="seller-heading"><div><p class="eyebrow">Seller fulfilment</p><h1><em>Orders.</em></h1></div></div>
          <div class="filter-row" id="seller-order-filter"><button class="active" type="button" data-seller-order-filter="all">All</button><button type="button" data-seller-order-filter="new">New</button><button type="button" data-seller-order-filter="processing">Processing</button><button type="button" data-seller-order-filter="dispatched">Dispatched</button><button type="button" data-seller-order-filter="delivered">Delivered</button></div>
          <div id="seller-orders" class="seller-table"><div class="seller-empty">No orders containing your products.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="returns">
          <div class="seller-heading"><div><p class="eyebrow">Post-purchase requests</p><h1>Returns &amp; <em>Cancellations.</em></h1></div></div>
          <div id="seller-returns" class="seller-table"><div class="seller-empty">No cancellation or return requests.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="earnings">
          <div class="seller-heading"><div><p class="eyebrow">Verified financial records</p><h1><em>Earnings.</em></h1></div></div>
          <div class="earnings-grid"><article><span>Gross sales</span><strong id="gross-sales">UGX 0</strong></article><article><span>Platform commission</span><strong id="commission-total">UGX 0</strong></article><article><span>Refund deductions</span><strong id="refund-deductions">UGX 0</strong></article><article><span>Available balance</span><strong id="earnings-grid-available">UGX 0</strong></article></div>
          <div class="seller-card"><h2>Eligible transactions</h2><div id="earning-transactions" class="seller-empty">No verified eligible transactions.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="payouts">
          <div class="seller-heading"><div><p class="eyebrow">Payment requests</p><h1><em>Payouts.</em></h1></div></div>
          <div class="seller-card"><h2>Payout request</h2><p>Payout requests require verified available earnings and secure payout details.</p><button class="button button--outline" type="button" id="request-payout" disabled>Request payout</button></div>
          <div class="seller-card"><h2>Payout history</h2><div id="payout-history" class="seller-empty">No payout records.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="reviews">
          <div class="seller-heading"><div><p class="eyebrow">Customer feedback</p><h1>Product <em>reviews.</em></h1></div></div>
          <div id="seller-reviews" class="seller-empty">No genuine customer reviews yet.</div>
        </section>

        <section class="seller-section" data-seller-panel="support">
          <div class="seller-heading"><div><p class="eyebrow">Private seller assistance</p><h1>Seller <em>support.</em></h1></div></div>
          <form class="seller-form" id="seller-support-form">
            <label>Category<select name="category" required><option value="">Select category</option><option>Seller verification</option><option>Product approval</option><option>Listing problems</option><option>Inventory</option><option>Orders</option><option>Customer complaints</option><option>Earnings</option><option>Payouts</option><option>Technical problems</option><option>Account restrictions</option></select></label>
            <label>Describe the issue<textarea name="message" maxlength="5000" required></textarea></label>
            <button class="button button--green" type="submit">Create support ticket</button>
            <p class="form-status" role="status"></p>
          </form>
          <div id="seller-support-history" class="seller-table"><div class="seller-empty">No seller support tickets.</div></div>
          <div class="seller-heading"><div><p class="eyebrow">Product communication</p><h2>Customer enquiries</h2></div></div>
          <div id="seller-questions" class="seller-table"><div class="seller-empty">No product enquiries.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="notifications">
          <div class="seller-heading"><div><p class="eyebrow">Seller updates</p><h1><em>Notifications.</em></h1></div><button class="text-link" type="button" id="mark-seller-read">Mark all as read</button></div>
          <div id="seller-notification-list" class="seller-notification-list"><div class="seller-empty">No notifications.</div></div>
        </section>

        <section class="seller-section" data-seller-panel="settings">
          <div class="seller-heading"><div><p class="eyebrow">Business preferences</p><h1>Business <em>settings.</em></h1></div></div>
          <div class="settings-grid">
            <article class="seller-card"><h2>Notification preferences</h2><label class="toggle-row"><span>New orders</span><input type="checkbox" name="newOrders" /></label><label class="toggle-row"><span>Product moderation</span><input type="checkbox" name="productModeration" /></label><label class="toggle-row"><span>Low-stock alerts</span><input type="checkbox" name="lowStock" /></label></article>
            <article class="seller-card"><h2>Delivery preferences</h2><label>Dispatch lead time<input type="text" placeholder="e.g. 1–2 business days" /></label><label>Pickup location<input type="text" placeholder="Store or collection location" /></label><button class="button button--outline" type="button" id="save-settings">Save preferences</button></article>
          </div>
        </section>

        <section class="seller-section" data-seller-panel="security">
          <div class="seller-heading"><div><p class="eyebrow">Protected account</p><h1>Security &amp; <em>account.</em></h1></div></div>
          <div class="settings-grid">
            <article class="seller-card"><h2>Change password</h2><form id="seller-password-form"><label>Current password<input type="password" name="currentPassword" autocomplete="current-password" required /></label><label>New password<input type="password" name="newPassword" autocomplete="new-password" minlength="10" required /></label><button class="button button--green" type="submit">Update password</button><p class="form-status" role="status"></p></form></article>
            <article class="seller-card"><h2>Active session</h2><p>This browser is the current session.</p><button class="button button--outline" type="button" id="seller-signout-all">Sign out of this session</button></article>
          </div>
        </section>
      </main>
    </div>
    <div class="toast" id="seller-toast" role="status" aria-live="polite"></div>
    <script src="seller.js"></script>
  </body>
</html>
