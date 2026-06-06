<?php
// mailer.php
require 'PHPMailer-master/src/Exception.php';
require 'PHPMailer-master/src/PHPMailer.php';
require 'PHPMailer-master/src/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function getMailer() {
    $mail = new PHPMailer(true);
    
    // Server settings
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = 'parthu982005@gmail.com';
    $mail->Password   = 'pjiz pxek nirw yqqr';
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;
    
    // Default sender
    $mail->setFrom('parthu982005@gmail.com', 'VendorBridge Security');
    
    return $mail;
}

function sendOTP($email, $name, $otp, $context = 'registration') {
    try {
        $mail = getMailer();
        $mail->addAddress($email, $name);
        
        $mail->isHTML(true);
        
        if ($context === 'reset') {
            $mail->Subject = 'Password Reset OTP - VendorBridge ERP';
            $title = 'Password Reset Request';
            $bodyText = 'We received a request to reset your password. Use the OTP below to proceed.';
        } else {
            $mail->Subject = 'Verify Your Email - VendorBridge ERP';
            $title = 'Email Verification';
            $bodyText = 'Welcome to VendorBridge! Please verify your email address using the secure OTP below.';
        }
        
        $mail->Body = "
        <html>
        <head><title>{$title}</title></head>
        <body style='font-family: Arial, sans-serif; color: #333;'>
            <h2>Hello " . htmlspecialchars($name) . ",</h2>
            <p>{$bodyText}</p>
            <div style='background-color: #f8fafc; padding: 20px; border-radius: 8px; border: 1px solid #e2e8f0; text-align: center; margin: 20px 0;'>
                <h1 style='color: #4f46e5; letter-spacing: 5px; margin: 0; font-size: 36px;'>{$otp}</h1>
            </div>
            <p style='color: #64748b; font-size: 13px;'>This OTP is valid for 15 minutes. Please do not share it with anyone.</p>
            <br>
            <p>Best Regards,<br>VendorBridge Security Team</p>
        </body>
        </html>
        ";
        
        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log("Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}
