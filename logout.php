<?php
require_once __DIR__ . "/config/database.php";

session_unset();
session_destroy();

session_start();
$_SESSION["flash_message"] = "You have been logged out.";
header("Location: /Izuba_hotel/index.php");
exit;
