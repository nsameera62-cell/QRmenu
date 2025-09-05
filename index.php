<?php
include_once 'includes/config.php';
include_once 'includes/database.php';
include_once 'includes/functions.php';
include_once 'includes/auth.php';

// Initialize database if needed
$database = new Database();
$database->initDatabase();

$businesses = getBusinesses();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>QR Menu System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }

        :root {
            --primary: #4361ee;
            --secondary: #3a0ca3;
            --accent: #f72585;
            --light: #f8f9fa;
            --dark: #212529;
            --success: #4cc9f0;
            --warning: #f9c74f;
            --gray: #6c757d;
            --light-gray: #e9ecef;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            color: white;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

        header {
            text-align: center;
            padding: 40px 20px;
        }

        header h1 {
            font-size: 3rem;
            font-weight: 700;
            margin-bottom: 15px;
        }

        header p {
            font-size: 1.2rem;
            opacity: 0.9;
            max-width: 600px;
            margin: 0 auto;
        }

        .businesses-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 25px;
            margin: 40px 0;
        }

        .business-card {
            background: rgba(255, 255, 255, 0.08);
            backdrop-filter: blur(6px);
            border-radius: 16px;
            padding: 25px;
            text-align: center;
            transition: all 0.25s ease;
            border: 1px solid rgba(255, 255, 255, 0.12);
            display: flex;
            flex-direction: column;
            align-items: center;
        }

        .business-card:hover {
            transform: translateY(-8px);
            background: rgba(255, 255, 255, 0.11);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.18);
        }

        .business-logo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            overflow: hidden;
            margin-bottom: 20px;
            border: 3px solid rgba(255, 255, 255, 0.28);
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.14);
        }

        .business-logo img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .business-logo i {
            font-size: 2.5rem;
            color: rgba(255, 255, 255, 0.9);
        }

        .business-card h2 {
            font-size: 1.5rem;
            margin-bottom: 15px;
            color: white;
        }

        .business-description {
            color: rgba(255, 255, 255, 0.85);
            margin-bottom: 20px;
            flex-grow: 1;
        }

        .business-actions {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .btn {
            padding: 12px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.18s ease;
            display: inline-block;
            border: none;
            cursor: pointer;
            text-align: center;
        }

        /*
           Buttons: single solid color (no gradients) and
           color choices match the theme/background.
           Hover uses a subtle brightness change instead of gradient.
        */

        .btn-primary {
            background: var(--primary);
            color: white;
        }

        .btn-primary:hover {
            filter: brightness(0.92);
            transform: translateY(-2px);
        }

        .btn-secondary {
            /* semi-transparent white to match the frosted card look */
            background: rgba(255, 255, 255, 0.12);
            color: white;
            border: 1px solid rgba(255,255,255,0.08);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.18);
            transform: translateY(-2px);
        }

        .btn-warning {
            background: var(--warning);
            color: var(--dark);
        }

        .btn-warning:hover {
            filter: brightness(0.95);
            transform: translateY(-2px);
        }

        .no-businesses {
            text-align: center;
            padding: 60px 20px;
            background: rgba(255, 255, 255, 0.08);
            border-radius: 16px;
            margin: 40px 0;
        }

        .no-businesses p {
            font-size: 1.2rem;
            margin-bottom: 20px;
        }

        .admin-link {
            text-align: center;
            margin: 40px 0;
        }

        footer {
            text-align: center;
            padding: 30px;
            color: rgba(255, 255, 255, 0.75);
            border-top: 1px solid rgba(255, 255, 255, 0.08);
        }

        @media (max-width: 768px) {
            header h1 {
                font-size: 2.2rem;
            }

            .businesses-grid {
                grid-template-columns: 1fr;
            }

            .business-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <header>
            <h1><i class="fas fa-qrcode"></i> Welcome to QR Menu System</h1>
            <p>Select a business to view their menu or manage as admin</p>
        </header>

        <div class="businesses-grid">
            <?php if (!empty($businesses)): ?>
                <?php foreach ($businesses as $business): ?>
                    <div class="business-card">
                        <div class="business-logo">
                            <?php if (!empty($business['logo_url']) && $business['logo_url'] !== 'NULL'): ?>
                                <img src="<?php echo htmlspecialchars($business['logo_url']); ?>" alt="<?php echo htmlspecialchars($business['name']); ?>">
                            <?php else: ?>
                                <i class="fas fa-store"></i>
                            <?php endif; ?>
                        </div>

                        <h2><?php echo htmlspecialchars($business['name']); ?></h2>

                        <?php if (!empty($business['description'])): ?>
                            <p class="business-description"><?php echo htmlspecialchars($business['description']); ?></p>
                        <?php else: ?>
                            <p class="business-description">No description provided</p>
                        <?php endif; ?>

                        <div class="business-actions">
                            <a href="menu.php?business=<?php echo $business['id']; ?>" class="btn btn-primary">View Menu</a>
                            <?php if (isAdminLoggedIn()): ?>
                                <a href="admin/businesses.php?action=edit&id=<?php echo $business['id']; ?>" class="btn btn-secondary">Edit</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="no-businesses">
                    <p>No businesses available.</p>
                    <?php if (isAdminLoggedIn()): ?>
                        <a href="admin/businesses.php" class="btn btn-primary">Add Your First Business</a>
                    <?php else: ?>
                        <a href="admin/login.php" class="btn btn-primary">Admin Login</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="admin-link">
            <?php if (isAdminLoggedIn()): ?>
                <a href="admin/dashboard.php" class="btn btn-secondary">Admin Dashboard</a>
                <a href="admin/logout.php" class="btn btn-warning">Logout</a>
            <?php else: ?>
                <a href="admin/login.php" class="btn btn-secondary">Admin Login</a>
            <?php endif; ?>
        </div>

        <footer>
            <p>&copy; <?php echo date('Y'); ?> QR Menu System. All rights reserved.</p>
        </footer>
    </div>
</body>
</html>