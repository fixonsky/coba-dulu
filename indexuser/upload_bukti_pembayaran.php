<?php
session_name('penyewa_session');
session_start();

$response = ['success' => false];

if (isset($_FILES['file'])) {
    $targetDir = "bukti_pembayaran/";
    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }
    
    $fileName = uniqid() . '_' . basename($_FILES['file']['name']);
    $targetFilePath = $targetDir . $fileName;
    $fileType = strtolower(pathinfo($targetFilePath, PATHINFO_EXTENSION));
    
    // Allow certain file formats
    $allowTypes = array('jpg', 'png', 'jpeg', 'pdf');
    if (in_array($fileType, $allowTypes)) {
        if (move_uploaded_file($_FILES['file']['tmp_name'], $targetFilePath)) {
            $response = [
                'success' => true,
                'fileName' => $fileName,
                'filePath' => $targetFilePath,
                'fileType' => $_FILES['file']['type']
            ];
        }
    } else {
        $response['message'] = 'Only JPG, JPEG, PNG, PDF files are allowed.';
    }
}

header('Content-Type: application/json');
echo json_encode($response);
?>