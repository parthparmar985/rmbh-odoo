<?php
require_once 'config.php';
require_once 'auth.php';
require_once 'mailer.php';

requireRole(['ADMIN', 'OFFICER']);

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $invoice_id = $_POST['invoice_id'] ?? null;
    
    if (!$invoice_id) {
        echo json_encode(['success' => false, 'error' => 'Invoice ID is required.']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT i.invoice_number, i.amount, u.name as vendor_contact, u.email as vendor_email, vp.company_name
        FROM invoices i
        JOIN purchase_orders p ON i.po_id = p.id
        JOIN quotations q ON p.quotation_id = q.id
        JOIN vendor_profiles vp ON q.vendor_id = vp.id
        JOIN users u ON vp.user_id = u.id
        WHERE i.id = ?
    ");
    $stmt->execute([$invoice_id]);
    $inv = $stmt->fetch();

    if ($inv) {
        try {
            $mail = getMailer();
            $mail->addAddress($inv['vendor_email'], $inv['vendor_contact']);
            
            // Attach PDF if uploaded
            if (isset($_FILES['pdf']) && $_FILES['pdf']['error'] === UPLOAD_ERR_OK) {
                $mail->addAttachment($_FILES['pdf']['tmp_name'], $inv['invoice_number'] . '.pdf');
            }
            
            $mail->isHTML(true);
            $mail->Subject = "Official Invoice " . $inv['invoice_number'] . " - VendorBridge ERP";
            
            $mail->Body = "
            <html>
            <head>
              <title>Invoice {$inv['invoice_number']}</title>
            </head>
            <body style='font-family: Arial, sans-serif; color: #333; line-height: 1.6; background-color: #f4f5f7; padding: 20px;'>
              <div style='max-width: 600px; margin: 0 auto; background-color: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.05); border: 1px solid #e2e8f0;'>
                <!-- Header -->
                <div style='background: linear-gradient(135deg, #4f46e5 0%, #7c3aed 100%); color: white; padding: 30px 20px; text-align: center;'>
                  <h1 style='margin: 0; font-size: 24px; font-weight: bold; letter-spacing: 0.5px;'>VendorBridge ERP</h1>
                  <p style='margin: 5px 0 0; font-size: 14px; opacity: 0.9;'>Official Invoice Delivery</p>
                </div>
                
                <!-- Content -->
                <div style='padding: 30px 25px;'>
                  <h2 style='color: #1e293b; font-size: 20px; margin-top: 0; font-weight: bold;'>Hello {$inv['vendor_contact']},</h2>
                  <p style='color: #475569; font-size: 15px;'>We have generated the official invoice for <strong>{$inv['company_name']}</strong>. Please find the PDF invoice attached to this email for your records.</p>
                  
                  <div style='background-color: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 8px; padding: 20px; margin: 25px 0;'>
                    <table style='width: 100%; border-collapse: collapse;'>
                      <tr>
                        <td style='color: #64748b; font-size: 14px; padding-bottom: 8px; font-weight: 600;'>Invoice Number</td>
                        <td style='text-align: right; color: #1e293b; font-size: 14px; font-weight: bold; padding-bottom: 8px;'>{$inv['invoice_number']}</td>
                      </tr>
                      <tr style='border-top: 1px solid #e2e8f0;'>
                        <td style='color: #64748b; font-size: 14px; padding-top: 8px; font-weight: 600;'>Total Amount</td>
                        <td style='text-align: right; color: #4f46e5; font-size: 18px; font-weight: 900; padding-top: 8px;'>₹" . number_format($inv['amount'], 2) . "</td>
                      </tr>
                    </table>
                  </div>
                  
                  <p style='color: #475569; font-size: 15px;'>You can also log in to your VendorBridge dashboard to view, download, or print this invoice and track its payment status.</p>
                  
                  <div style='margin-top: 30px; text-align: center;'>
                    <a href='http://" . $_SERVER['HTTP_HOST'] . "/project/invoices.php?id={$invoice_id}' style='background-color: #4f46e5; color: white; padding: 12px 24px; text-decoration: none; border-radius: 8px; font-weight: bold; display: inline-block; font-size: 14px; transition: background-color 0.2s;'>View Invoice Dashboard</a>
                  </div>
                </div>
                
                <!-- Footer -->
                <div style='background-color: #f8fafc; padding: 20px; text-align: center; border-top: 1px solid #e2e8f0; font-size: 12px; color: #94a3b8;'>
                  <p style='margin: 0;'>This is a system-generated email from VendorBridge ERP. Please do not reply to this email.</p>
                  <p style='margin: 5px 0 0;'>For support, please contact <a href='mailto:support@vendorbridge.com' style='color: #4f46e5; text-decoration: none;'>support@vendorbridge.com</a></p>
                </div>
              </div>
            </body>
            </html>
            ";
            
            $mail->send();
            echo json_encode(['success' => true]);
        } catch (\Exception $e) {
            error_log("Invoice Email Failed: " . $mail->ErrorInfo);
            echo json_encode(['success' => false, 'error' => $mail->ErrorInfo]);
        }
        exit;
    } else {
        echo json_encode(['success' => false, 'error' => 'Invoice not found.']);
        exit;
    }
}

echo json_encode(['success' => false, 'error' => 'Invalid request method.']);
exit;
?>
