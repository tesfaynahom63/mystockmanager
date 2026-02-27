<?php
// api.php - Modified for InfinityFree
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type, Authorization, User-Agent");
header("Content-Type: application/json");

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

// Add this to bypass security checks
if (isset($_GET['i']) || isset($_POST['i'])) {
    // This is the security redirect, handle it
    http_response_code(200);
    echo json_encode(['success' => true, 'message' => 'Bypassed security check']);
    exit();
}

// Database configuration
define('DB_HOST', 'sql112.infinityfree.com');
define('DB_NAME', 'if0_41133789_stocks_manager');
define('DB_USER', 'if0_41133789');
define('DB_PASS', 'natboyz63'); // Add your password

// Rest of your code...

// Custom error handler to ensure JSON responses
function handleError($errno, $errstr, $errfile, $errline) {
    $error = [
        'success' => false,
        'message' => "PHP Error: $errstr",
        'data' => [
            'file' => $errfile,
            'line' => $errline
        ]
    ];
    echo json_encode($error);
    exit();
}
set_error_handler('handleError');

// Exception handler
function handleException($exception) {
    $error = [
        'success' => false,
        'message' => "Exception: " . $exception->getMessage(),
        'data' => [
            'file' => $exception->getFile(),
            'line' => $exception->getLine()
        ]
    ];
    echo json_encode($error);
    exit();
}
set_exception_handler('handleException');

// Connect to database with better error handling
function getDB() {
    try {
        $pdo = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4", 
            DB_USER, 
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $pdo;
    } catch(PDOException $e) {
        sendResponse(false, "Database connection failed: " . $e->getMessage(), null, 500);
        exit();
    }
}

// Helper function to send JSON response
function sendResponse($success, $message, $data = null, $statusCode = 200) {
    http_response_code($statusCode);
    $response = [
        'success' => $success,
        'message' => $message,
        'data' => $data
    ];
    echo json_encode($response, JSON_PRETTY_PRINT);
    exit();
}

// Get request method and path
$method = $_SERVER['REQUEST_METHOD'];
$path_info = $_SERVER['PATH_INFO'] ?? '';
$request = explode('/', trim($path_info, '/'));
$resource = $request[0] ?? '';
$id = $request[1] ?? null;

// Get input data
$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

// Log request for debugging (optional)
error_log("Request: $method /$resource" . ($id ? "/$id" : ""));

// Router
try {
    switch ($resource) {
        case 'init':
            handleInit();
            break;
            
        case 'products':
            handleProducts($method, $id, $input);
            break;
            
        case 'categories':
            handleCategories($method, $id, $input);
            break;
            
        case 'stock':
            handleStock($method, $id, $input);
            break;
            
        case 'stats':
            handleStats();
            break;
            
        case 'test':
            // Simple test endpoint
            sendResponse(true, 'API is working', [
                'method' => $method,
                'resource' => $resource,
                'id' => $id,
                'input' => $input,
                'server' => $_SERVER['SERVER_NAME']
            ]);
            break;
            
        default:
            sendResponse(false, 'Invalid endpoint: /' . $resource, [
                'available_endpoints' => ['init', 'products', 'categories', 'stock', 'stats', 'test']
            ], 404);
    }
} catch (Exception $e) {
    sendResponse(false, 'Server error: ' . $e->getMessage(), null, 500);
}

