<?php
// test_email_simple.php
session_start();
require_once 'config/constants.php';

echo "<h2>Testing Email Configuration</h2>";
echo "<pre>";

// Test constants
echo "=== KONFIGURASI EMAIL ===\n";
echo "SMTP_HOST: " . SMTP_HOST . "\n";
echo "SMTP_PORT: " . SMTP_PORT . "\n";
echo "SMTP_USERNAME: " . SMTP_USERNAME . "\n";
echo "SMTP_FROM_EMAIL: " . SMTP_FROM_EMAIL . "\n";
echo "EMAIL_ENABLED: " . (EMAIL_ENABLED ? 'YES' : 'NO') . "\n";
echo "EMAIL_TEST_MODE: " . (EMAIL_TEST_MODE ? 'YES' : 'NO') . "\n";

// Test PHPMailer
echo "\n=== TEST PHPMailer ===\n";
try {
    require_once 'vendor/autoload.php';
    
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    
    $mail->isSMTP();
    $mail->Host = SMTP_HOST;
    $mail->SMTPAuth = true;
    $mail->Username = SMTP_USERNAME;
    $mail->Password = SMTP_PASSWORD;
    $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = SMTP_PORT;
    $mail->SMTPDebug = 2; // Enable verbose debug output
    
    $mail->setFrom(SMTP_FROM_EMAIL, SMTP_FROM_NAME);
    $mail->addAddress('if24.maylani@mhs.ubpkarawang.ac.id');
    
    $mail->isHTML(true);
    $mail->Subject = 'Test Email dari Sistem';
    $mail->Body = '<h1>Test Email Berhasil!</h1>';
    
    ob_start();
    $result = $mail->send();
    $debugOutput = ob_get_clean();
    
    echo "Hasil: " . ($result ? "SUCCESS" : "FAILED") . "\n";
    echo "Debug Output:\n" . $debugOutput . "\n";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "\n=== END TEST ===\n";
echo "</pre>";
?>