<?php
require __DIR__ . '/../app/Controllers/DashboardController.php';
require __DIR__ . '/../app/Controllers/OrderController.php';
require __DIR__ . '/../app/Controllers/ClientController.php';

$route = $_GET['page'] ?? 'dashboard';
if ($route === 'orders') { (new App\Controllers\OrderController)->index(); }
elseif ($route === 'clients') { (new App\Controllers\ClientController)->index(); }
else { (new App\Controllers\DashboardController)->index(); }