// Initialize database tables
function handleInit() {
    $pdo = getDB();
    
    try {
        // Create tables if they don't exist
        $queries = [
            "CREATE TABLE IF NOT EXISTS categories (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(100) NOT NULL UNIQUE,
                description TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            
            "CREATE TABLE IF NOT EXISTS products (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                description TEXT,
                price DECIMAL(10,2) NOT NULL,
                quantity INT NOT NULL DEFAULT 0,
                category_id INT,
                sku VARCHAR(50) UNIQUE,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
            
            "CREATE TABLE IF NOT EXISTS stock_transactions (
                id INT AUTO_INCREMENT PRIMARY KEY,
                product_id INT NOT NULL,
                type ENUM('in', 'out') NOT NULL,
                quantity INT NOT NULL,
                notes TEXT,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        ];
        
        foreach ($queries as $query) {
            $pdo->exec($query);
        }
        
        // Insert sample categories if none exist
        $stmt = $pdo->query("SELECT COUNT(*) FROM categories");
        if ($stmt->fetchColumn() == 0) {
            $sampleCategories = [
                ['Electronics', 'Electronic items and gadgets'],
                ['Clothing', 'Apparel and fashion items'],
                ['Food', 'Food and beverage items'],
                ['Furniture', 'Home and office furniture']
            ];
            
            $stmt = $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
            foreach ($sampleCategories as $cat) {
                $stmt->execute($cat);
            }
        }
        
        // Insert sample products if none exist
        $stmt = $pdo->query("SELECT COUNT(*) FROM products");
        if ($stmt->fetchColumn() == 0) {
            $sampleProducts = [
                ['Laptop', 'High-performance laptop', 999.99, 10, 1, 'SKU001'],
                ['T-Shirt', 'Cotton t-shirt', 19.99, 50, 2, 'SKU002'],
                ['Coffee', 'Premium coffee beans', 14.99, 100, 3, 'SKU003'],
                ['Desk Chair', 'Ergonomic office chair', 199.99, 15, 4, 'SKU004']
            ];
            
            $stmt = $pdo->prepare("INSERT INTO products (name, description, price, quantity, category_id, sku) VALUES (?, ?, ?, ?, ?, ?)");
            foreach ($sampleProducts as $prod) {
                $stmt->execute($prod);
            }
        }
        
        sendResponse(true, 'Database initialized successfully', [
            'tables_created' => true,
            'sample_data_added' => true
        ]);
        
    } catch (PDOException $e) {
        sendResponse(false, 'Database initialization failed: ' . $e->getMessage(), null, 500);
    }
}

// Handle products endpoints
function handleProducts($method, $id, $input) {
    $pdo = getDB();
    
    switch ($method) {
        case 'GET':
            if ($id) {
                // Get single product
                $stmt = $pdo->prepare("
                    SELECT p.*, c.name as category_name 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    WHERE p.id = ?
                ");
                $stmt->execute([$id]);
                $product = $stmt->fetch();
                
                if ($product) {
                    sendResponse(true, 'Product found', $product);
                } else {
                    sendResponse(false, 'Product not found', null, 404);
                }
            } else {
                // Get all products with category names
                $stmt = $pdo->query("
                    SELECT p.*, c.name as category_name 
                    FROM products p 
                    LEFT JOIN categories c ON p.category_id = c.id 
                    ORDER BY p.created_at DESC
                ");
                $products = $stmt->fetchAll();
                sendResponse(true, 'Products retrieved', $products);
            }
            break;
            
        case 'POST':
            // Create new product
            $required = ['name', 'price', 'quantity'];
            foreach ($required as $field) {
                if (!isset($input[$field]) || empty($input[$field])) {
                    sendResponse(false, "Field '$field' is required", null, 400);
                }
            }
            
            $sku = $input['sku'] ?? 'SKU' . time() . rand(100, 999);
            
            $stmt = $pdo->prepare("
                INSERT INTO products (name, description, price, quantity, category_id, sku) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $input['name'],
                $input['description'] ?? '',
                $input['price'],
                $input['quantity'],
                $input['category_id'] ?? null,
                $sku
            ]);
            
            $productId = $pdo->lastInsertId();
            
            // Record initial stock transaction
            if ($input['quantity'] > 0) {
                $stmt = $pdo->prepare("INSERT INTO stock_transactions (product_id, type, quantity, notes) VALUES (?, 'in', ?, 'Initial stock')");
                $stmt->execute([$productId, $input['quantity']]);
            }
            
            sendResponse(true, 'Product created successfully', ['id' => $productId], 201);
            break;
            
        case 'PUT':
            // Update product
            if (!$id) {
                sendResponse(false, 'Product ID required', null, 400);
            }
            
            $fields = [];
            $values = [];
            
            $updatable = ['name', 'description', 'price', 'quantity', 'category_id'];
            foreach ($updatable as $field) {
                if (isset($input[$field])) {
                    $fields[] = "$field = ?";
                    $values[] = $input[$field];
                }
            }
            
            if (empty($fields)) {
                sendResponse(false, 'No fields to update', null, 400);
            }
            
            $values[] = $id;
            $stmt = $pdo->prepare("UPDATE products SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($values);
            
            sendResponse(true, 'Product updated successfully');
            break;
            
        case 'DELETE':
            // Delete product
            if (!$id) {
                sendResponse(false, 'Product ID required', null, 400);
            }
            
            $stmt = $pdo->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$id]);
            
            sendResponse(true, 'Product deleted successfully');
            break;
            
        default:
            sendResponse(false, 'Method not allowed', null, 405);
    }
}

