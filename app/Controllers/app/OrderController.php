<?php
namespace App\Controllers;

use App\Models\Order;

class OrderController
{
    public function index()
    {
        $orders = Order::all();
        require __DIR__ . '/../Views/orders.php';
    }

    public function create()
    {
        require __DIR__ . '/../Views/order_create.php';
    }

    public function store()
    {
        $data = [
            'client_id' => $_POST['client_id'],
            'service' => $_POST['service'],
            'prix' => $_POST['prix'],
            'statut' => 'en_cours'
        ];
        Order::create($data);
        header('Location: /orders');
    }
}
