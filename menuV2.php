<?php
// Database configuration
$host = 'localhost';
$dbname = 'qr_menu_db';
$username = 'root';
$password = '';

// Create connection
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Server-side QR download handler (optional, for consistent filename & avoiding CORS)
if (isset($_GET['download_qr']) && isset($_GET['business_id'])) {
    $businessId = intval($_GET['business_id']);
    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
    $menuUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . '/menu.php?business=' . $businessId;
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

// Get business ID from URL
$businessId = isset($_GET['business']) ? (int)$_GET['business'] : 0;

// Get business details
$business = null;
if ($businessId) {
    $stmt = $pdo->prepare("SELECT * FROM businesses WHERE id = ?");
    $stmt->execute([$businessId]);
    $business = $stmt->fetch(PDO::FETCH_ASSOC);
}

// If no business found, show error
if (!$business) {
    die("Business not found or invalid business ID.");
}

// Get customization settings from database
$customSettings = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM menu_settings WHERE business_id = ?");
    $stmt->execute([$businessId]);
    $customSettings = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    // Table might not exist, use default settings
    $customSettings = false;
}

// Apply default values if no settings exist
$primaryColor = $customSettings['primary_color'] ?? '#4361ee';
$secondaryColor = $customSettings['secondary_color'] ?? '#3a0ca3';
$fontFamily = $customSettings['font_family'] ?? "'Poppins', sans-serif";
$headerText = $customSettings['header_text'] ?? 'Our Menu';
$textColor = $customSettings['text_color'] ?? '#212529'; // corrected key
$cardBg = $customSettings['card_bg'] ?? '#ffffff';
$borderRadius = $customSettings['border_radius'] ?? '12';
$categoryColor = $customSettings['category_color'] ?? $primaryColor;
$categoryFontColor = $customSettings['category_font_color'] ?? '#ffffff';

// Helper: convert hex color to "R, G, B" string for CSS rgba usage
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

// Function to get correct image path (resolves absolute, doc root, or relative upload paths)
function getImagePath($imagePath) {
    if (empty($imagePath)) {
        return null;
    }

    // If it's already a full URL, return as is
    if (filter_var($imagePath, FILTER_VALIDATE_URL)) {
        return $imagePath;
    }

    // Remove any leading ./ or /
    $clean = ltrim($imagePath, './');

    // 1) Check relative to document root (public path)
    $docPath = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/' . $clean;
    if (file_exists($docPath)) {
        // Return web-accessible path (ensure leading slash)
        return '/' . $clean;
    }

    // 2) Check relative to current script directory
    $scriptDir = __DIR__ . '/' . $clean;
    if (file_exists($scriptDir)) {
        return $clean;
    }

    // 3) Try ../ path (for admin referencing root uploads)
    $up = dirname(__DIR__) . '/' . $clean;
    if (file_exists($up)) {
        // return path relative to parent
        $rel = '../' . $clean;
        return $rel;
    }

    // If still not found, return the original cleaned path (hoping web root serves it)
    return '/' . $clean;
}

