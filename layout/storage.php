<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('APP_STORAGE_DIR', __DIR__ . '/../storage');
if (!is_dir(APP_STORAGE_DIR)) {
    @mkdir(APP_STORAGE_DIR, 0777, true);
}

function pdfconvert_history_file(): string {
    return APP_STORAGE_DIR . '/conversions.json';
}

function pdfconvert_messages_file(): string {
    return APP_STORAGE_DIR . '/messages.json';
}

function pdfconvert_add_history(string $fileName, string $toolName, string $downloadUrl = '#'): void {
    if (empty($_SESSION['user_email'])) {
        return;
    }
    $file = pdfconvert_history_file();
    $items = [];
    if (file_exists($file)) {
        $decoded = json_decode(file_get_contents($file), true);
        if (is_array($decoded)) {
            $items = $decoded;
        }
    }
    array_unshift($items, [
        'id' => uniqid('conv_', true),
        'file_name' => $fileName,
        'tool' => $toolName,
        'date' => date('M j, Y'),
        'download_url' => $downloadUrl,
        'user_email' => $_SESSION['user_email'] ?? 'guest@pdfconvert.com',
    ]);
    $items = array_slice($items, 0, 50);
    @file_put_contents($file, json_encode($items, JSON_PRETTY_PRINT));
}

function pdfconvert_get_history(?string $userEmail = null): array {
    $file = pdfconvert_history_file();
    if (!file_exists($file)) {
        return [];
    }
    $decoded = json_decode(file_get_contents($file), true);
    if (!is_array($decoded)) {
        return [];
    }
    if ($userEmail !== null) {
        $target = strtolower(trim($userEmail));
        return array_values(array_filter($decoded, function ($item) use ($target) {
            return strtolower(trim($item['user_email'] ?? '')) === $target;
        }));
    }
    return $decoded;
}

function pdfconvert_clear_history(?string $userEmail = null): void {
    $file = pdfconvert_history_file();
    if ($userEmail === null) {
        @file_put_contents($file, json_encode([], JSON_PRETTY_PRINT));
        return;
    }
    $decoded = file_exists($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
    $target = strtolower(trim($userEmail));
    $remaining = array_values(array_filter($decoded, function ($item) use ($target) {
        return strtolower(trim($item['user_email'] ?? '')) !== $target;
    }));
    @file_put_contents($file, json_encode($remaining, JSON_PRETTY_PRINT));
}

function pdfconvert_save_message(string $name, string $email, string $message): bool {
    $file = pdfconvert_messages_file();
    $items = [];
    if (file_exists($file)) {
        $decoded = json_decode(file_get_contents($file), true);
        if (is_array($decoded)) {
            $items = $decoded;
        }
    }
    array_unshift($items, [
        'id' => uniqid('msg_', true),
        'name' => $name,
        'email' => $email,
        'message' => $message,
        'created_at' => date('Y-m-d H:i:s'),
    ]);
    return @file_put_contents($file, json_encode($items, JSON_PRETTY_PRINT)) !== false;
}

function pdfconvert_users_file(): string {
    return APP_STORAGE_DIR . '/users.json';
}

function pdfconvert_register_user(string $name, string $email, string $password): array {
    global $conn;
    $emailLower = strtolower(trim($email));
    $hash = password_hash($password, PASSWORD_DEFAULT);

    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_errno) {
        $stmt = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $emailLower);
            $stmt->execute();
            $stmt->store_result();
            if ($stmt->num_rows > 0) {
                $stmt->close();
                return ['ok' => false, 'field' => 'email', 'error' => 'This email is already registered.'];
            }
            $stmt->close();
            $ins = $conn->prepare("INSERT INTO users (name, email, password) VALUES (?, ?, ?)");
            if ($ins) {
                $ins->bind_param("sss", $name, $emailLower, $hash);
                $ins->execute();
                $ins->close();
                return ['ok' => true];
            }
        }
    }

    $file = pdfconvert_users_file();
    $users = file_exists($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
    foreach ($users as $u) {
        if (strtolower($u['email']) === $emailLower) {
            return ['ok' => false, 'field' => 'email', 'error' => 'This email is already registered.'];
        }
    }
    $users[] = [
        'id' => uniqid('usr_', true),
        'name' => trim($name),
        'email' => $emailLower,
        'password' => $hash,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    @file_put_contents($file, json_encode($users, JSON_PRETTY_PRINT));
    return ['ok' => true];
}

function pdfconvert_authenticate_user(string $email, string $password): array {
    global $conn;
    $emailLower = strtolower(trim($email));

    if (isset($conn) && $conn instanceof mysqli && !$conn->connect_errno) {
        $stmt = $conn->prepare("SELECT name, email, password FROM users WHERE email = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("s", $emailLower);
            $stmt->execute();
            $res = $stmt->get_result();
            $row = $res ? $res->fetch_assoc() : null;
            $stmt->close();
            if (!$row) {
                return ['ok' => false, 'field' => 'email', 'error' => 'No account found with this email.'];
            }
            if (!password_verify($password, $row['password'])) {
                return ['ok' => false, 'field' => 'password', 'error' => 'Incorrect password. Please try again.'];
            }
            return ['ok' => true, 'user' => $row];
        }
    }

    $file = pdfconvert_users_file();
    $users = file_exists($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
    foreach ($users as $u) {
        if (strtolower($u['email']) === $emailLower) {
            if (password_verify($password, $u['password'])) {
                return ['ok' => true, 'user' => $u];
            }
            return ['ok' => false, 'field' => 'password', 'error' => 'Incorrect password. Please try again.'];
        }
    }
    return ['ok' => false, 'field' => 'email', 'error' => 'No account found with this email.'];
}
?>

