<?php

function checkUserBlacklist($userId) {
    if (!$userId) return false;
    
    try {
        $host = "localhost";
        $user = "root"; 
        $password = "password123";
        $database = "daftar_akun";
        $conn = new mysqli($host, $user, $password, $database);
        
        if ($conn->connect_error) {
            return false;
        }
        
        $query = "SELECT status FROM akun_toko WHERE id = ?";
        $stmt = $conn->prepare($query);
        
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result && $result->num_rows > 0) {
                $userData = $result->fetch_assoc();
                $isBlacklisted = ($userData['status'] === 'Blacklist');
                
                $stmt->close();
                $conn->close();
                
                return $isBlacklisted;
            }
            $stmt->close();
        }
        $conn->close();
        
    } catch (Exception $e) {
        error_log("Error checking blacklist: " . $e->getMessage());
    }
    
    return false;
}

function redirectIfBlacklisted($userId) {
    if (checkUserBlacklist($userId)) {
        session_unset();
        session_destroy();
        
        echo "<script>
            alert('Akun Anda telah diblokir oleh admin. Silakan hubungi customer service untuk informasi lebih lanjut.');
            window.location.href = '../login.php?blocked=1';
        </script>";
        exit();
    }
}
?>