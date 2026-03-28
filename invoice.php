<?php
declare(strict_types=1);

require_once __DIR__ . "/config/database.php";

if (!isset($_SESSION["user_id"])) {
    $_SESSION["flash_error"] = "Please login to download invoices.";
    header("Location: /Izuba_hotel/login.php");
    exit;
}

$bookingId = isset($_GET["booking_id"]) ? (int) $_GET["booking_id"] : 0;
if ($bookingId <= 0) {
    $_SESSION["flash_error"] = "Invalid booking.";
    header("Location: /Izuba_hotel/my_bookings.php");
    exit;
}

$isAdmin = ($_SESSION["role"] ?? "") === "admin";

if ($isAdmin) {
    $stmt = $pdo->prepare(
        "SELECT b.*, u.full_name, u.email, r.room_number, r.room_type, r.price_per_night
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN rooms r ON b.room_id = r.id
         WHERE b.id = ?"
    );
    $stmt->execute([$bookingId]);
} else {
    $stmt = $pdo->prepare(
        "SELECT b.*, u.full_name, u.email, r.room_number, r.room_type, r.price_per_night
         FROM bookings b
         JOIN users u ON b.user_id = u.id
         JOIN rooms r ON b.room_id = r.id
         WHERE b.id = ? AND b.user_id = ?"
    );
    $stmt->execute([$bookingId, (int) $_SESSION["user_id"]]);
}

$booking = $stmt->fetch();
if (!$booking) {
    $_SESSION["flash_error"] = "Booking not found.";
    header("Location: /Izuba_hotel/my_bookings.php");
    exit;
}

function pdfEscape(string $s): string
{
    return str_replace(["\\", "(", ")"], ["\\\\", "\\(", "\\)"], $s);
}

function buildSimplePdf(array $lines, string $title = "Invoice"): string
{
    $yStart = 760;
    $leading = 16;

    $content = "BT\n/F1 12 Tf\n";
    $content .= "1 0 0 1 50 {$yStart} Tm\n";

    $i = 0;
    foreach ($lines as $line) {
        if ($i > 0) {
            $content .= "0 -{$leading} Td\n";
        }
        $content .= "(" . pdfEscape((string) $line) . ") Tj\n";
        $i++;
    }
    $content .= "ET\n";

    $objects = [];

    $objects[] = "<< /Type /Catalog /Pages 2 0 R >>";
    $objects[] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
    $objects[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>";
    $objects[] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";
    $objects[] = "<< /Length " . strlen($content) . " >>\nstream\n{$content}endstream";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];

    for ($n = 0; $n < count($objects); $n++) {
        $offsets[] = strlen($pdf);
        $objNum = $n + 1;
        $pdf .= "{$objNum} 0 obj\n{$objects[$n]}\nendobj\n";
    }

    $xrefOffset = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i < count($offsets); $i++) {
        $pdf .= str_pad((string) $offsets[$i], 10, "0", STR_PAD_LEFT) . " 00000 n \n";
    }
    $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\n";
    $pdf .= "startxref\n{$xrefOffset}\n%%EOF";

    return $pdf;
}

$checkIn = (string) $booking["check_in"];
$checkOut = (string) $booking["check_out"];
$nights = max(1, (int) ((strtotime($checkOut) - strtotime($checkIn)) / 86400));
$rate = (float) $booking["price_per_night"];
$total = (float) $booking["total_price"];

$lines = [
    "Izuba Hotel - Booking Invoice",
    "Invoice #: INV-" . str_pad((string) $bookingId, 6, "0", STR_PAD_LEFT),
    "Date: " . date("Y-m-d H:i"),
    "----------------------------------------",
    "Guest: " . (string) $booking["full_name"],
    "Email: " . (string) $booking["email"],
    "Room: " . (string) $booking["room_type"] . " (Room " . (string) $booking["room_number"] . ")",
    "Check-in: " . $checkIn,
    "Check-out: " . $checkOut,
    "Nights: " . (string) $nights,
    "Rate: $" . number_format($rate, 2) . " / night",
    "Total: $" . number_format($total, 2),
    "Status: " . ucfirst((string) $booking["booking_status"]),
    "----------------------------------------",
    "Thank you for choosing Izuba Hotel.",
];

$pdf = buildSimplePdf($lines, "Invoice");
$filename = "IzubaHotel_Invoice_" . $bookingId . ".pdf";

header("Content-Type: application/pdf");
header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
header("Content-Length: " . strlen($pdf));
echo $pdf;
exit;
