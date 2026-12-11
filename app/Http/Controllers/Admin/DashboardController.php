<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(): View
    {
        $today = now()->startOfDay();

        return view('admin.dashboard', [
            'stats' => [
                'revenue_today' => Order::where('payment_status', PaymentStatus::Paid)->where('paid_at', '>=', $today)->sum('total'),
                'orders_today' => Order::where('created_at', '>=', $today)->count(),
                'pending_orders' => Order::where('status', OrderStatus::Pending)->count(),
                'customers' => User::count(),
                'products' => Product::count(),
                'low_stock' => ProductVariant::where('is_active', true)->where('stock', '<=', Setting::get('low_stock_threshold', 5))->count(),
            ],
        ]);
    }
}
