<?php
// menu.php - fixed handlers for View QR, Share and Cart (delegated event listeners + defensive checks)
// Backup your current menu.php before replacing.

$host = 'localhost';
$dbname = 'qr_menu_db';
$username = 'root';
$password = '';

// compute PROJECT_BASE (web path to project root)
$projectFsPath = str_replace('\\', '/', realpath(__DIR__)); // menu.php in project root
$docRoot = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/'));
$PROJECT_BASE = '/' . ltrim(str_replace($docRoot, '', $projectFsPath), '/');
if ($PROJECT_BASE === '/') $PROJECT_BASE = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// QR download handler
if (isset($_GET['download_qr']) && isset($_GET['business_id'])) {
    $businessId = intval($_GET['business_id']);
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $menuUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . ($PROJECT_BASE ?: '') . '/menu.php?business=' . $businessId;
    $qrApi = 'https://api.qrserver.com/v1/create-qr-code/?size=600x600&data=' . urlencode($menuUrl);
    $img = @file_get_contents($qrApi);
    if ($img === false) {
        header("HTTP/1.1 500 Internal Server Error");
        echo "Failed to generate QR code.";
        exit;
    }
    header('Content-Type: image/png');
    header('Content-Disposition: attachment; filename="menu_qr_business_' . $businessId . '.png"');
    echo $img;
    exit;
}

// load business
$businessId = isset($_GET['business']) ? (int)$_GET['business'] : 0;
$business = null;
if ($businessId) {
    $stmt = $pdo->prepare("SELECT * FROM businesses WHERE id = ?");
    $stmt->execute([$businessId]);
    $business = $stmt->fetch(PDO::FETCH_ASSOC);
}
if (!$business) {
    http_response_code(404);
    die("Business not found or invalid business ID.");
}

// settings
$customSettings = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM menu_settings WHERE business_id = ?");
    $stmt->execute([$businessId]);
    $customSettings = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $customSettings = [];
}

$primaryColor = $customSettings['primary_color'] ?? '#6b0a6f'; // deep purple by default
$accentColor  = $customSettings['secondary_color'] ?? '#28b4d0'; // teal for title contrast
$fontFamily   = $customSettings['font_family'] ?? "'Poppins', sans-serif";
$headerText   = $customSettings['header_text'] ?? 'Our Menu';
$textColor    = $customSettings['text_color'] ?? '#ffffff';
$cardBg       = $customSettings['card_bg'] ?? '#ffffff';
$borderRadius = $customSettings['border_radius'] ?? '12';
$categoryColor = $customSettings['category_color'] ?? $primaryColor;
$categoryFontColor = $customSettings['category_font_color'] ?? '#ffffff';

function hexToRgbString($hex) {
    $hex = preg_replace('/[^0-9a-f]/i', '', $hex);
    if (strlen($hex) === 3) {
        $r = hexdec(str_repeat(substr($hex,0,1),2));
        $g = hexdec(str_repeat(substr($hex,1,1),2));
        $b = hexdec(str_repeat(substr($hex,2,1),2));
    } else {
        $r = hexdec(substr($hex,0,2));
        $g = hexdec(substr($hex,2,2));
        $b = hexdec(substr($hex,4,2));
    }
    return "{$r}, {$g}, {$b}";
}
$primaryRgb = hexToRgbString($primaryColor);

// image path helper (PROJECT_BASE-aware)
function getImagePath($imagePath) {
    global $PROJECT_BASE;
    if (empty($imagePath)) return null;
    if (filter_var($imagePath, FILTER_VALIDATE_URL)) return $imagePath;
    $projectBase = $PROJECT_BASE ?: '';
    $clean = ltrim($imagePath, './\\');
    $candidates = [
        rtrim($projectBase, '/') . '/' . ltrim($clean, '/'),
        rtrim($projectBase, '/') . '/uploads/' . ltrim($clean, '/'),
        '/' . ltrim($clean, '/'),
        __DIR__ . '/' . $clean,
        dirname(__DIR__) . '/' . $clean,
    ];
    foreach ($candidates as $candidate) {
        $fs = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . $candidate;
        if (file_exists($fs)) return $candidate;
    }
    return rtrim($projectBase, '/') . '/' . ltrim($clean, '/');
}

