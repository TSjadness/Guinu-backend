<?php

namespace App\Enums;

enum PermissionModule: string
{
    case Dashboard = 'dashboard';
    case Products = 'products';
    case Categories = 'categories';
    case Collections = 'collections';
    case Inventory = 'inventory';
    case Orders = 'orders';
    case Returns = 'returns';
    case Customers = 'customers';
    case Wholesale = 'wholesale';
    case Finance = 'finance';
    case Coupons = 'coupons';
    case Shipping = 'shipping';
    case SizeTables = 'sizeTables';
    case Invoices = 'invoices';
    case Banners = 'banners';
    case Reviews = 'reviews';
    case Seo = 'seo';
    case Users = 'users';
    case Audit = 'audit';
    case Settings = 'settings';
}
