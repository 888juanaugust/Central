<?php

use App\Client\Modules\AuthorizationModule;
use App\Client\Modules\BooksModule;
use App\Client\Modules\ClaimsModule;
use App\Client\Modules\CollectionsModule;
use App\Client\Modules\CompaniesModule;
use App\Client\Modules\CustomersModule;
use App\Client\Modules\OpsModule;
use App\Client\Modules\OrdersModule;
use App\Client\Modules\PointsModule;
use App\Client\Modules\PortalModule;
use App\Client\Modules\PriceListModule;
use App\Client\Modules\SalespeopleModule;
use App\Client\Modules\SiteModule;
use App\Client\Modules\WarehouseModule;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\MenuKey;

/*
|--------------------------------------------------------------------------
| Central's own layer
|--------------------------------------------------------------------------
|
| Central runs on the August ERP base. Everything that is Central's own —
| its modules, screens, models, migrations, strings — lives under app/Client
| and is registered here, so the base stays readable as the base
| (see CLAUDE.md, "Architecture").
|
*/

return [

    // Central's modules, each a class implementing App\Modules\Module.
    // They register after the standard modules of config/modules.php.
    'modules' => [
        OrdersModule::class,
        PriceListModule::class,
        AuthorizationModule::class, // before Customers: a held-back customer type copies no terms
        CustomersModule::class,
        ClaimsModule::class,
        CollectionsModule::class,
        PointsModule::class,
        WarehouseModule::class,
        PortalModule::class,
        SiteModule::class,
        OpsModule::class,
        BooksModule::class,
        SalespeopleModule::class,
        CompaniesModule::class,
    ],

    // Central's own screen keys: string-backed enums implementing
    // App\Domain\Access\ScreenKey, values starting "client__". Rights, menus and
    // the standard's pages pick them up with the base's MenuKey.
    'screens' => [
        CentralScreen::class,
    ],

    // Optional modules Central starts with, by module key, when erp:install
    // is not told --enable or --disable. Sales extras (check-ins, commissions,
    // targets) are part of the credit-sales operation; payroll is Keuangan's
    // (employees, the monthly pay, the Art. 21 forms); departments and
    // projects are not used.
    'features' => [
        'sales-extras' => true,
        'payroll' => true,
        'departments' => false,
        'projects' => false,
    ],

    // The names people see. Staff work in "Central": the panel, its tabs and the mail it sends
    // them. Customers see the trading name everywhere they look: the public site, the buyer
    // portal and the mail sent to them. The customer name is the public site's short name, so
    // the Owner can change it on the Website screen; this is its default.
    'names' => [
        'staff' => env('STAFF_NAME', 'Central'),
        'customer' => env('CUSTOMER_NAME', 'Javaindo'),
    ],

    // Who may sign in to the staff panel. With a mail domain set (STAFF_EMAIL_DOMAIN, e.g.
    // javaindo.org), only an address on it can hold an active login; the Portal and System
    // service accounts are exempt. Empty: no rule.
    'staff' => [
        'email_domain' => env('STAFF_EMAIL_DOMAIN', ''),
    ],

    // The home. Shortcuts: up to ten screens per role (its CentralGroups key), in order, cut to
    // what the user may open. A user of several roles gets the first list in this order.
    'shell' => [
        'shortcuts' => [
            'administrator' => [
                CentralScreen::OrderApprovals->value,
                CentralScreen::Authorizations->value,
                MenuKey::SalesOrders->value,
                MenuKey::SalesInvoices->value,
                MenuKey::SalesReceipts->value,
                CentralScreen::Collections->value,
                MenuKey::Customers->value,
                MenuKey::ItemsAndServices->value,
                MenuKey::StockByWarehouse->value,
                MenuKey::ReportCatalogue->value,
            ],
            'finance' => [
                MenuKey::SalesReceipts->value,
                MenuKey::SalesInvoices->value,
                CentralScreen::Collections->value,
                CentralScreen::SettlementClaims->value,
                CentralScreen::ExpenseClaims->value,
                MenuKey::PurchaseInvoices->value,
                MenuKey::PurchasePayments->value,
                MenuKey::BankReconciliation->value,
                MenuKey::JournalVouchers->value,
                MenuKey::ReportCatalogue->value,
            ],
            'purchasing' => [
                MenuKey::PurchaseOrders->value,
                MenuKey::GoodsReceipts->value,
                MenuKey::PurchaseReturns->value,
                MenuKey::Vendors->value,
                MenuKey::ItemsAndServices->value,
                MenuKey::StockByWarehouse->value,
                CentralScreen::PriceList->value,
                CentralScreen::ReturnClaims->value,
                MenuKey::StockOpnameOrders->value,
                MenuKey::ItemTransfers->value,
            ],
            'warehouse' => [
                CentralScreen::Fulfilment->value,
                MenuKey::DeliveryOrders->value,
                MenuKey::StockByWarehouse->value,
            ],
            'manager' => [
                CentralScreen::SalesReport->value,
                CentralScreen::MySales->value,
                MenuKey::SalesTargets->value,
                MenuKey::SalesmanCommissions->value,
                MenuKey::Customers->value,
                MenuKey::SalesOrders->value,
                MenuKey::SalesInvoices->value,
                CentralScreen::Collections->value,
                MenuKey::CheckIns->value,
                MenuKey::StockByWarehouse->value,
            ],
            'marketing' => [
                CentralScreen::OrderApprovals->value,
                CentralScreen::DeliveryWatch->value,
                MenuKey::SalesOrders->value,
                MenuKey::SalesInvoices->value,
                MenuKey::InvoiceExchanges->value,
                CentralScreen::SettlementClaims->value,
                CentralScreen::Collections->value,
                MenuKey::Customers->value,
                CentralScreen::MySales->value,
            ],
            'sales' => [
                MenuKey::CheckIns->value,
                MenuKey::SalesOrders->value,
                MenuKey::Customers->value,
                CentralScreen::SettlementClaims->value,
                CentralScreen::ReturnClaims->value,
                CentralScreen::ExpenseClaims->value,
                CentralScreen::MySales->value,
            ],
        ],
    ],

    // The panel's colours; any key left out keeps the base's (DESIGN.md).
    'theme' => [
        'colors' => [
            // 'primary' => '#0f766e',
        ],
        // The company's mark, files under public/, shown beside the name in the panel's header
        // and on the public site; the dark twin is the same paths in the light blue of a dark ground.
        'logo' => 'images/logo.svg',
        'logo_dark' => 'images/logo-dark.svg',
    ],

];