// fetch categories and items
$stmt = $pdo->prepare("SELECT * FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("
    SELECT mi.*, c.name as category_name 
    FROM menu_items mi 
    LEFT JOIN categories c ON mi.category_id = c.id 
    WHERE mi.business_id = ? 
    ORDER BY mi.id ASC, COALESCE(c.name, '') ASC, mi.name ASC
");
$stmt->execute([$businessId]);
$menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// group by category
$itemsByCategory = [];
foreach ($menuItems as $item) {
    $cid = $item['category_id'] ? $item['category_id'] : 0;
    $cname = $item['category_name'] ?: 'Uncategorized';
    if (!isset($itemsByCategory[$cid])) {
        $itemsByCategory[$cid] = ['name' => $cname, 'description' => '', 'items' => []];
    }
    $itemsByCategory[$cid]['items'][] = $item;
}
if (empty($categories) && !empty($menuItems)) {
    $itemsByCategory[0] = ['name' => 'Menu', 'description' => '', 'items' => $menuItems];
}

// svg placeholder
$svgThumb = "data:image/svg+xml;utf8," . rawurlencode('<svg xmlns="http://www.w3.org/2000/svg" width="600" height="400"><rect width="100%" height="100%" fill="#f3f4f6"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" font-family="Arial" font-size="18" fill="#9ca3af">Loading...</text></svg>');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title><?php echo htmlspecialchars($business['name'], ENT_QUOTES); ?> - Menu</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root{
      --primary: <?php echo $primaryColor; ?>;
      --primary-rgb: <?php echo $primaryRgb; ?>;
      --accent: <?php echo $accentColor; ?>;
      --card-bg: <?php echo $cardBg; ?>;
      --text-color: <?php echo $textColor; ?>;
      --border-radius: <?php echo intval($borderRadius); ?>px;
      --category-color: <?php echo $categoryColor; ?>;
      --category-font-color: <?php echo $categoryFontColor; ?>;
      --font-family: <?php echo $fontFamily; ?>;
      --page-max-width: 1100px;
      --shadow-soft: 0 6px 18px rgba(10,15,30,0.06);
    }
    html,body{height:100%;margin:0;font-family:var(--font-family),system-ui,-apple-system,"Segoe UI",Roboto,Arial;background:var(--primary);color:var(--text-color);}
    .page-wrap{max-width:var(--page-max-width);margin:0 auto;padding:30px 18px;}
    /* Hero */
    .hero{ background: rgba(255,255,255,0.03); border-radius:18px; padding:56px 24px; margin-bottom:20px; text-align:center; box-shadow: inset 0 -6px 0 rgba(0,0,0,0.02); }
    .hero .icon{ width:110px;height:110px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,0.04);margin:0 auto 18px;border:2px solid rgba(255,255,255,0.04); box-shadow: 0 6px 18px rgba(0,0,0,0.06); font-size:34px;color:#fff; }
    .hero h1{margin:6px 0 8px;font-size:42px;color:#ffffff;font-weight:800}
    .hero p{margin:0;color:rgba(255,255,255,0.8);font-size:15px}
    /* Menu Card */
    .menu-card{background:var(--card-bg);border-radius:12px;padding:12px 18px 26px;box-shadow:var(--shadow-soft);overflow:visible}
    .category-nav{display:flex;gap:10px;align-items:center;padding:12px 6px;border-bottom:1px solid rgba(0,0,0,0.04);margin-bottom:12px}
    .category-btn{padding:8px 12px;border-radius:999px;background:#fff;border:none;cursor:pointer;font-weight:600;color:#222;display:inline-flex;align-items:center;gap:8px}
    .category-btn.active{background:var(--primary);color:#fff}
    .section-title{ background: var(--category-color); color: var(--category-font-color); padding:14px 18px;border-radius:12px;margin:12px 0 16px;font-weight:700;font-size:22px; }
    .menu-items{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:18px}
    .menu-item{background:var(--card-bg);border-radius:12px;overflow:hidden;box-shadow:var(--shadow-soft);display:flex;flex-direction:column;transition:transform .12s ease, box-shadow .12s ease}
    .menu-item:hover{ transform: translateY(-4px); box-shadow: 0 18px 40px rgba(0,0,0,0.08); }
    @keyframes popAnim { 0% { transform: scale(1); } 40% { transform: scale(1.06); } 100% { transform: scale(1); } }
    .menu-item.pop { animation: popAnim 260ms ease; z-index: 3; }
    .item-image{height:150px;background:#f3f4f6;display:flex;align-items:center;justify-content:center;overflow:hidden}
    .item-image img{width:100%;height:100%;object-fit:cover;display:block}
    .item-details{padding:12px 14px;display:flex;flex-direction:column;gap:8px;flex:1}
    .item-name{font-weight:600;color:#204060}
    .item-desc{color:#666;font-size:0.95rem}
    .item-price{color:var(--primary);font-weight:800;margin-top:6px}
    /* Add buttons */
    .add-btn{ display:inline-flex;align-items:center;gap:8px;padding:8px 14px;border-radius:999px;border:none;background:var(--primary);color:#fff;font-weight:700;cursor:pointer; }
    .add-btn.small{ padding:6px 10px; font-size:0.9rem; }
    .add-btn.open-order{ background:#fff;color:var(--primary); border:1px solid rgba(0,0,0,0.08); padding:8px 12px;border-radius:10px; }
    .add-btn.open-order:hover{ background:var(--primary); color:#fff; transform:translateY(-4px); }
    /* Drawer + overlay */
    .cart-overlay { position: fixed; inset: 0; z-index: 99990; background: rgba(0,0,0,0.35); opacity: 0; pointer-events: none; transition: opacity 220ms ease; }
    .cart-overlay.open { opacity: 1; pointer-events: auto; }
    .cart-drawer { position: fixed; top: 0; right: 0; height: 100vh; width: 370px; max-width: 100%; background: #fff; color: #111; transform: translateX(110%); box-shadow: -12px 0 40px rgba(0,0,0,0.22); z-index: 99991; transition: transform 300ms cubic-bezier(.2,.9,.2,1); display:flex; flex-direction:column; border-left:1px solid rgba(0,0,0,0.04); }
    .cart-drawer.open { transform: translateX(0); }
    .cart-header{ padding:16px 18px; border-bottom:1px solid #f1f1f1; display:flex;align-items:center; justify-content:space-between; background: var(--primary); color:#fff }
    .cart-body{ flex:1; overflow:auto; padding:12px 14px; background: #fafafa }
    .cart-item-row{ display:flex; gap:12px; align-items:center; padding:10px 8px; border-radius:8px; background:#fff; margin-bottom:10px; box-shadow:0 6px 18px rgba(2,6,23,0.03) }
    .cart-item-row img{ width:64px; height:52px; object-fit:cover; border-radius:8px; }
    .cart-item-info{ flex:1 }
    .cart-footer{ padding:12px; border-top:1px solid #eee; background:#fff }
    .checkout-btn{ width:100%; padding:12px; border-radius:10px; border:none; background:var(--primary); color:#fff; font-weight:800; font-size:16px }
    /* badge & animations */
    #floatingCartBtn{position:fixed;right:22px;bottom:22px;background:#fff;color:var(--primary);border-radius:50%;width:56px;height:56px;display:flex;align-items:center;justify-content:center;z-index:99999;border:none;box-shadow:0 12px 40px rgba(0,0,0,0.15)}
    #floatingCartBtn .badge{position:absolute;top:-8px;right:-8px;background:var(--primary);color:#fff;border-radius:999px;padding:4px 7px;font-size:12px;font-weight:700;box-shadow:0 6px 18px rgba(0,0,0,0.12);transform-origin:center}
    @keyframes cartJump { 0%{transform:translateY(0)}30%{transform:translateY(-14px)}60%{transform:translateY(0)}100%{transform:translateY(0)} }
    .cart-jump{animation: cartJump 560ms cubic-bezier(.25,.8,.25,1);}
    @keyframes qtyPulse { 0%{transform:scale(1)}50%{transform:scale(1.25)}100%{transform:scale(1)} }
    .qty-pulse{ animation: qtyPulse 420ms ease; display:inline-block; }
    @media (max-width:520px){ .cart-drawer { width: 100%; } .hero h1{font-size:32px} }
  </style>
</head>
<body>
  <div class="page-wrap">
    <header class="hero" role="banner" aria-label="Business header">
      <div class="icon" aria-hidden="true"><i class="fas fa-store"></i></div>
      <h1 id="businessTitle"><?php echo htmlspecialchars($business['name'], ENT_QUOTES); ?></h1>
      <p><?php echo htmlspecialchars($headerText, ENT_QUOTES); ?></p>
    </header>

    <section class="menu-card" role="main" aria-label="Menu content">
      <?php if (!empty($itemsByCategory)): ?>
        <div class="category-nav" role="tablist" aria-label="Menu categories">
          <button class="category-btn active" data-category="all" type="button"><i class="fas fa-utensils"></i> All Menu</button>
          <?php foreach ($itemsByCategory as $categoryId => $category): ?>
            <button class="category-btn" data-category="category-<?php echo (int)$categoryId; ?>" type="button"><?php echo htmlspecialchars($category['name'], ENT_QUOTES); ?></button>
          <?php endforeach; ?>
        </div>

        <?php foreach ($itemsByCategory as $categoryId => $category): ?>
          <div id="category-<?php echo (int)$categoryId; ?>" class="category-block" aria-label="<?php echo htmlspecialchars($category['name'], ENT_QUOTES); ?>">
            <div class="section-title"><?php echo htmlspecialchars($category['name'], ENT_QUOTES); ?></div>

            <div class="menu-items" aria-live="polite">
              <?php foreach ($category['items'] as $item): ?>
                <article class="menu-item" data-item-id="<?php echo intval($item['id']); ?>">
                  <div class="item-image" aria-hidden="<?php echo empty($item['image']) ? 'true' : 'false'; ?>">
                    <?php
                      $imagePath = getImagePath($item['image'] ?? '');
                      if (!empty($imagePath)): ?>
                        <img src="<?php echo $svgThumb; ?>" data-src="<?php echo htmlspecialchars($imagePath, ENT_QUOTES); ?>" alt="<?php echo htmlspecialchars($item['name'], ENT_QUOTES); ?>">
                      <?php else: ?>
                        <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;background:var(--primary);color:#fff;"><i class="fas fa-utensils"></i></div>
                    <?php endif; ?>
                  </div>

                  <div class="item-details">
                    <div>
                      <div class="item-name"><?php echo htmlspecialchars($item['name'], ENT_QUOTES); ?></div>
                      <?php if (!empty($item['description'])): ?>
                        <div class="item-desc"><?php echo htmlspecialchars($item['description'], ENT_QUOTES); ?></div>
                      <?php endif; ?>
                    </div>

                    <div style="display:flex;align-items:center;justify-content:space-between;margin-top:auto">
                      <div class="item-price">Rs. <?php echo number_format($item['price'], 2); ?></div>
                      <button class="add-btn open-order"
                        type="button"
                        data-item-id="<?php echo intval($item['id']); ?>"
                        data-item-name="<?php echo htmlspecialchars($item['name'], ENT_QUOTES); ?>"
                        data-item-price="<?php echo htmlspecialchars($item['price'], ENT_QUOTES); ?>">
                        <i class="fas fa-cart-plus"></i><span>Add</span>
                      </button>
                    </div>
                  </div>
                </article>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>

      <?php else: ?>
        <div style="padding:40px;text-align:center;color:#666">
          <i class="fas fa-utensils" style="font-size:36px;margin-bottom:10px;display:block"></i>
          <h3>No menu items available yet.</h3>
          <p>Please check back later.</p>
        </div>
      <?php endif; ?>
    </section>

    <div style="margin-top:16px;text-align:center">
      <button id="viewQrBtn" class="add-btn" type="button" style="background:var(--primary);color:#fff;border:none"><i class="fas fa-qrcode"></i>&nbsp; View QR</button>
      <button id="shareBtn" class="add-btn small" type="button" style="background:#fff;color:#111;border:1px solid #eee"><i class="fas fa-share-alt"></i>&nbsp; Share</button>
    </div>
  </div>

  <!-- Floating Cart button -->
  <button id="floatingCartBtn" type="button" aria-label="Open cart">
    <i class="fas fa-shopping-cart"></i>
    <span class="badge" id="cartBadge" style="display:none">0</span>
  </button>

  <!-- CART OVERLAY + DRAWER -->
  <div id="cartOverlay" class="cart-overlay" aria-hidden="true"></div>

  <aside id="cartDrawer" class="cart-drawer" aria-hidden="true" role="dialog" aria-label="Cart drawer" aria-modal="true">
    <div class="cart-header">
      <h3>Cart</h3>
      <div style="display:flex;gap:8px;align-items:center">
        <button id="cartCloseBtn" type="button" class="add-btn small" style="background:transparent;color:#fff;border:1px solid rgba(255,255,255,0.12)"><i class="fas fa-times"></i></button>
      </div>
    </div>

    <div class="cart-body" id="cartBody">
      <div id="cartItems"></div>
    </div>

    <div class="cart-footer" id="cartFooter">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <strong>Total</strong>
        <div id="cartTotal">Rs. 0.00</div>
      </div>

      <div style="margin-bottom:8px">
        <label style="display:inline-flex;gap:8px;align-items:center"><input type="radio" name="order_mode" value="table" checked> Table</label>
        <label style="display:inline-flex;gap:8px;align-items:center;margin-left:12px"><input type="radio" name="order_mode" value="takeaway"> Takeaway</label>
      </div>

      <div id="tableSelectWrap" style="margin-bottom:8px"></div>
      <div id="takeawayWrap" style="display:none;margin-bottom:8px">
        <input id="takeawayName" placeholder="Name" style="width:100%;padding:8px;margin-bottom:6px;border-radius:6px;border:1px solid #eee" />
        <input id="takeawayMobile" placeholder="Mobile" style="width:100%;padding:8px;border-radius:6px;border:1px solid #eee" />
      </div>

      <button id="checkoutBtn" class="checkout-btn" type="button">Checkout</button>
    </div>
  </aside>

  <!-- QR Modal -->
  <div id="qrModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:9999;align-items:center;justify-content:center;">
    <div style="width:320px;max-width:94%;background:#fff;border-radius:10px;padding:16px;box-shadow:0 18px 60px rgba(0,0,0,0.4);text-align:center;position:relative">
      <button id="closeQr" style="position:absolute;right:10px;top:8px;border:none;background:transparent;font-size:18px;cursor:pointer">&times;</button>
      <h3 style="margin:8px 0 12px;color:#222">Menu QR</h3>
      <div id="qrImageWrap" style="min-height:240px;display:flex;align-items:center;justify-content:center"></div>
      <div style="margin-top:12px;display:flex;gap:8px;justify-content:center">
        <a id="downloadQrLink" href="#" download="menu_qr.png" class="add-btn" style="text-decoration:none"><i class="fas fa-download"></i> Download</a>
        <button id="closeQrBtn" class="add-btn" style="background:#6b7280;border:none;color:#fff">Close</button>
      </div>
    </div>
  </div>

<script>
// Safe server variables
const SERVER_VARS = <?php echo json_encode([
    'PROJECT_BASE' => $PROJECT_BASE,
    'BUSINESS_ID' => (int)$businessId,
    'BUSINESS_NAME' => $business['name'] ?? ''
], JSON_UNESCAPED_SLASHES); ?>;
const PROJECT_BASE = SERVER_VARS.PROJECT_BASE;
const BUSINESS_ID = SERVER_VARS.BUSINESS_ID;
const BUSINESS_NAME = SERVER_VARS.BUSINESS_NAME;

/*
  NOTE:
  The key change in this file compared to previous versions is using defensive
  DOM wiring and event delegation so View QR, Share and Cart always respond.
  The drawer open/close element lookups and handlers are created after DOMContentLoaded.
*/

(function(){
  const storageKey = 'qr_cart_' + BUSINESS_ID;

  function loadCart(){
    try { return JSON.parse(localStorage.getItem(storageKey) || '[]'); }
    catch(e){ return []; }
  }
  function saveCart(cart){ localStorage.setItem(storageKey, JSON.stringify(cart)); }

  function totalItems(cart){
    return (cart || []).reduce((s,i)=>s + (i.qty||0), 0);
  }

  function formatMoney(cents){
    return 'Rs. ' + (cents/100).toFixed(2);
  }

  function updateCartBadge(cart){
    const badge = document.getElementById('cartBadge');
    if (!badge) return;
    const count = totalItems(cart);
    if (count > 0) {
      badge.textContent = count;
      badge.style.display = 'inline-block';
      badge.classList.remove('qty-pulse');
      void badge.offsetWidth;
      badge.classList.add('qty-pulse');
    } else {
      badge.style.display = 'none';
    }
  }

  function animateCartJump(){
    const btn = document.getElementById('floatingCartBtn');
    if (!btn) return;
    btn.classList.remove('cart-jump');
    void btn.offsetWidth;
    btn.classList.add('cart-jump');
  }

  function animateItemPop(el){
    if (!el) return;
    el.classList.remove('pop');
    void el.offsetWidth;
    el.classList.add('pop');
    setTimeout(()=> el.classList.remove('pop'), 360);
  }

  function calculateTotal(cart){
    return (cart || []).reduce((s,i)=> s + (i.qty * (i.price_cents || 0)), 0);
  }

  function renderCart(){
    const itemsEl = document.getElementById('cartItems');
    if (!itemsEl) return;
    const cart = loadCart();
    itemsEl.innerHTML = '';
    if (cart.length === 0) {
      itemsEl.innerHTML = '<div style="padding:20px;text-align:center;color:#666">Cart is empty.</div>';
    } else {
      cart.forEach(it=>{
        const wrapper = document.createElement('div');
        wrapper.className = 'cart-item-row';
        let thumbHtml = '';
        const itemCard = document.querySelector('.menu-item[data-item-id="'+it.item_id+'"] img');
        if (itemCard && itemCard.getAttribute('data-src')) {
          thumbHtml = '<img src="'+itemCard.getAttribute('data-src')+'" alt="">';
        } else if (itemCard && itemCard.src) {
          thumbHtml = '<img src="'+itemCard.src+'" alt="">';
        } else {
          thumbHtml = '<div style="width:64px;height:52px;background:#f3f4f6;border-radius:8px;display:flex;align-items:center;justify-content:center;"><i class=\"fas fa-utensils\" style=\"color:#bbb\"></i></div>';
        }
        wrapper.innerHTML = `
          <div style="display:flex;gap:12px;align-items:center;width:100%">
            ${thumbHtml}
            <div class="cart-item-info">
              <div style="font-weight:700">${escapeHtml(it.name)}</div>
              <div style="color:#666;font-size:0.9rem">${formatMoney(it.price_cents)} x <span class="cart-qty" data-id="${it.item_id}">${it.qty}</span></div>
            </div>
            <div style="display:flex;flex-direction:column;align-items:center;gap:6px">
              <button data-id="${it.item_id}" class="qty-inc" type="button" style="width:34px;height:28px;border-radius:6px;border:1px solid #eee;background:#fff">+</button>
              <button data-id="${it.item_id}" class="qty-dec" type="button" style="width:34px;height:28px;border-radius:6px;border:1px solid #eee;background:#fff">-</button>
            </div>
          </div>
        `;
        itemsEl.appendChild(wrapper);
      });
    }

    // totals
    const totalCents = calculateTotal(loadCart());
    const totalEl = document.getElementById('cartTotal');
    if (totalEl) totalEl.textContent = formatMoney(totalCents);

    // attach qty buttons (delegated below to avoid duplication)
  }

  function addToCart(itemId, name, priceCents, qty){
    const cart = loadCart();
    const existing = cart.find(i=>i.item_id==itemId);
    if(existing){ existing.qty = Math.max(1, existing.qty + qty); }
    else cart.push({ item_id:itemId, name:name, qty: qty, price_cents: priceCents });
    saveCart(cart);
    renderCart();
    updateCartBadge(cart);
    animateCartJump();
  }

  function updateQty(itemId, qty){
    const cart = loadCart();
    const it = cart.find(i=>i.item_id==itemId);
    if(it){
      it.qty = Math.max(0, qty);
      if(it.qty === 0){
        const idx = cart.indexOf(it);
        cart.splice(idx,1);
      }
      saveCart(cart);
      renderCart();
      updateCartBadge(cart);
    }
  }

  function clearCart(){ localStorage.removeItem(storageKey); renderCart(); updateCartBadge([]); }

  async function createCartDom(){
    const apiUrl = (PROJECT_BASE || '') + '/api/tables.php?business=' + BUSINESS_ID;
    try {
      const res = await fetch(apiUrl, { credentials: 'same-origin' });
      if (!res.ok) throw new Error('Failed to load tables');
      const data = await res.json();
      const wrap = document.getElementById('tableSelectWrap');
      if (!wrap) return;
      wrap.innerHTML = '';
      const select = document.createElement('select');
      select.id = 'tableSelect';
      select.style = 'width:100%;padding:8px;border-radius:6px;border:1px solid #eee';
      const emptyOpt = document.createElement('option'); emptyOpt.value=''; emptyOpt.textContent='Select Table'; select.appendChild(emptyOpt);
      (data || []).forEach(t=>{
        const o = document.createElement('option'); o.value = t.id; o.textContent = t.table_number || ('T' + t.id); select.appendChild(o);
      });
      wrap.appendChild(select);

      // preselect if ?table= present
      const params = new URLSearchParams(window.location.search);
      const tid = params.get('table');
      if (tid && select.querySelector('option[value="'+tid+'"]')) {
        select.value = tid;
        const radio = document.querySelector('input[name="order_mode"][value="table"]');
        if (radio) { radio.checked = true; toggleOrderMode(); }
      }
    } catch (err) {
      console.warn('Table load failed', err);
    }
  }

  function toggleOrderMode(){
    const mode = (document.querySelector('input[name="order_mode"]:checked') || {}).value;
    document.getElementById('tableSelectWrap').style.display = (mode==='table' ? 'block' : 'none');
    document.getElementById('takeawayWrap').style.display = (mode==='takeaway' ? 'block' : 'none');
    const footer = document.getElementById('cartFooter');
    if (footer) footer.style.display = 'block';
  }

  // Delegated event handling for stable behavior (works even if buttons are re-rendered)
  document.addEventListener('click', function(e){
    // View QR button
    const vBtn = e.target.closest('#viewQrBtn');
    if (vBtn) {
      e.preventDefault();
      e.stopPropagation();
      // Generate QR and show modal
      try {
        const scheme = (location.protocol === 'https:') ? 'https' : 'http';
        const menuUrl = scheme + '://' + location.host + (PROJECT_BASE || '') + '/menu.php?business=' + BUSINESS_ID;
        const qrApi = 'https://api.qrserver.com/v1/create-qr-code/?size=600x600&data=' + encodeURIComponent(menuUrl);
        const qrWrap = document.getElementById('qrImageWrap');
        if (qrWrap) qrWrap.innerHTML = '<div style="color:#666">Generating QR…</div>';
        const img = new Image();
        img.alt = 'Menu QR';
        img.style.maxWidth = '100%';
        img.onload = function(){ if (qrWrap) { qrWrap.innerHTML = ''; qrWrap.appendChild(img); } const link = document.getElementById('downloadQrLink'); if (link) link.href = qrApi; };
        img.onerror = function(){ if (qrWrap) qrWrap.innerHTML = '<div style="color:#c33">Failed to load QR.</div>'; const link = document.getElementById('downloadQrLink'); if (link) link.href = qrApi; };
        img.src = qrApi;
        const modal = document.getElementById('qrModal');
        if (modal) modal.style.display = 'flex';
      } catch (err) {
        console.error('QR view error', err);
        alert('Failed to generate QR');
      }
      return;
    }

    // Share button
    const sBtn = e.target.closest('#shareBtn');
    if (sBtn) {
      e.preventDefault();
      e.stopPropagation();
      const data = {
        title: (BUSINESS_NAME || 'Menu') + ' Menu',
        text: (BUSINESS_NAME || 'Menu') + ' - view our menu',
        url: window.location.href
      };
      if (navigator.share) {
        navigator.share(data).catch(()=> { prompt('Copy this menu URL:', window.location.href); });
      } else {
        prompt('Copy this menu URL:', window.location.href);
      }
      return;
    }

    // Floating cart button
    const fBtn = e.target.closest('#floatingCartBtn');
    if (fBtn) {
      e.preventDefault();
      e.stopPropagation();
      // open drawer
      const overlay = document.getElementById('cartOverlay');
      const drawer = document.getElementById('cartDrawer');
      if (overlay && drawer) {
        renderCart(); // refresh items
        overlay.classList.add('open');
        drawer.classList.add('open');
        overlay.setAttribute('aria-hidden','false');
        drawer.setAttribute('aria-hidden','false');
        document.body.style.overflow = 'hidden';
      }
      return;
    }

    // QR modal close buttons
    if (e.target.closest('#closeQr') || e.target.closest('#closeQrBtn')) {
      const modal = document.getElementById('qrModal');
      if (modal) modal.style.display = 'none';
      return;
    }

    // Cart overlay click to close
    if (e.target.closest('#cartOverlay')) {
      const overlay = document.getElementById('cartOverlay');
      const drawer = document.getElementById('cartDrawer');
      if (overlay && drawer) {
        overlay.classList.remove('open');
        drawer.classList.remove('open');
        overlay.setAttribute('aria-hidden','true');
        drawer.setAttribute('aria-hidden','true');
        document.body.style.overflow = '';
      }
      return;
    }

    // cart close button (inside drawer)
    if (e.target.closest('#cartCloseBtn')) {
      const overlay = document.getElementById('cartOverlay');
      const drawer = document.getElementById('cartDrawer');
      if (overlay && drawer) {
        overlay.classList.remove('open');
        drawer.classList.remove('open');
        overlay.setAttribute('aria-hidden','true');
        drawer.setAttribute('aria-hidden','true');
        document.body.style.overflow = '';
      }
      return;
    }

    // delegated quantity buttons inside cart (plus)
    const plus = e.target.closest('.qty-inc');
    if (plus) {
      e.preventDefault();
      const id = plus.getAttribute('data-id');
      const cart = loadCart();
      const cur = (cart.find(i=>i.item_id==id) || {}).qty || 0;
      updateQty(id, cur+1);
      updateCartBadge(loadCart());
      animateCartJump();
      const span = document.querySelector('.cart-qty[data-id="'+id+'"]');
      if (span) { span.classList.remove('qty-pulse'); void span.offsetWidth; span.classList.add('qty-pulse'); }
      return;
    }

    // delegated quantity buttons inside cart (minus)
    const minus = e.target.closest('.qty-dec');
    if (minus) {
      e.preventDefault();
      const id = minus.getAttribute('data-id');
      const cart = loadCart();
      const cur = (cart.find(i=>i.item_id==id) || {}).qty || 0;
      updateQty(id, cur-1);
      updateCartBadge(loadCart());
      animateCartJump();
      return;
    }
  }); // end document click

  // Also handle add-to-cart via delegation (in case buttons are recreated)
  document.addEventListener('click', function(e){
    const addBtn = e.target.closest('.open-order');
    if (!addBtn) return;
    e.preventDefault();
    const id = addBtn.getAttribute('data-item-id');
    const name = addBtn.getAttribute('data-item-name') || (addBtn.closest('.menu-item') ? addBtn.closest('.menu-item').querySelector('.item-name').innerText : 'Item');
    const priceText = addBtn.getAttribute('data-item-price') || (addBtn.closest('.menu-item') ? addBtn.closest('.menu-item').querySelector('.item-price').innerText.replace(/[^\d\.]/g,'') : '0');
    const priceCents = Math.round(parseFloat(priceText || '0') * 100);
    const card = addBtn.closest('.menu-item');
    animateItemPop(card);
    addToCart(id, name, priceCents, 1);
    // show drawer briefly
    const overlay = document.getElementById('cartOverlay');
    const drawer = document.getElementById('cartDrawer');
    if (overlay && drawer) {
      renderCart();
      overlay.classList.add('open');
      drawer.classList.add('open');
      document.body.style.overflow = 'hidden';
      setTimeout(()=> { overlay.classList.remove('open'); drawer.classList.remove('open'); document.body.style.overflow=''; }, 1200);
    }
  });

  // Attach keyboard Esc to close drawer and QR modal
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape') {
      const overlay = document.getElementById('cartOverlay');
      const drawer = document.getElementById('cartDrawer');
      const modal = document.getElementById('qrModal');
      if (drawer && drawer.classList.contains('open')) {
        overlay.classList.remove('open'); drawer.classList.remove('open');
        overlay.setAttribute('aria-hidden','true'); drawer.setAttribute('aria-hidden','true');
        document.body.style.overflow = '';
      }
      if (modal && modal.style.display === 'flex') {
        modal.style.display = 'none';
      }
    }
  });

  // When DOM loaded, initialize cart DOM and controls
  document.addEventListener('DOMContentLoaded', function(){
    createCartDom();
    renderCart();
    toggleOrderMode();
    updateCartBadge(loadCart());
  });

  // small utility: escapeHtml for safe outputs used in renderCart
  function escapeHtml(s){ return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;'); }

})(); // end self-invoking
</script>

<!-- lazy-load images -->
<script>
(function(){
  const lazyImgs = document.querySelectorAll('img[data-src]');
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          const img = entry.target;
          const src = img.getAttribute('data-src');
          if (src) img.src = src;
          img.removeAttribute('data-src');
          obs.unobserve(img);
        }
      });
    }, { rootMargin: '200px 0px' });
    lazyImgs.forEach(img => io.observe(img));
  } else {
    lazyImgs.forEach(img => {
      const src = img.getAttribute('data-src');
      if (src) img.src = src;
      img.removeAttribute('data-src');
    });
  }
})();
</script>
</body>
</html>