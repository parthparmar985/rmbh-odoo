<?php
// config.php
$host = 'localhost';
$dbname = 'vendorbridge';
$username = 'root';
$password = ''; // Default XAMPP password is empty

try {
    // 1. First connect without dbname to create the database if it doesn't exist
    $pdo = new PDO("mysql:host=$host;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbname`");
    $pdo->exec("USE `$dbname`");

    // Set default fetch mode to associative array
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // 2. Automatically create all necessary tables for the Hackathon project (Zero-Config Setup)
    $sql = "
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role ENUM('ADMIN', 'OFFICER', 'APPROVER', 'VENDOR') DEFAULT 'VENDOR',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS vendor_profiles (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            company_name VARCHAR(255) NOT NULL,
            gst_details VARCHAR(100),
            category VARCHAR(100),
            contact_phone VARCHAR(50),
            status ENUM('PENDING', 'APPROVED', 'REJECTED') DEFAULT 'PENDING',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS rfqs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            quantity INT NOT NULL,
            deadline DATETIME NOT NULL,
            status ENUM('OPEN', 'CLOSED', 'AWARDED') DEFAULT 'OPEN',
            attachment VARCHAR(255) NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS rfq_vendors (
            rfq_id INT NOT NULL,
            vendor_id INT NOT NULL,
            PRIMARY KEY (rfq_id, vendor_id),
            FOREIGN KEY (rfq_id) REFERENCES rfqs(id) ON DELETE CASCADE,
            FOREIGN KEY (vendor_id) REFERENCES vendor_profiles(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS quotations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            rfq_id INT NOT NULL,
            vendor_id INT NOT NULL,
            price DECIMAL(10,2) NOT NULL,
            delivery_timeline VARCHAR(255) NOT NULL,
            notes TEXT,
            status ENUM('PENDING', 'APPROVED', 'REJECTED') DEFAULT 'PENDING',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (rfq_id) REFERENCES rfqs(id) ON DELETE CASCADE,
            FOREIGN KEY (vendor_id) REFERENCES vendor_profiles(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS approvals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            target_type ENUM('RFQ', 'QUOTATION') NOT NULL,
            target_id INT NOT NULL,
            approver_id INT NOT NULL,
            status ENUM('PENDING', 'APPROVED', 'REJECTED') DEFAULT 'PENDING',
            remarks TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (approver_id) REFERENCES users(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS purchase_orders (
            id INT AUTO_INCREMENT PRIMARY KEY,
            po_number VARCHAR(100) NOT NULL UNIQUE,
            quotation_id INT NOT NULL UNIQUE,
            total DECIMAL(12,2) NOT NULL,
            tax DECIMAL(10,2) NOT NULL,
            status ENUM('ISSUED', 'COMPLETED', 'CANCELLED') DEFAULT 'ISSUED',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (quotation_id) REFERENCES quotations(id) ON DELETE CASCADE
        );

        CREATE TABLE IF NOT EXISTS invoices (
            id INT AUTO_INCREMENT PRIMARY KEY,
            invoice_number VARCHAR(100) NOT NULL UNIQUE,
            po_id INT NOT NULL UNIQUE,
            amount DECIMAL(12,2) NOT NULL,
            status ENUM('PENDING', 'PAID', 'CANCELLED') DEFAULT 'PENDING',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (po_id) REFERENCES purchase_orders(id) ON DELETE CASCADE
        );
    ";
    
    
    // Execute table creation
    $pdo->exec($sql);

    // Safely attempt to add columns if the database already existed before this update
    try { $pdo->exec("ALTER TABLE rfqs ADD COLUMN attachment VARCHAR(255) NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(50) NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN country VARCHAR(100) NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN additional_info TEXT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL"); } catch (PDOException $e) {}
    
    // OTP System Additions
    // OTP System Additions
    try { $pdo->exec("ALTER TABLE users ADD is_verified TINYINT(1) DEFAULT 0"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD otp_code VARCHAR(10) DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE users ADD otp_expires_at DATETIME DEFAULT NULL"); } catch (PDOException $e) {}
    
    // RFQ Updates
    try { $pdo->exec("ALTER TABLE rfqs ADD category VARCHAR(100) DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE rfqs ADD line_items JSON DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE rfqs MODIFY COLUMN status ENUM('OPEN', 'CLOSED', 'AWARDED', 'DRAFT') DEFAULT 'OPEN'"); } catch (PDOException $e) {}
    
    // Quotations Updates
    try { $pdo->exec("ALTER TABLE quotations ADD line_items JSON DEFAULT NULL"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE quotations ADD tax_percentage DECIMAL(5,2) DEFAULT 0"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE quotations ADD subtotal DECIMAL(12,2) DEFAULT 0"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE quotations ADD grand_total DECIMAL(12,2) DEFAULT 0"); } catch (PDOException $e) {}
    try { $pdo->exec("ALTER TABLE quotations MODIFY COLUMN status ENUM('DRAFT', 'PENDING', 'APPROVED', 'REJECTED') DEFAULT 'PENDING'"); } catch (PDOException $e) {}


    // 3. Automatically insert a default admin user if one doesn't exist
    $adminEmail = 'admin@vendorbridge.com';
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$adminEmail]);
    
    if (!$stmt->fetch()) {
        $adminPassword = password_hash('admin123', PASSWORD_DEFAULT);
        $insertAdmin = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES ('System Admin', ?, ?, 'ADMIN')");
        $insertAdmin->execute([$adminEmail, $adminPassword]);
    }

} catch (PDOException $e) {
    die("Database Initialization Error: " . $e->getMessage() . "<br>Make sure your XAMPP MySQL server is running.");
}