// Handle categories endpoints
function handleCategories($method, $id, $input) {
    $pdo = getDB();
    
    switch ($method) {
        case 'GET':
            if ($id) {
                $stmt = $pdo->prepare("SELECT * FROM categories WHERE id = ?");
                $stmt->execute([$id]);
                $category = $stmt->fetch();
                
                if ($category) {
                    // Get products in this category
                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
                    $stmt->execute([$id]);
                    $category['products_count'] = $stmt->fetch()['count'];
                    
                    sendResponse(true, 'Category found', $category);
                } else {
                    sendResponse(false, 'Category not found', null, 404);
                }
            } else {
                $stmt = $pdo->query("SELECT * FROM categories ORDER BY name");
                $categories = $stmt->fetchAll();
                
                // Add product count for each category
                foreach ($categories as &$category) {
                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
                    $stmt->execute([$category['id']]);
                    $category['products_count'] = $stmt->fetch()['count'];
                }
                
                sendResponse(true, 'Categories retrieved', $categories);
            }
            break;
            
        case 'POST':
            if (!isset($input['name']) || empty($input['name'])) {
                sendResponse(false, 'Category name is required', null, 400);
            }
            
            try {
                $stmt = $pdo->prepare("INSERT INTO categories (name, description) VALUES (?, ?)");
                $stmt->execute([$input['name'], $input['description'] ?? '']);
                sendResponse(true, 'Category created successfully', ['id' => $pdo->lastInsertId()], 201);
            } catch (PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    sendResponse(false, 'Category name already exists', null, 409);
                } else {
                    throw $e;
                }
            }
            break;
            
        case 'PUT':
            if (!$id) {
                sendResponse(false, 'Category ID required', null, 400);
            }
            
            $fields = [];
            $values = [];
            
            if (isset($input['name'])) {
                $fields[] = "name = ?";
                $values[] = $input['name'];
            }
            
            if (isset($input['description'])) {
                $fields[] = "description = ?";
                $values[] = $input['description'];
            }
            
            if (empty($fields)) {
                sendResponse(false, 'No fields to update', null, 400);
            }
            
            $values[] = $id;
            $stmt = $pdo->prepare("UPDATE categories SET " . implode(', ', $fields) . " WHERE id = ?");
            $stmt->execute($values);
            
            sendResponse(true, 'Category updated successfully');
            break;
            
        case 'DELETE':
            if (!$id) {
                sendResponse(false, 'Category ID required', null, 400);
            }
            
            // Check if category has products
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM products WHERE category_id = ?");
            $stmt->execute([$id]);
            if ($stmt->fetch()['count'] > 0) {
                sendResponse(false, 'Cannot delete category with products', null, 400);
            }
            
            $stmt = $pdo->prepare("DELETE FROM categories WHERE id = ?");
            $stmt->execute([$id]);
            
            sendResponse(true, 'Category deleted successfully');
            break;
            
        default:
            sendResponse(false, 'Method not allowed', null, 405);
    }
}