// Get categories for this business
$stmt = $pdo->prepare("SELECT * FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get menu items for this business - sorted by id asc
$stmt = $pdo->prepare("
    SELECT mi.*, c.name as category_name 
    FROM menu_items mi 
    LEFT JOIN categories c ON mi.category_id = c.id 
    WHERE mi.business_id = ? 
    ORDER BY mi.id ASC, c.name ASC, mi.name ASC
");
$stmt->execute([$businessId]);
$menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Group menu items by category
$itemsByCategory = [];
foreach ($menuItems as $item) {
    $categoryId = $item['category_id'] ? $item['category_id'] : 0;
    $categoryName = $item['category_name'] ? $item['category_name'] : 'Uncategorized';

    if (!isset($itemsByCategory[$categoryId])) {
        $itemsByCategory[$categoryId] = [
            'name' => $categoryName,
            'description' => '',
            'items' => []
        ];
    }

    $itemsByCategory[$categoryId]['items'][] = $item;
}

// If no categories exist but menu items do, create an "Menu" category
if (empty($categories) && !empty($menuItems)) {
    $itemsByCategory[0] = [
        'name' => 'Menu',
        'description' => '',
        'items' => $menuItems
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($business['name']); ?> - Menu</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * { margin:0; padding:0; box-sizing:border-box; font-family: <?php echo $fontFamily; ?>; }
        :root{
            --primary: <?php echo $primaryColor; ?>;
            --primary-rgb: <?php echo $primaryRgb; ?>;
            --secondary: <?php echo $secondaryColor; ?>;
            --card-bg: <?php echo $cardBg; ?>;
            --text-color: <?php echo $textColor; ?>;
            --border-radius: <?php echo intval($borderRadius); ?>px;
            --category-color: <?php echo $categoryColor; ?>;
            --category-font-color: <?php echo $categoryFontColor; ?>;
        }

        html,body{height:100%;}
        body{
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--text-color);
            min-height:100vh;
            -webkit-font-smoothing:antialiased;
            -moz-osx-font-smoothing:grayscale;
        }

        .container{
            max-width:1200px;
            margin: 0 auto;
            padding: 22px;
        }

        /* Business Logo */
        .business-logo-section { text-align:center; margin-bottom:28px; }
        .business-logo-circle {
            width:120px; height:120px; border-radius:50%;
            overflow:hidden; margin:0 auto 14px;
            border:4px solid rgba(255,255,255,0.25); background: rgba(255,255,255,0.12);
            display:flex; align-items:center; justify-content:center;
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }
        .business-logo-circle img{ width:100%; height:100%; object-fit:cover; }
        .business-logo-circle i{ font-size:3rem; color: rgba(255,255,255,0.9); }

        /* Header */
        .header{
            text-align:center; margin-bottom:36px; padding: 28px; border-radius: var(--border-radius);
            background: rgba(255,255,255,0.06); backdrop-filter: blur(8px);
            box-shadow: 0 15px 35px rgba(0,0,0,0.08); position:relative;
        }
        .header h1{ font-size:2.6rem; font-weight:700; color:#fff; text-shadow: 1px 1px 8px rgba(0,0,0,0.25); margin-bottom:10px; }
        .header p{ color: rgba(255,255,255,0.95); font-size:1.05rem; }

        /* Menu container */
        .menu-container{ background: var(--card-bg); border-radius: var(--border-radius); box-shadow: 0 15px 35px rgba(0,0,0,0.08); overflow:hidden; margin-bottom:36px; }

        /* Category nav */
        .category-nav{
            display:flex; justify-content:center; gap:10px; padding:16px; flex-wrap:wrap;
            border-bottom: 1px solid rgba(0,0,0,0.05);
            background: linear-gradient(90deg, rgba(var(--primary-rgb),0.03), rgba(255,255,255,0));
        }
        .category-btn{
            padding:10px 18px; border-radius:50px; background:#fff; border:none; cursor:pointer;
            font-weight:600; color:var(--text-color); box-shadow: 0 5px 15px rgba(0,0,0,0.06);
            display:inline-flex; gap:8px; align-items:center;
        }
        .category-btn.active{
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%); color:#fff;
        }

        /* Menu section */
        .menu-section{ padding:28px; }
        .category-header{
            background: linear-gradient(135deg, var(--category-color) 0%, var(--secondary) 100%);
            color: var(--category-font-color); padding:18px 20px; border-radius: var(--border-radius); margin-bottom:24px;
        }
        .category-header h2{ font-size:1.6rem; margin:0 0 6px; }
        .category-header p{ margin:0; opacity:0.95; }

        .menu-items{ display:grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap:22px; }

        .menu-item{
            background: var(--card-bg); border-radius: var(--border-radius); overflow:hidden;
            box-shadow: 0 8px 20px rgba(0,0,0,0.06); transition: transform .25s, box-shadow .25s;
            position:relative; display:flex; flex-direction:column;
        }
        .menu-item:hover{ transform: translateY(-6px); box-shadow: 0 14px 38px rgba(0,0,0,0.12); }

        .item-image{ width:100%; height:200px; overflow:hidden; }
        .item-image img{ width:100%; height:100%; object-fit:cover; transition: transform .45s; }
        .menu-item:hover .item-image img{ transform: scale(1.05); }

        .item-details{ padding:18px; position:relative; display:flex; flex-direction:column; gap:8px; }
        .item-name{ font-size:1.2rem; font-weight:700; color:var(--text-color); }
        .item-description{ color:#666; line-height:1.45; font-size:0.97rem; }
        .item-price{ color:var(--primary); font-weight:700; font-size:1.05rem; margin-top:8px; }

        /* Tag highlights */
        .item-tag-highlights{ position:absolute; top:16px; right:16px; display:flex; flex-direction:column; gap:8px; z-index:5; }
        .tag-highlight{ padding:6px 10px; border-radius:20px; font-size:0.75rem; font-weight:700; color:#fff; display:inline-flex; gap:6px; align-items:center; }
        .tag-highlight.popular{ background:#6f42c1; }
        .tag-highlight.spicy{ background:#dc3545; }
        .tag-highlight.hot{ background:#fd7e14; }
        .tag-highlight.new{ background:#20c997; }
        .tag-highlight.default{ background: rgba(67,97,238,0.92); }

        /* Empty */
        .empty-state{ text-align:center; padding:60px 20px; color:#666; }
        .empty-state i{ font-size:48px; margin-bottom:14px; color:#ccc; }
        .empty-state h3{ font-size:20px; margin-bottom:8px; }

        /* Footer */
        .footer{ text-align:center; color:#fff; margin-top:12px; padding:20px 0; }
        .share-buttons{ display:flex; justify-content:center; gap:12px; margin-top:12px; }
        .share-btn{ padding:10px 14px; border-radius:10px; background: rgba(255,255,255,0.12); color:#fff; border:none; cursor:pointer; font-weight:600; display:inline-flex; gap:8px; align-items:center; }
        .share-btn:hover{ transform: translateY(-3px); }

        /* Modal - QR and Order */
        .modal-overlay{ display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:2200; align-items:center; justify-content:center; padding:18px; }
        .modal-overlay.open{ display:flex; }
        .modal-box{ background:#fff; border-radius:12px; padding:18px; max-width:480px; width:100%; box-shadow: 0 18px 48px rgba(20,30,60,0.18); text-align:center; }
        .modal-box h3{ margin:0 0 8px; color:#222; }
        .modal-box p{ margin:0 0 12px; color:#666; }

        /* Order modal form */
        .order-form{ display:flex; flex-direction:column; gap:10px; text-align:left; }
        .order-form label{ font-weight:600; font-size:0.95rem; color:#333; }
        .order-form input[type="text"], .order-form input[type="number"], .order-form select {
            padding:10px; border-radius:8px; border:1px solid #e6e6e6; width:100%;
        }
        .btn-primary{ background:var(--primary); color:#fff; padding:10px 14px; border-radius:8px; border:none; cursor:pointer; font-weight:700; }
        .btn-secondary{ background:#6c757d; color:#fff; padding:10px 14px; border-radius:8px; border:none; cursor:pointer; font-weight:700; }

        /* Responsive */
        @media (max-width:768px){
            .menu-items{ grid-template-columns: 1fr; gap:14px; }
            .item-image{ height:120px; }
            .item-tag-highlights{ position:relative; top:auto; right:auto; left:auto; flex-direction:row; gap:6px; margin:8px; }
            .menu-item{ flex-direction:row; gap:12px; align-items:center; padding:12px; }
            .item-image{ width:110px; height:90px; flex-shrink:0; border-radius:8px; overflow:hidden; }
            .item-details{ padding:8px; flex:1; }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Business Logo Section -->
        <div class="business-logo-section">
            <div class="business-logo-circle">
                <?php
                $logoPath = getImagePath($business['logo_url'] ?? '');
                if (!empty($logoPath) && $logoPath !== 'NULL'): ?>
                    <img src="<?php echo htmlspecialchars($logoPath); ?>" alt="<?php echo htmlspecialchars($business['name']); ?>" onerror="this.onerror=null;this.style.display='none';document.querySelector('.business-logo-circle').innerHTML='<i class=&quot;fas fa-store&quot;></i>';">
                <?php else: ?>
                    <i class="fas fa-store"></i>
                <?php endif; ?>
            </div>
        </div>

        <!-- Header -->
        <div class="header">
            <h1>Welcome to <?php echo htmlspecialchars($business['name']); ?></h1>
            <p><?php echo htmlspecialchars($headerText); ?></p>
        </div>

        <!-- Menu Container -->
        <div class="menu-container">
            <!-- Category Navigation -->
            <?php if (!empty($itemsByCategory)): ?>
                <div class="category-nav" role="tablist" aria-label="Menu categories">
                    <button class="category-btn active" data-category="all" aria-pressed="true"><i class="fas fa-utensils"></i> All Menu</button>
                    <?php foreach ($itemsByCategory as $categoryId => $category): ?>
                        <button class="category-btn" data-category="category-<?php echo $categoryId; ?>"><?php echo htmlspecialchars($category['name']); ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Menu Sections -->
            <?php if (empty($itemsByCategory)): ?>
                <div class="menu-section">
                    <div class="empty-state">
                        <i class="fas fa-utensils"></i>
                        <h3>No menu items available yet.</h3>
                        <p>Please check back later.</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($itemsByCategory as $categoryId => $category): ?>
                    <div class="menu-section" id="category-<?php echo $categoryId; ?>">
                        <div class="category-header">
                            <h2><?php echo htmlspecialchars($category['name']); ?></h2>
                            <?php if (!empty($category['description'])): ?>
                                <p><?php echo htmlspecialchars($category['description']); ?></p>
                            <?php endif; ?>
                        </div>

                        <div class="menu-items">
                            <?php foreach ($category['items'] as $item): ?>
                                <div class="menu-item" data-item-id="<?php echo intval($item['id']); ?>">
                                    <?php if (!empty($item['tag'])): ?>
                                        <div class="item-tag-highlights" aria-hidden="true">
                                            <?php
                                            $tags = array_map('trim', explode(',', $item['tag']));
                                            foreach ($tags as $tag) {
                                                $tagClass = 'default';
                                                $tagIcon = 'fas fa-tag';
                                                $upper = strtoupper($tag);
                                                if (strpos($upper, 'POPULAR') !== false) { $tagClass = 'popular'; $tagIcon = 'fas fa-star'; }
                                                elseif (strpos($upper, 'SPICY') !== false) { $tagClass = 'spicy'; $tagIcon = 'fas fa-pepper-hot'; }
                                                elseif (strpos($upper, 'HOT') !== false) { $tagClass = 'hot'; $tagIcon = 'fas fa-fire'; }
                                                elseif (strpos($upper, 'NEW') !== false) { $tagClass = 'new'; $tagIcon = 'fas fa-certificate'; }
                                            ?>
                                                <span class="tag-highlight <?php echo $tagClass; ?>"><i class="<?php echo $tagIcon; ?>"></i> <?php echo htmlspecialchars($tag); ?></span>
                                            <?php } ?>
                                        </div>
                                    <?php endif; ?>

                                    <div class="item-image" aria-hidden="<?php echo empty($item['image']) ? 'true' : 'false'; ?>">
                                        <?php
                                        $imagePath = getImagePath($item['image'] ?? '');
                                        if (!empty($imagePath)): ?>
                                            <img src="<?php echo htmlspecialchars($imagePath); ?>" alt="<?php echo htmlspecialchars($item['name']); ?>" onerror="this.onerror=null;this.parentElement.innerHTML='<div class=&quot;placeholder&quot;><i class=&quot;fas fa-utensils&quot;></i></div>';">
                                        <?php else: ?>
                                            <div class="placeholder" style="display:flex;align-items:center;justify-content:center;height:100%;background:linear-gradient(135deg,var(--primary),var(--secondary));color:#fff;"><i class="fas fa-utensils"></i></div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="item-details">
                                        <div>
                                            <div class="item-name"><?php echo htmlspecialchars($item['name']); ?></div>
                                            <?php if (!empty($item['description'])): ?>
                                                <div class="item-description"><?php echo htmlspecialchars($item['description']); ?></div>
                                            <?php endif; ?>
                                        </div>

                                        <div style="display:flex; align-items:center; justify-content:space-between; gap:10px; margin-top:8px;">
                                            <div class="item-price">Rs. <?php echo number_format($item['price'], 2); ?></div>
                                            <div>
                                                <button class="btn-primary open-order" data-item-id="<?php echo intval($item['id']); ?>" data-item-name="<?php echo htmlspecialchars($item['name']); ?>" data-item-price="<?php echo htmlspecialchars($item['price']); ?>">Order Now</button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="footer">
            <p>Scan the QR code to view this menu digitally</p>
            <div class="share-buttons">
                <button class="share-btn" onclick="shareMenu()"><i class="fas fa-share-alt"></i> Share Menu</button>
                <button class="share-btn" onclick="openQrModal()"><i class="fas fa-qrcode"></i> View QR Code</button>
            </div>
        </div>
    </div>

    <!-- QR Modal -->
    <div id="qrModal" class="modal-overlay" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-box" role="document" aria-labelledby="qrTitle">
            <h3 id="qrTitle"><i class="fas fa-qrcode" style="color:var(--primary); margin-right:8px;"></i> QR Code</h3>
            <p id="qrBusinessName" style="font-weight:700; margin-bottom:10px;"><?php echo htmlspecialchars($business['name']); ?></p>
            <img id="qrImage" class="qr-code-img" src="" alt="QR Code" style="max-width:320px; width:90%; height:auto;">
            <p style="margin-top:10px; color:#666;">Scan this QR code to open the menu on mobile devices</p>
            <div style="display:flex; gap:10px; justify-content:center; margin-top:12px;">
                <a id="qrDownload" class="btn-primary" href="?download_qr=1&business_id=<?php echo $businessId; ?>"><i class="fas fa-download"></i> Download</a>
                <button class="btn-secondary" onclick="closeQrModal()"><i class="fas fa-times"></i> Close</button>
            </div>
        </div>
    </div>

    <!-- Order Modal -->
    <div id="orderModal" class="modal-overlay" aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal-box" role="document" aria-labelledby="orderTitle">
            <h3 id="orderTitle"><i class="fas fa-shopping-cart" style="color:var(--primary); margin-right:8px;"></i> Place Order</h3>
            <form id="orderForm" class="order-form">
                <input type="hidden" name="business_id" value="<?php echo $businessId; ?>">
                <input type="hidden" name="item_id" id="order_item_id" value="">
                <div>
                    <label for="order_item_name">Item</label>
                    <input type="text" id="order_item_name" name="item_name" readonly>
                </div>
                <div>
                    <label for="order_qty">Quantity</label>
                    <input type="number" id="order_qty" name="qty" value="1" min="1">
                </div>
                <div>
                    <label for="order_table">Table No (optional)</label>
                    <input type="text" id="order_table" name="table_no" placeholder="Table no or seat">
                </div>
                <div>
                    <label for="order_customer">Customer Name (optional)</label>
                    <input type="text" id="order_customer" name="customer_name" placeholder="Your name">
                </div>
                <div style="display:flex; gap:10px; justify-content:flex-end; margin-top:6px;">
                    <button type="button" class="btn-secondary" onclick="closeOrderModal()">Cancel</button>
                    <button type="submit" class="btn-primary"><i class="fas fa-paper-plane"></i> Place Order</button>
                </div>
                <div id="orderMsg" style="margin-top:8px; color: green; font-weight:600; display:none;"></div>
            </form>
        </div>
    </div>

    <script>
        // Category navigation
        (function(){
            const categoryButtons = document.querySelectorAll('.category-btn');
            const menuSections = document.querySelectorAll('.menu-section');

            // show all
            menuSections.forEach(s => s.style.display = 'block');

            categoryButtons.forEach(btn => {
                btn.addEventListener('click', function(){
                    categoryButtons.forEach(b => { b.classList.remove('active'); b.setAttribute('aria-pressed', 'false'); });
                    this.classList.add('active');
                    this.setAttribute('aria-pressed', 'true');
                    const cat = this.getAttribute('data-category');
                    if (cat === 'all') {
                        menuSections.forEach(s => { s.style.display = 'block'; setTimeout(()=>s.scrollIntoView({behavior:'smooth', block:'start'}),100); });
                    } else {
                        menuSections.forEach(s => s.style.display = 'none');
                        const el = document.getElementById(cat);
                        if (el) {
                            el.style.display = 'block';
                            setTimeout(()=>el.scrollIntoView({behavior:'smooth', block:'start'}),100);
                        }
                    }
                });
            });

            // hash support
            if (window.location.hash) {
                const target = window.location.hash.replace('#','');
                const button = document.querySelector(`[data-category="${target}"]`);
                if (button) button.click();
            }
        })();

        // Share menu
        function shareMenu() {
            const data = {
                title: '<?php echo addslashes($business['name']); ?> Menu',
                text: 'Check out our menu',
                url: window.location.href
            };
            if (navigator.share) {
                navigator.share(data).catch(err => { alert('Share URL: ' + window.location.href); });
            } else {
                prompt('Copy this menu URL:', window.location.href);
            }
        }

        // QR modal
        function openQrModal() {
            const qrModal = document.getElementById('qrModal');
            const qrImage = document.getElementById('qrImage');
            const menuUrl = window.location.origin + '/menu.php?business=' + encodeURIComponent(<?php echo $businessId; ?>);
            qrImage.src = 'https://api.qrserver.com/v1/create-qr-code/?size=400x400&data=' + encodeURIComponent(menuUrl);
            qrModal.classList.add('open');
            qrModal.setAttribute('aria-hidden','false');
        }
        function closeQrModal() {
            const qrModal = document.getElementById('qrModal');
            qrModal.classList.remove('open');
            qrModal.setAttribute('aria-hidden','true');
            document.getElementById('qrImage').src = '';
        }
        document.getElementById('qrModal').addEventListener('click', function(e){ if (e.target === this) closeQrModal(); });
        document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeQrModal(); });

        // Order modal logic
        (function(){
            const openButtons = document.querySelectorAll('.open-order');
            const orderModal = document.getElementById('orderModal');
            const orderForm = document.getElementById('orderForm');
            const itemIdInput = document.getElementById('order_item_id');
            const itemNameInput = document.getElementById('order_item_name');
            const orderMsg = document.getElementById('orderMsg');

            openButtons.forEach(btn => {
                btn.addEventListener('click', function(){
                    const id = this.getAttribute('data-item-id');
                    const name = this.getAttribute('data-item-name');
                    itemIdInput.value = id;
                    itemNameInput.value = name;
                    orderMsg.style.display = 'none';
                    orderModal.classList.add('open');
                    orderModal.setAttribute('aria-hidden','false');
                });
            });

            window.closeOrderModal = function() {
                orderModal.classList.remove('open');
                orderModal.setAttribute('aria-hidden','true');
                orderForm.reset();
                orderMsg.style.display = 'none';
            }

            orderForm.addEventListener('submit', function(e){
                e.preventDefault();
                const formData = new FormData(orderForm);
                fetch('order_submit.php', {
                    method: 'POST',
                    body: formData
                })
                .then(resp => resp.json().catch(()=>({success:false,message:'Invalid response from server'})))
                .then(data => {
                    if (data && data.success) {
                        orderMsg.style.color = 'green';
                        orderMsg.textContent = data.message || 'Order placed!';
                        orderMsg.style.display = 'block';
                        setTimeout(() => { closeOrderModal(); }, 1400);
                    } else {
                        orderMsg.style.color = 'red';
                        orderMsg.textContent = data.message || 'Failed to place order.';
                        orderMsg.style.display = 'block';
                    }
                })
                .catch(err => {
                    orderMsg.style.color = 'red';
                    orderMsg.textContent = 'Network error.';
                    orderMsg.style.display = 'block';
                });
            });

            orderModal.addEventListener('click', function(e){ if (e.target === this) closeOrderModal(); });
            document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closeOrderModal(); });
        })();
    </script>
</body>
</html>