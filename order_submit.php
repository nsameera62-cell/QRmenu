<?php
include_once 'includes/database.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $business_id = $_POST['business_id'];
    $item_id = $_POST['item_id'];
    $qty = $_POST['qty'];
    $table_no = $_POST['table_no'] ?? '';
    $customer_name = $_POST['customer_name'] ?? '';
    $take_away = isset($_POST['take_away']) ? 1 : 0;

    // Get item details
    $db = new Database();
    $conn = $db->getConnection();
    $stmt = $conn->prepare("SELECT name FROM menu_items WHERE id=?");
    $stmt->execute([$item_id]);
    $item = $stmt->fetch(PDO::FETCH_ASSOC);

    // Prepare order items array
    $items = [['id'=>$item_id,'name'=>$item['name'],'qty'=>$qty]];

    $stmt = $conn->prepare("INSERT INTO orders (business_id, items, table_no, customer_name, take_away, status) VALUES (?, ?, ?, ?, ?, 'pending')");
    $stmt->execute([$business_id, json_encode($items), $table_no, $customer_name, $take_away]);

    // KOT print integration (optional for now)
    // include_once 'kot_printer.php'; printKot($conn->lastInsertId());

    echo json_encode(['success'=>true,'message'=>'Order placed!']);
    exit;
}
?>