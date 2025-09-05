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
$textColor = $customSettings['text_text_color'] ?? '#212529';
$cardBg = $customSettings['card_bg'] ?? '#ffffff';
$borderRadius = $customSettings['border_radius'] ?? '12';
$categoryColor = $customSettings['category_color'] ?? '#4361ee';
$categoryFontColor = $customSettings['category_font_color'] ?? '#ffffff';

// Get categories for this business
$stmt = $pdo->prepare("SELECT * FROM categories WHERE business_id = ? ORDER BY name ASC");
$stmt->execute([$businessId]);
$categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get menu items for this business - SORTED BY ID IN ASCENDING ORDER
$stmt = $pdo->prepare("
    SELECT mi.*, c.name as category_name 
    FROM menu_items mi 
    LEFT JOIN categories c ON mi.category_id = c.id 
    WHERE mi.business_id = ? 
    ORDER BY mi.id ASC, c.name ASC, mi.name ASC
");
$stmt->execute([$businessId]);
$menuItems = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Function to get correct image path
function getImagePath($imagePath, $businessId) {
    if (empty($imagePath)) {
        return null;
    }
    
    // If it's already a full URL, return as is
    if (filter_var($imagePath, FILTER_VALIDATE_URL)) {
        return $imagePath;
    }
    
    // Clean the path - remove any leading slashes or dots
    $imagePath = ltrim($imagePath, './');
    
    // For admin panel (menu.php is in admin folder), we need to go up one level
    // to access the root uploads directory
    if (file_exists('../' . $imagePath)) {
        return '../' . $imagePath;
    }
    
    // If file exists in root path (for direct access)
    if (file_exists($imagePath)) {
        return $imagePath;
    }
    
    // If still not found, return the path as is (it might work from web root)
    return '../' . $imagePath;
}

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

// If no categories exist but menu items do, create an "Uncategorized" category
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
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@300;400;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@400;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: <?php echo $fontFamily; ?>;
        }

        :root {
            --primary: <?php echo $primaryColor; ?>;
            --secondary: <?php echo $secondaryColor; ?>;
            --accent: #f72585;
            --light: #f8f9fa;
            --dark: <?php echo $textColor; ?>;
            --success: #4cc9f0;
            --warning: #f9c74f;
            --danger: #e74c3c;
            --popular: #6f42c1;
            --spicy: #dc3545;
            --hot: #fd7e14;
            --new: #20c997;
            --text-color: <?php echo $textColor; ?>;
            --card-bg: <?php echo $cardBg; ?>;
            --border-radius: <?php echo $borderRadius; ?>px;
            --category-color: <?php echo $categoryColor; ?>;
            --category-font-color: <?php echo $categoryFontColor; ?>;
        }

        body {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--text-color);
            line-height: 1.6;
            overflow-x: hidden;
            min-height: 100vh;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        /* Business Logo Section */
        .business-logo-section {
            text-align: center;
            margin-bottom: 30px;
        }

        .business-logo-circle {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            overflow: hidden;
            margin: 0 auto 20px;
            border: 4px solid rgba(255, 255, 255, 0.3);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .business-logo-circle img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .business-logo-circle i {
            font-size: 3rem;
            color: rgba(255, 255, 255, 0.8);
        }

        /* Header Section */
        .header {
            text-align: center;
            margin-bottom: 40px;
            padding: 30px;
            background: rgba(255, 255, 255, 0.1);
            backdrop-filter: blur(10px);
            border-radius: var(--border-radius);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
            animation: fadeIn 1s ease-out;
        }

        .header::before {
            content: '';
            position: absolute;
            top: -50%;
            left: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.1) 0%, transparent 60%);
            animation: pulse 8s infinite alternate;
        }

        .header h1 {
            font-size: 2.8rem;
            font-weight: 700;
            margin-bottom: 15px;
            color: white;
            text-shadow: 2px 2px 10px rgba(0,0,0,0.2);
            position: relative;
            animation: slideDown 1s ease-out;
        }

        .header p {
            font-size: 1.2rem;
            opacity: 0.9;
            max-width: 600px;
            margin: 0 auto;
            color: white;
            position: relative;
            animation: slideUp 1s ease-out;
        }

        /* Menu Container */
        .menu-container {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: 0 15px 35px rgba(0, 0, 0, 0.1);
            overflow: hidden;
            margin-bottom: 40px;
            animation: fadeIn 1s ease-out 0.3s both;
        }

        /* Category Navigation */
        .category-nav {
            display: flex;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px;
            padding: 20px;
            background: rgba(var(--primary-rgb), 0.1);
            border-bottom: 1px solid rgba(0,0,0,0.1);
        }

        .category-btn {
            padding: 10px 20px;
            background: white;
            border: none;
            border-radius: 50px;
            font-weight: 600;
            color: var(--text-color);
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .category-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.12);
        }

        .category-btn.active {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
        }

        /* Menu Sections */
        .menu-section {
            padding: 30px;
        }

        .category-header {
            background: linear-gradient(135deg, var(--category-color) 0%, var(--secondary) 100%);
            color: var(--category-font-color);
            padding: 20px 25px;
            border-radius: var(--border-radius);
            margin-bottom: 25px;
            position: relative;
            overflow: hidden;
        }

        .category-header h2 {
            font-size: 1.8rem;
            margin-bottom: 5px;
            position: relative;
        }

        .category-header p {
            opacity: 0.9;
            position: relative;
        }

        .menu-items {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
        }

        /* Menu Item Cards - Desktop */
        .menu-item {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            overflow: hidden;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.06);
            transition: all 0.3s ease;
            position: relative;
            opacity: 0;
            transform: translateY(20px);
            animation: fadeInUp 0.6s ease-out forwards;
        }

        .menu-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.1);
        }

        .item-image {
            width: 100%;
            height: 200px;
            overflow: hidden;
            position: relative;
        }

        .item-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.5s ease;
        }

        .menu-item:hover .item-image img {
            transform: scale(1.05);
        }

        .item-image .placeholder {
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            font-size: 3rem;
        }

        .item-details {
            padding: 20px;
            position: relative;
        }

        .item-name {
            font-size: 1.3rem;
            font-weight: 700;
            margin-bottom: 10px;
            color: var(--text-color);
        }

        .item-description {
            color: #666;
            margin-bottom: 15px;
            line-height: 1.5;
        }

        .item-price {
            font-weight: bold;
            color: var(--primary);
            font-size: 1.2rem;
            margin-bottom: 10px;
        }

        /* Tag highlights positioned on the right side */
        .item-tag-highlights {
            position: absolute;
            top: 15px;
            right: 15px;
            display: flex;
            flex-direction: column;
            gap: 5px;
            z-index: 2;
        }

        .tag-highlight {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.3);
            backdrop-filter: blur(10px);
        }

        .tag-highlight.popular {
            background: rgba(111, 66, 193, 0.9);
            color: white;
        }

        .tag-highlight.spicy {
            background: rgba(220, 53, 69, 0.9);
            color: white;
        }

        .tag-highlight.hot {
            background: rgba(253, 126, 20, 0.9);
            color: white;
        }

        .tag-highlight.new {
            background: rgba(32, 201, 151, 0.9);
            color: white;
        }

        .tag-highlight.default {
            background: rgba(67, 97, 238, 0.9);
            color: white;
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: 666;
            grid-column: 1 / -1;
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: #ccc;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: #555;
        }

        /* Footer */
        .footer {
            text-align: center;
            margin-top: 40px;
            padding: 30px;
            color: white;
            font-size: 0.9rem;
        }

        /* Share buttons */
        .share-buttons {
            display: flex;
            justify-content: center;
            gap: 15px;
            margin-top: 20px;
        }

        .share-btn {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(255, 255, 255, 0.2);
            color: white;
            backdrop-filter: blur(10px);
            transition: all 0.3s ease;
        }

        .share-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        @keyframes fadeInUp {
            from { 
                opacity: 0;
                transform: translateY(20px);
            }
            to { 
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slideDown {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0% { transform: scale(1); opacity: 0.5; }
            50% { transform: scale(1.1); opacity: 0.7; }
            100% { transform: scale(1); opacity: 0.5; }
        }

        /* Mobile Responsive Design */
        @media (max-width: 768px) {
            .header h1 {
                font-size: 2.2rem;
            }
            
            .header p {
                font-size: 1rem;
            }
            
            .category-nav {
                flex-direction: column;
                align-items: center;
            }
            
            .category-btn {
                width: 100%;
                justify-content: center;
            }
            
            .menu-items {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .menu-section {
                padding: 20px;
            }

            /* Mobile Layout: Horizontal card with image on right */
            .menu-item {
                display: flex;
                height: auto;
                min-height: 120px;
                overflow: visible;
            }

            .menu-item:hover {
                transform: none;
                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.08);
            }

            .item-details {
                flex: 1;
                padding: 15px;
                display: flex;
                flex-direction: column;
                justify-content: space-between;
            }

            /* Image container with tags positioned above it on mobile */
            .image-container {
                position: relative;
                width: 100px;
                flex-shrink: 0;
                margin: 10px;
                order: 2;
                display: flex;
                flex-direction: column;
                align-items: flex-end;
            }

            .item-image {
                width: 100%;
                height: 100px;
                border-radius: 8px;
                overflow: hidden;
            }

            .item-image img {
                width: 100%;
                height: 100%;
                object-fit: cover;
            }

            .item-image .placeholder {
                width: 100%;
                height: 100%;
                display: flex;
                align-items: center;
                justify-content: center;
                background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
                color: white;
                font-size: 1.5rem;
                border-radius: 8px;
            }

            /* Tags positioned above the image on mobile */
            .item-tag-highlights {
                position: relative;
                top: auto;
                right: auto;
                left: auto;
                display: flex;
                flex-direction: row;
                flex-wrap: wrap;
                gap: 3px;
                z-index: 3;
                justify-content: flex-end;
                margin-bottom: 5px;
                width: 100%;
            }

            .tag-highlight {
                font-size: 0.6rem;
                padding: 3px 6px;
                border-radius: 12px;
            }

            .item-name {
                font-size: 1.1rem;
                font-weight: 600;
                margin-bottom: 5px;
                color: var(--text-color);
                line-height: 1.3;
            }

            .item-description {
                color: #666;
                margin-bottom: 10px;
                line-height: 1.4;
                font-size: 0.9rem;
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .item-price {
                font-weight: bold;
                color: var(--primary);
                font-size: 1.1rem;
                margin-top: auto;
            }
            
            .business-logo-circle {
                width: 100px;
                height: 100px;
            }
            
            .business-logo-circle i {
                font-size: 2.5rem;
            }

            .category-header {
                padding: 15px 20px;
            }

            .category-header h2 {
                font-size: 1.5rem;
            }

            .share-buttons {
                flex-direction: column;
                align-items: center;
                gap: 10px;
            }

            .share-btn {
                width: 200px;
                justify-content: center;
            }
        }

        /* Tablet view */
        @media (min-width: 769px) and (max-width: 1024px) {
            .menu-items {
                grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            }
        }

        /* Desktop hover effects (disable on mobile) */
        @media (min-width: 769px) {
            .menu-item:hover .item-image img {
                transform: scale(1.05);
            }
        }

        /* Stagger animations for menu items */
        .menu-item:nth-child(1) { animation-delay: 0.1s; }
        .menu-item:nth-child(2) { animation-delay: 0.2s; }
        .menu-item:nth-child(3) { animation-delay: 0.3s; }
        .menu-item:nth-child(4) { animation-delay: 0.4s; }
        .menu-item:nth-child(5) { animation-delay: 0.5s; }
        .menu-item:nth-child(6) { animation-delay: 0.6s; }
    </style>
</head>
<body>
    <div class="container">
        <!-- Business Logo Section -->
        <div class="business-logo-section">
            <div class="business-logo-circle">
                <?php 
                $logoPath = getImagePath($business['logo_url'] ?? '', $businessId);
                if (!empty($logoPath) && $logoPath !== 'NULL'): ?>
                    <img src="<?php echo htmlspecialchars($logoPath); ?>" 
                         alt="<?php echo htmlspecialchars($business['name']); ?>"
                         onerror="this.onerror=null; this.innerHTML='<i class=\'fas fa-store\'></i>';">
                <?php else: ?>
                    <i class="fas fa-store"></i>
                <?php endif; ?>
            </div>
        </div>

        <!-- Header Section -->
        <div class="header">
            <h1>Welcome to <?php echo htmlspecialchars($business['name']); ?></h1>
            <p><?php echo htmlspecialchars($headerText); ?></p>
        </div>

        <!-- Menu Container -->
        <div class="menu-container">
            <!-- Category Navigation -->
            <?php if (!empty($itemsByCategory)): ?>
            <div class="category-nav">
                <button class="category-btn active" data-category="all">
                    <i class="fas fa-utensils"></i> All Menu
                </button>
                <?php foreach ($itemsByCategory as $categoryId => $category): ?>
                <button class="category-btn" data-category="category-<?php echo $categoryId; ?>">
                    <i class="fas fa-folder"></i> <?php echo htmlspecialchars($category['name']); ?>
                </button>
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
                                <div class="menu-item">
                                    <div class="item-details">
                                        <div>
                                            <h3 class="item-name"><?php echo htmlspecialchars($item['name']); ?></h3>
                                            
                                            <?php if (!empty($item['description'])): ?>
                                                <p class="item-description"><?php echo htmlspecialchars($item['description']); ?></p>
                                            <?php endif; ?>
                                        </div>
                                        
                                        <div class="item-price">Rs. <?php echo number_format($item['price'], 2); ?></div>
                                    </div>

                                    <!-- Image container with tags above it for mobile -->
                                    <div class="image-container">
                                        <!-- Tags positioned above the image on mobile -->
                                        <?php if (!empty($item['tag'])): ?>
                                            <div class="item-tag-highlights">
                                                <?php 
                                                $tags = explode(',', $item['tag']);
                                                foreach ($tags as $tag): 
                                                    $tag = trim($tag);
                                                    $tagClass = 'default';
                                                    $tagIcon = 'fas fa-tag';
                                                    
                                                    if (stripos($tag, 'POPULAR') !== false) {
                                                        $tagClass = 'popular';
                                                        $tagIcon = 'fas fa-star';
                                                    } elseif (stripos($tag, 'SPICY') !== false) {
                                                        $tagClass = 'spicy';
                                                        $tagIcon = 'fas fa-pepper-hot';
                                                    } elseif (stripos($tag, 'HOT') !== false) {
                                                        $tagClass = 'hot';
                                                        $tagIcon = 'fas fa-fire';
                                                    } elseif (stripos($tag, 'NEW') !== false) {
                                                        $tagClass = 'new';
                                                        $tagIcon = 'fas fa-certificate';
                                                    }
                                                ?>
                                                    <span class="tag-highlight <?php echo $tagClass; ?>">
                                                        <i class="<?php echo $tagIcon; ?>"></i>
                                                        <?php echo htmlspecialchars($tag); ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endif; ?>

                                        <div class="item-image">
                                            <?php 
                                            $imagePath = getImagePath($item['image'] ?? '', $businessId);
                                            if (!empty($imagePath)): ?>
                                                <img src="<?php echo htmlspecialchars($imagePath); ?>" 
                                                     alt="<?php echo htmlspecialchars($item['name']); ?>"
                                                     onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'placeholder\'><i class=\'fas fa-utensils\'></i></div>';">
                                            <?php else: ?>
                                                <div class="placeholder"><i class="fas fa-utensils"></i></div>
                                            <?php endif; ?>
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
                <button class="share-btn" onclick="shareMenu()">
                    <i class="fas fa-share-alt"></i> Share Menu
                </button>
                <button class="share-btn" onclick="showQRCode()">
                    <i class="fas fa-qrcode"></i> View QR Code
                </button>
            </div>
        </div>
    </div>

    <!-- QR Code Modal -->
    <div id="qrModal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 1000; justify-content: center; align-items: center;">
        <div style="background: white; padding: 20px; border-radius: 15px; text-align: center;">
            <h3 style="margin-bottom: 15px;">Scan QR Code</h3>
            <img src="https://api.qrserver.com/v1/create-qr-code/?size=200x200&data=<?php echo urlencode('https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI']); ?>" alt="QR Code">
            <p style="margin-top: 15px;">
                <button onclick="document.getElementById('qrModal').style.display = 'none'" style="padding: 10px 20px; background: var(--primary); color: white; border: none; border-radius: 8px; cursor: pointer;">
                    Close
                </button>
            </p>
        </div>
    </div>

    <script>
        // Category navigation functionality
        document.addEventListener('DOMContentLoaded', function() {
            const categoryButtons = document.querySelectorAll('.category-btn');
            const menuSections = document.querySelectorAll('.menu-section');
            
            // Show all categories initially
            menuSections.forEach(section => {
                section.style.display = 'block';
            });
            
            // Add click event listeners to category buttons
            categoryButtons.forEach(button => {
                button.addEventListener('click', function() {
                    // Remove active class from all buttons
                    categoryButtons.forEach(btn => btn.classList.remove('active'));
                    
                    // Add active class to clicked button
                    this.classList.add('active');
                    
                    const category = this.getAttribute('data-category');
                    
                    if (category === 'all') {
                        // Show all menu sections
                        menuSections.forEach(section => {
                            section.style.display = 'block';
                            setTimeout(() => {
                                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            }, 100);
                        });
                    } else {
                        // Hide all menu sections
                        menuSections.forEach(section => {
                            section.style.display = 'none';
                        });
                        
                        // Show the selected category
                        const targetSection = document.getElementById(category);
                        if (targetSection) {
                            targetSection.style.display = 'block';
                            setTimeout(() => {
                                targetSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
                            }, 100);
                        }
                    }
                });
            });
            
            // Check if URL has a hash (specific category)
            if (window.location.hash) {
                const targetCategory = window.location.hash.substring(1);
                const targetButton = document.querySelector(`[data-category="${targetCategory}"]`);
                
                if (targetButton) {
                    targetButton.click();
                }
            }
        });
        
        // Share menu function
        function shareMenu() {
            if (navigator.share) {
                navigator.share({
                    title: '<?php echo htmlspecialchars($business['name']); ?> Menu',
                    text: 'Check out our delicious menu!',
                    url: window.location.href
                })
                .catch(error => {
                    console.log('Error sharing:', error);
                    alert('Share URL: ' + window.location.href);
                });
            } else {
                alert('Share this menu using this URL: ' + window.location.href);
            }
        }
        
        // Show QR code function
        function showQRCode() {
            document.getElementById('qrModal').style.display = 'flex';
        }
    </script>
</body>
</html>