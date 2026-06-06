<?php
require_once 'config.php';
require_once 'auth.php';

requireRole(['ADMIN', 'OFFICER']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $category = trim($_POST['category'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $deadline = $_POST['deadline'] ?? '';
    $status = $_POST['status'] ?? 'OPEN'; // Can be DRAFT or OPEN
    $edit_id = $_POST['edit_id'] ?? null;
    
    // Dynamic line items
    $items = $_POST['items'] ?? [];
    
    // Calculate total quantity for the legacy 'quantity' column just to satisfy any NOT NULL constraint
    $totalQuantity = 0;
    foreach ($items as $item) {
        $totalQuantity += (int)($item['qty'] ?? 0);
    }
    if ($totalQuantity === 0) $totalQuantity = 1; // Fallback
    
    $lineItemsJson = json_encode($items);

    $assigned_vendors = $_POST['assigned_vendors'] ?? []; // Array of vendor IDs

    if ($title && $deadline) {
        
        // Handle File Upload
        $attachmentPath = null;
        if (isset($_FILES['attachment']) && $_FILES['attachment']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0777, true);
            }
            $fileName = time() . '_' . basename($_FILES['attachment']['name']);
            $targetPath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['attachment']['tmp_name'], $targetPath)) {
                $attachmentPath = $targetPath;
            }
        }

        try {
            $pdo->beginTransaction();
            
            if ($edit_id) {
                // Update RFQ
                if ($attachmentPath) {
                    $stmt = $pdo->prepare("UPDATE rfqs SET title=?, category=?, description=?, quantity=?, line_items=?, deadline=?, status=?, attachment=? WHERE id=?");
                    $stmt->execute([$title, $category, $description, $totalQuantity, $lineItemsJson, $deadline, $status, $attachmentPath, $edit_id]);
                } else {
                    $stmt = $pdo->prepare("UPDATE rfqs SET title=?, category=?, description=?, quantity=?, line_items=?, deadline=?, status=? WHERE id=?");
                    $stmt->execute([$title, $category, $description, $totalQuantity, $lineItemsJson, $deadline, $status, $edit_id]);
                }
                
                // Re-assign vendors
                $pdo->exec("DELETE FROM rfq_vendors WHERE rfq_id = " . (int)$edit_id);
                $rfq_id = $edit_id;
            } else {
                // Insert RFQ
                $stmt = $pdo->prepare("INSERT INTO rfqs (title, category, description, quantity, line_items, deadline, status, attachment, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $category, $description, $totalQuantity, $lineItemsJson, $deadline, $status, $attachmentPath, $_SESSION['user_id']]);
                $rfq_id = $pdo->lastInsertId();
            }

            // Insert Vendor Assignments if specific vendors were selected
            if (!empty($assigned_vendors) && is_array($assigned_vendors)) {
                $stmtAssignment = $pdo->prepare("INSERT INTO rfq_vendors (rfq_id, vendor_id) VALUES (?, ?)");
                foreach ($assigned_vendors as $v_id) {
                    $stmtAssignment->execute([$rfq_id, $v_id]);
                }
            }
            
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            die("Failed to process RFQ: " . $e->getMessage());
        }
    }
}

header("Location: rfqs.php");
exit;
?>
