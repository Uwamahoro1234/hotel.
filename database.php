<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$dbName = "hotel_reservation_system";
$user = "root";
$pass = "";
$charset = "utf8mb4";

try {
    $rootPdo = new PDO("mysql:host={$host};charset={$charset}", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET {$charset} COLLATE utf8mb4_unicode_ci");

    $pdo = new PDO(
        "mysql:host={$host};dbname={$dbName};charset={$charset}",
        $user,
        $pass,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

function initializeDatabase(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(100) NOT NULL,
            email VARCHAR(120) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role ENUM('guest','staff','admin') NOT NULL DEFAULT 'guest',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    // In case the table already exists from an older version (guest/admin only)
    try {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('guest','staff','admin') NOT NULL DEFAULT 'guest'");
    } catch (Throwable $e) {
        // ignore if not supported or already correct
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS rooms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            room_number VARCHAR(20) NOT NULL UNIQUE,
            room_type VARCHAR(100) NOT NULL,
            description TEXT NULL,
            price_per_night DECIMAL(10,2) NOT NULL,
            status ENUM('available','occupied','maintenance') NOT NULL DEFAULT 'available',
            image VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    try {
        $pdo->exec("ALTER TABLE rooms MODIFY status ENUM('available','occupied','maintenance') NOT NULL DEFAULT 'available'");
    } catch (Throwable $e) {
        // ignore if already in desired shape
    }

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bookings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            room_id INT NOT NULL,
            check_in DATE NOT NULL,
            check_out DATE NOT NULL,
            total_price DECIMAL(10,2) NOT NULL,
            booking_status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_bookings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            CONSTRAINT fk_bookings_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL UNIQUE,
            phone VARCHAR(40) NULL,
            address VARCHAR(255) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            CONSTRAINT fk_clients_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $adminEmail = "admin@izubahotel.com";
    $stmtAdmin = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmtAdmin->execute([$adminEmail]);

    if (!$stmtAdmin->fetch()) {
        $passwordHash = password_hash("admin123", PASSWORD_DEFAULT);
        $insertAdmin = $pdo->prepare(
            "INSERT INTO users (full_name, email, password, role) VALUES (?, ?, ?, 'admin')"
        );
        $insertAdmin->execute(["System Admin", $adminEmail, $passwordHash]);
    }

    $roomCount = (int) $pdo->query("SELECT COUNT(*) FROM rooms")->fetchColumn();
    if ($roomCount === 0) {
        $seedRooms = [
            ["101", "Standard", "Cozy standard room with garden view.", 55.00],
            ["102", "Deluxe", "Spacious deluxe room with balcony.", 85.00],
            ["201", "Suite", "Luxury suite with living area and premium amenities.", 140.00],
            ["202", "Family", "Comfortable family room for up to 4 guests.", 110.00],
        ];

        $insertRoom = $pdo->prepare(
            "INSERT INTO rooms (room_number, room_type, description, price_per_night, status, image)
             VALUES (?, ?, ?, ?, 'available', NULL)"
        );

        foreach ($seedRooms as $room) {
            $insertRoom->execute($room);
        }
    }

    // Ensure every guest user has a client profile row.
    $guestIds = $pdo->query(
        "SELECT u.id
         FROM users u
         LEFT JOIN clients c ON c.user_id = u.id
         WHERE u.role = 'guest' AND c.id IS NULL"
    )->fetchAll();
    if (!empty($guestIds)) {
        $insertClient = $pdo->prepare("INSERT INTO clients (user_id) VALUES (?)");
        foreach ($guestIds as $row) {
            $insertClient->execute([(int) $row["id"]]);
        }
    }
}

initializeDatabase($pdo);
