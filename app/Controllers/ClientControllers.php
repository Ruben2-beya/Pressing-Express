<?php
namespace App\Controllers;
use App\Models\Client;
class ClientController {
    public function index() { $clients = Client::all(); require __DIR__ . '/../Views/clients.php'; }
    public function store() { Client::create($_POST); header('Location: /clients'); }
}