// Handle stock transactions
function handleStock($method, $id, $input) {
    $pdo = getDB();
    
    switch ($method) {
        case 'GET':
            if ($id) {
                // Get transactions for a specific product
                $stmt = $pdo->prepare("
                    SELECT t.*, p.name as product_name 
                    FROM stock_transactions t 
                    JOIN products p ON t.product_id = p.id 
                    WHERE t.product_id = ? 
                    ORDER BY t.created_at DESC
                ");
                $stmt->execute([$id]);
                $transactions = $stmt->fetchAll();
            } else {
                // Get all recent transactions
                $stmt = $pdo->query("
                    SELECT t.*, p.name as product_name 
                    FROM stock_transactions t 
                    JOIN products p ON t.product_id = p.id 
                    ORDER BY t.created_at DESC 
                    LIMIT 100
                ");
                $transactions = $stmt->fetchAll();
            }
            sendResponse(true, 'Transactions retrieved', $transactions);
            break;
            
        case 'POST':
            // Add stock transaction
            $required = ['product_id', 'type', 'quantity'];
            foreach ($required as $field) {
                if (!isset($input[$field])) {
                    sendResponse(false, "Field '$field' is required", null, 400);
                }
            }
            
            if (!in_array($input['type'], ['in', 'out'])) {
                sendResponse(false, "Type must be 'in' or 'out'", null, 400);
            }
            
            if ($input['quantity'] <= 0) {
                sendResponse(false, "Quantity must be positive", null, 400);
            }
            
            // Check if product exists and has enough stock for 'out' transactions
            $stmt = $pdo->prepare("SELECT quantity FROM products WHERE id = ?");
            $stmt->execute([$input['product_id']]);
            $product = $stmt->fetch();
            
            if (!$product) {
                sendResponse(false, 'Product not found', null, 404);
            }
            
            if ($input['type'] === 'out' && $product['quantity'] < $input['quantity']) {
                sendResponse(false, 'Insufficient stock', null, 400);
            }
            
            // Begin transaction
            $pdo->beginTransaction();
            
            try {
                // Update product quantity
                $newQuantity = $input['type'] === 'in' 
                    ? $product['quantity'] + $input['quantity']
                    : $product['quantity'] - $input['quantity'];
                
                $stmt = $pdo->prepare("UPDATE products SET quantity = ? WHERE id = ?");
                $stmt->execute([$newQuantity, $input['product_id']]);
                
                // Record transaction
                $stmt = $pdo->prepare("
                    INSERT INTO stock_transactions (product_id, type, quantity, notes) 
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->execute([
                    $input['product_id'],
                    $input['type'],
                    $input['quantity'],
                    $input['notes'] ?? ''
                ]);
                
                $transactionId = $pdo->lastInsertId();
                $pdo->commit();
                
                sendResponse(true, 'Stock updated successfully', [
                    'transaction_id' => $transactionId,
                    'new_quantity' => $newQuantity
                ], 201);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                throw $e;
            }
            break;
            
        default:
            sendResponse(false, 'Method not allowed', null, 405);
    }
}

// Get statistics
function handleStats() {
    $pdo = getDB();
    
    $stats = [];
    
    // Total products
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM products");
    $stats['total_products'] = $stmt->fetch()['total'];
    
    // Total categories
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM categories");
    $stats['total_categories'] = $stmt->fetch()['total'];
    
    // Total stock value
    $stmt = $pdo->query("SELECT SUM(price * quantity) as total FROM products");
    $stats['total_stock_value'] = $stmt->fetch()['total'] ?? 0;
    
    // Low stock products (quantity < 10)
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM products WHERE quantity < 10");
    $stats['low_stock_count'] = $stmt->fetch()['total'];
    
    // Recent transactions
    $stmt = $pdo->query("
        SELECT t.*, p.name as product_name 
        FROM stock_transactions t 
        JOIN products p ON t.product_id = p.id 
        ORDER BY t.created_at DESC 
        LIMIT 5
    ");
    $stats['recent_transactions'] = $stmt->fetchAll();
    
    // Top products by stock
    $stmt = $pdo->query("
        SELECT name, quantity, price 
        FROM products 
        ORDER BY quantity DESC 
        LIMIT 5
    ");
    $stats['top_products'] = $stmt->fetchAll();
    
    sendResponse(true, 'Statistics retrieved', $stats);
}
?>
