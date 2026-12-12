<?php

use App\Http\Controllers\Admin\VendorOrdersController;
use App\Http\Controllers\AdminCustomerNotificationController;
use App\Http\Controllers\AdminTempProductController;
use App\Http\Controllers\CityController;
use App\Http\Controllers\ContactDepartmentsController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\CustomerTypeController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DesignationsController;
use App\Http\Controllers\DistrictController;
use App\Http\Controllers\HeavyRateController;
use App\Http\Controllers\HeavyVehicleController;
use App\Http\Controllers\LocationsController;
use App\Http\Controllers\LoyalityPointsController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationDeviceController;
use App\Http\Controllers\OperationsReportController;
use App\Http\Controllers\OrdersPlacedController;
use App\Http\Controllers\ProductBrandsController;
use App\Http\Controllers\ProductDepartmentsController;
use App\Http\Controllers\ProductDiscountController;
use App\Http\Controllers\ProductEngagementAdminController;
use App\Http\Controllers\ProductHierarchyDisplayOrderController;
use App\Http\Controllers\ProductHierarchyImportController;
use App\Http\Controllers\ProductImagesController;
use App\Http\Controllers\ProductImportController;
use App\Http\Controllers\ProductManufactureController;
use App\Http\Controllers\ProductMasterController;
use App\Http\Controllers\ProductsBarcodesController;
use App\Http\Controllers\ProductSpecificationDescriptionController;
use App\Http\Controllers\ProductSpecificationProductController;
use App\Http\Controllers\ProductStockController;
use App\Http\Controllers\ProductSubDepartmentController;
use App\Http\Controllers\ProductSubSubDepartmentController;
use App\Http\Controllers\ProductTypesController;
use App\Http\Controllers\RegionController;
use App\Http\Controllers\RolePermissionController;
use App\Http\Controllers\ShipperContactController;
use App\Http\Controllers\ShipperController;
use App\Http\Controllers\ShipperDestinationController;
use App\Http\Controllers\ShipperShippingRateController;
use App\Http\Controllers\ShipperVolumeRateController;
use App\Http\Controllers\ShipperWeightRateController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\SupportTicketAdminController;
use App\Http\Controllers\TitlesController;
use App\Http\Controllers\UiSlidersController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VatController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VendorUserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\RoutePath;

Route::group(['middleware' => 'auth:sanctum'], function () {
    Route::prefix('product-import')->middleware('can:product master')->controller(ProductImportController::class)->group(function () {
        Route::get('/lookups', 'lookups');
        Route::post('/preview', 'preview')->middleware('throttle:20,1');
        Route::post('/commit', 'commit')->middleware('throttle:10,1');
        Route::post('/rollback', 'rollback')->middleware('throttle:10,1');
        Route::get('/history', 'history');
    });
    Route::get('/user', function (Request $request) {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name ?? $user->User_Name,
            'email' => $user->email,
            'roles' => $user->getRoleNames(), // returns array of role names
            'permissions' => $user->getAllPermissions()->pluck('name'), // returns array of permission names
        ]);
    });

    Route::controller(UserController::class)->group(function () {
        Route::post('/users', 'store');
        Route::get('/users-with-roles', 'getUsersWithRoles');
        Route::post('/users/{id}/block', 'block');
        Route::post('/users/{id}/unblock', 'unblock');
        Route::post('/users/{user}/change-password', 'changePassword');
    });

    Route::get('/vendor-users', [VendorUserController::class, 'index']);
    Route::post('/vendor-users', [VendorUserController::class, 'store']);
    Route::put('/vendor-users/{id}', [VendorUserController::class, 'update']);
    Route::delete('/vendor-users/{id}', [VendorUserController::class, 'destroy']);
    Route::post('/vendor-users/{id}/reset-password', [VendorUserController::class, 'resetPassword']);

    // Vendors dropdown (for creating vendor users and filters)
    Route::get('/vendors/all', [VendorController::class, 'all']);

    Route::prefix('vendors')->group(function () {
        Route::get('/', [VendorController::class, 'index']);
        Route::post('/', [VendorController::class, 'store']);
        Route::get('/{id}', [VendorController::class, 'show']);
        Route::post('/{id}/documents', [VendorController::class, 'upsertDocuments']);
        Route::patch('/{id}/approval', [VendorController::class, 'updateApproval']);
        Route::put('/{id}', [VendorController::class, 'update']);
        Route::delete('/{id}', [VendorController::class, 'destroy']);
    });

    // Vendor Users CRUD
    Route::get('/vendor-users', [VendorUserController::class, 'index']);
    Route::post('/vendor-users', [VendorUserController::class, 'store']);

    Route::controller(NotificationDeviceController::class)->group(function () {
        Route::post('/notification-devices', 'storeOrUpdate');
        Route::post('/notification-devices/disable', 'disableCurrentDevice');
    });

    Route::controller(SupportTicketAdminController::class)->group(function () {
        Route::get('/admin/support-tickets', 'index');
        Route::get('/admin/support-tickets/{id}', 'show');
        Route::post('/admin/support-tickets/{id}/reply', 'reply');
        Route::patch('/admin/support-tickets/{id}/status', 'updateStatus');
    });

    Route::controller(ProductDepartmentsController::class)->group(function () {
        Route::get('/productdepartment', 'index');
        Route::get('/productdepartment/all', 'index_all');
        Route::post('/productdepartment', 'store')->middleware('can:product category');
        Route::post('/productdepartment/{productdepartment}', 'update')->middleware('can:product category');
        Route::get('/sub-departments/{departmentId}', 'getSubDepartments');
        Route::get('/sub-sub-departments/{subDepartmentId}', 'bySubDepartment');
        Route::delete('/productdepartment/{productdepartment}', 'destroy')->middleware('can:product category');
    });

    Route::controller(ProductHierarchyImportController::class)
        ->prefix('product-hierarchy-import')
        ->middleware('throttle:6,1')
        ->group(function () {
            Route::get('/history', 'history');
            Route::get('/export', 'export');
            Route::post('/preview', 'preview');
            Route::post('/commit', 'commit');
            Route::post('/{job}/rollback', 'rollback');
        });

    Route::controller(ProductHierarchyDisplayOrderController::class)
        ->prefix('product-hierarchy/display-order')
        ->middleware('throttle:120,1')
        ->group(function () {
            Route::get('/', 'index');
            Route::get('/search', 'search');
            Route::post('/reset', 'reset');
            Route::patch('/', 'move');
        });

    Route::controller(UiSlidersController::class)->group(function () {
        Route::get('/ui-sliders', 'index');
        Route::post('/ui-sliders', 'store');
        Route::post('/ui-sliders/{id}', 'update');     // keep POST like some of your other updates
        Route::delete('/ui-sliders/{id}', 'destroy');
        Route::post('/ui-sliders/{id}/toggle', 'toggle');
        Route::post('/ui-sliders/reorder', 'reorder');
    });

    Route::controller(NotificationController::class)->group(function () {
        Route::get('/notifications', 'index');
        Route::post('/notifications/mark-as-read', 'markAllRead');
    });

    Route::post('/admin/customer-notifications', [AdminCustomerNotificationController::class, 'store']);

    Route::controller(ProductBrandsController::class)->group(function () {
        Route::get('/productbrands', 'index');
        Route::get('/productbrands/all', 'index_all');
        Route::post('/productbrands', 'store');
        Route::post('/productbrands/{productbrand}', 'update');
        Route::delete('/productbrands/{productbrand}', 'destroy');
    });

    Route::controller(ProductsBarcodesController::class)->group(function () {
        Route::get('/productmaster/{id}/barcodes', 'getProductBarcodes');
        Route::post('/productmaster/{id}/barcodes', 'updateProductBarcodes');
    });

    Route::controller(ProductImagesController::class)->group(function () {
        Route::post('/product-images/{product}', 'uploadImages');
        Route::get('/product-images/{product}', 'getImages');

        // ✅ NEW
        Route::delete('/product-images/{image}', 'destroy');
    });

    Route::controller(ProductMasterController::class)->group(function () {
        Route::get('/productmaster', 'index');
        Route::get('/latest-products', 'getLatestProducts');
        Route::post('/productmaster', 'store');
        // restore takes the raw {id}: route-model binding excludes trashed rows
        Route::post('/productmaster/{id}/restore', 'restore')->whereNumber('id');
        Route::post('/productmaster/{productmaster}/activate', 'activate');
        Route::post('/productmaster/{productmaster}/deactivate', 'deactivate');
        // Quantity-tier bulk prices (replace-set). Raw {id} + literal suffix,
        // registered before the bare {productmaster} wildcards.
        Route::post('/productmaster/{id}/bulk-prices', 'setBulkPrices')->whereNumber('id');
        Route::get('/productmaster/{productmaster}', 'show');
        Route::put('/productmaster/{productmaster}', 'update');
        Route::delete('/productmaster/{productmaster}', 'destroy');
    });

    Route::controller(ProductDiscountController::class)->group(function () {
        Route::get('/product-discounts', 'index');
        // Product picker for the bulk-discount builder. Literal path: the
        // group has no GET wildcard, so this cannot be shadowed.
        Route::get('/product-discounts/products', 'products');
        Route::post('/product-discounts', 'store');
        Route::post('/product-discounts/bulk', 'bulk');
        Route::put('/product-discounts/{id}', 'update');
        Route::post('/product-discounts/{id}/toggle', 'toggle');
        Route::delete('/product-discounts/{id}', 'destroy');
    });

    Route::controller(ProductEngagementAdminController::class)->group(function () {
        Route::get('/product-engagement/reviews', 'reviews');
        Route::post('/product-engagement/reviews/{review}/moderate', 'moderateReview');
        Route::post('/product-engagement/reviews/{review}/reply', 'replyReview');
        Route::get('/product-engagement/questions', 'questions');
        Route::post('/product-engagement/questions/{question}/moderate', 'moderateQuestion');
        Route::post('/product-engagement/questions/{question}/answer', 'answerQuestion');
    });

    Route::controller(ProductStockController::class)->group(function () {
        Route::get('/product-stock/products', 'index');
        Route::post('/product-stock/products/{id}/adjust', 'adjust');
        Route::get('/product-stock/products/{id}/movements', 'movements');
    });

    Route::controller(CustomersController::class)->group(function () {
        Route::get('/customers', 'index');
        Route::get('/customers/carts', 'index_carts');
        Route::get('/customers/favorites', 'index_favorites');
        Route::post('/customers/{id}/block', 'block');
        Route::post('/customers/{id}/unblock', 'unblock');
    });

    Route::controller(CustomerTypeController::class)->group(function () {
        Route::get('/customer-types', 'index');
        Route::post('/customer-types', 'store');
        Route::put('/customer-types/{customertype}', 'update');
        Route::delete('/customer-types/{customertype}', 'destroy');
    });

    Route::prefix('admin')->group(function () {
        // Vendor self-registration requests (approve/reject reuses PATCH /vendors/{id}/approval)
        Route::get('/vendor-registrations', [VendorController::class, 'registrationRequests']);
        Route::get('/vendor-documents/{id}/url', [VendorController::class, 'documentUrl']);

        Route::get('/vendor-orders', [VendorOrdersController::class, 'index']);
        Route::get('/vendor-orders/commissions-set', [VendorOrdersController::class, 'getCommissionsSet']); // <-- move up
        Route::post('/vendor-orders/bulk/confirm-commission', [VendorOrdersController::class, 'bulkConfirmCommission']); // <-- move up (before {id} wildcard)
        Route::get('/vendor-orders/{id}', [VendorOrdersController::class, 'show']);

        Route::post('/vendor-orders/{id}/commission', [VendorOrdersController::class, 'setCommission']);
        Route::post('/vendor-orders/{id}/confirm-commission', [VendorOrdersController::class, 'confirmCommission']);
        Route::post('/vendor-orders/{id}/payout', [VendorOrdersController::class, 'markPayoutPaid']);
        Route::get('/reports/operations', [OperationsReportController::class, 'index']);
        Route::get('/reports/operations/export', [OperationsReportController::class, 'export']);
    });

    Route::prefix('v1/shipping')->group(function () {
        // Shippers
        Route::get('/shippers', [ShipperController::class, 'index']);
        Route::post('/shippers', [ShipperController::class, 'store']);
        Route::get('/shippers/{id}', [ShipperController::class, 'show']);
        Route::put('/shippers/{id}', [ShipperController::class, 'update']);
        Route::delete('/shippers/{id}', [ShipperController::class, 'destroy']);
        Route::post('/shippers/{shipper}/toggle', [ShipperController::class, 'toggle']);
        Route::get('/shippers/{shipper}/boxes', [ShipperController::class, 'boxes']);

        // Contacts (nested)
        Route::get('/shippers/{shipper}/contacts', [ShipperContactController::class, 'index']);
        Route::post('/shippers/{shipper}/contacts', [ShipperContactController::class, 'store']);
        Route::put('/shippers/{shipper}/contacts/{contact}', [ShipperContactController::class, 'update']);
        Route::patch('/shippers/{shipper}/contacts/{contact}', [ShipperContactController::class, 'update']);
        Route::delete('/shippers/{shipper}/contacts/{contact}', [ShipperContactController::class, 'destroy']);

        // Destinations
        Route::get('/shippers/{shipper}/destinations', [ShipperDestinationController::class, 'index']);
        Route::post('/shippers/{shipper}/destinations', [ShipperDestinationController::class, 'store']);
        Route::get('/destinations/{destination}', [ShipperDestinationController::class, 'show']);
        Route::put('/destinations/{destination}', [ShipperDestinationController::class, 'update']);
        Route::patch('/destinations/{destination}', [ShipperDestinationController::class, 'update']);
        Route::delete('/destinations/{destination}', [ShipperDestinationController::class, 'destroy']);

        // Shipping Rates (applicability per destination)
        Route::get('/destinations/{destination}/shipping-rates', [ShipperShippingRateController::class, 'index']);
        Route::post('/destinations/{destination}/shipping-rates', [ShipperShippingRateController::class, 'store']);
        Route::put('/shipping-rates/{rate}', [ShipperShippingRateController::class, 'update']);
        Route::patch('/shipping-rates/{rate}', [ShipperShippingRateController::class, 'update']);
        Route::delete('/shipping-rates/{rate}', [ShipperShippingRateController::class, 'destroy']);

        // Volume Rates (nested by destination)
        Route::get('/destinations/{destination}/volume-rates', [ShipperVolumeRateController::class, 'index']);
        Route::post('/destinations/{destination}/volume-rates', [ShipperVolumeRateController::class, 'store']);
        Route::put('/volume-rates/{rate}', [ShipperVolumeRateController::class, 'update']);
        Route::patch('/volume-rates/{rate}', [ShipperVolumeRateController::class, 'update']);
        Route::delete('/volume-rates/{rate}', [ShipperVolumeRateController::class, 'destroy']);

        // Weight Rates (nested by destination)
        Route::get('/destinations/{destination}/weight-rates', [ShipperWeightRateController::class, 'index']);
        Route::post('/destinations/{destination}/weight-rates', [ShipperWeightRateController::class, 'store']);
        Route::put('/weight-rates/{rate}', [ShipperWeightRateController::class, 'update']);
        Route::patch('/weight-rates/{rate}', [ShipperWeightRateController::class, 'update']);
        Route::delete('/weight-rates/{rate}', [ShipperWeightRateController::class, 'destroy']);

        // Heavy Vehicles (per shipper)
        Route::get('/shippers/{shipper}/vehicles', [HeavyVehicleController::class, 'index']);
        Route::post('/shippers/{shipper}/vehicles', [HeavyVehicleController::class, 'store']);
        Route::get('/vehicles/{vehicle}', [HeavyVehicleController::class, 'show']);
        Route::put('/vehicles/{vehicle}', [HeavyVehicleController::class, 'update']);
        Route::patch('/vehicles/{vehicle}', [HeavyVehicleController::class, 'update']);
        Route::delete('/vehicles/{vehicle}', [HeavyVehicleController::class, 'destroy']);

        // Heavy Rates (per destination & vehicle)
        Route::get('/destinations/{destination}/heavy-rates', [HeavyRateController::class, 'index']);
        Route::post('/destinations/{destination}/heavy-rates', [HeavyRateController::class, 'store']);
        Route::put('/heavy-rates/{rate}', [HeavyRateController::class, 'update']);
        Route::patch('/heavy-rates/{rate}', [HeavyRateController::class, 'update']);
        Route::delete('/heavy-rates/{rate}', [HeavyRateController::class, 'destroy']);
    });

    Route::controller(ProductSpecificationProductController::class)->group(function () {
        Route::post('/product-specifications-update', 'storeOrUpdate');
        Route::post('/product-specification-products', 'store');
        Route::get('/product-specifications/{product}', 'getProductSpecificationsForEdit');
    });

    Route::controller(ProductManufactureController::class)->group(function () {
        Route::get('/productmanufacture', 'index');
        Route::get('/productmanufacture/all', 'index_all');
        Route::post('/productmanufacture', 'store');
        Route::post('/productmanufacture/{productmanufacture}', 'update');
        Route::delete('/productmanufacture/{productmanufacture}', 'destroy');
    });

    Route::controller(ProductTypesController::class)->group(function () {
        Route::get('/producttype', 'index');
        Route::get('/producttype/all', 'index_all');
        Route::post('/producttype', 'store');
        Route::put('/producttype/{producttype}', 'update');
        Route::delete('/producttype/{producttype}', 'destroy');
    });

    Route::controller(ProductSubDepartmentController::class)->group(function () {
        Route::get('/productsubdepartment', 'index');

        Route::get('/product-departments-with-sub', 'getWithSubDepartments');
        Route::post('/productsubdepartment', 'store')->middleware('can:product category');
        Route::delete('/productsubdepartment/{productsubdepartment}', 'destroy')->middleware('can:product category');
        Route::post('/productsubdepartment/{productsubdepartment}', 'update')->middleware('can:product category');
    });

    Route::controller(ProductSpecificationDescriptionController::class)->group(function () {
        Route::get('/product-specifications', 'index');
        Route::get('/product-specification', 'getfilter');
        Route::put('/product-specifications/bulk', 'bulkUpsert');
        Route::post('/product-specifications/bulk', 'store');
        Route::delete('/product-specifications/{id}', 'destroy');
        Route::delete('/product-specification-values/{id}', 'destroyValue');
        Route::get('/product-specification-values/{value}/products', 'valueUsage')
            ->whereNumber('value')->middleware('can:view products description');
    });

    Route::controller(ProductSubSubDepartmentController::class)->group(function () {
        Route::get('/full-product-department-tree', 'getFullDepartmentTree');
        Route::get('/sub-sub-departments', 'index');
        Route::post('/sub-sub-departments', 'store')->middleware('can:product category');
        Route::post('/sub-sub-departments/{subsub}', 'update')->middleware('can:product category');
        Route::delete('/sub-sub-departments/{productsubsub}', 'destroy')->middleware('can:product category');
    });

    Route::controller(RolePermissionController::class)->group(function () {
        Route::get('/roles', 'index');
        Route::get('/roles/all', 'index_all');
        Route::post('/roles', 'storeRole');
        Route::get('/roles/{id}/permissions', 'getRolePermissions');
        Route::post('/roles/{id}/permissions', 'updateRolePermissions');
        Route::delete('/roles/{id}', 'deleteRole');
        Route::post('/permissions', 'storePermission');
        Route::post('/assign-role', 'assignRole');
    });

    Route::controller(CountryController::class)->group(function () {
        Route::get('/countries', 'index');
        Route::post('/countries', 'store');
        Route::put('/countries/{country}', 'update');
        Route::delete('/countries/{country}', 'destroy');
    });

    Route::controller(OrdersPlacedController::class)->group(function () {
        Route::get('/orders-placed', 'index');
        Route::get('/orders-placed/customer', 'index_customer');
        Route::get('/orders-placed/packing', 'packing_index');
        Route::get('/orders-placed/dispatch', 'dispatch_index');
        Route::get('/orders-placed/shipment', 'shipment_index');
        Route::get('/orders-placed/pickup', 'pickup_index');
        Route::get('/orders-placed/delivered', 'delivered_index');
        Route::post('/orders-placed', 'store');
        Route::post('/orders-placed/{id}/pack', 'packing');
        Route::post('/orders-placed/{id}/confirm-payment', 'confirmOfflinePayment');
        Route::post('/orders-placed/{id}/dispatch', 'dispatch');
        Route::post('/orders-placed/{id}/shipment', 'shipment');
        Route::post('/orders-placed/{id}/pickup-complete', 'pickupComplete');
        Route::post('/orders-placed/complete/{id}', 'complete');
        Route::post('/orders-placed/{id}/cancel', 'cancel');
        Route::post('/orders-placed/{id}/return-refund', 'returnRefund');
        Route::get('/orders-placed/{id}/overview', 'overview');
        // Presigned (10 min) URL for the collector's ID image — private local upload object.
        Route::get('/orders-placed/{id}/pickup-id-url', 'pickupIdUrl');
        Route::get('/orders-placed/{id}', 'show');
        Route::put('/orders-placed/{id}', 'update');
        Route::delete('/orders-placed/{id}', 'destroy');

        Route::post('orders-placed/{id}/on-hold', 'putOnHold');
        Route::post('orders-placed/{id}/remove-hold', 'removeOnHold');
    });

    Route::controller(LocationsController::class)->group(function () {
        Route::get('/locations', 'index');
        Route::post('/locations', 'store');
        Route::put('/locations/{location}', 'update');
        Route::delete('/locations/{location}', 'destroy');
    });

    Route::controller(LoyalityPointsController::class)->group(function () {
        Route::get('/loyality', 'index');
        Route::post('/loyality', 'store');
    });

    Route::controller(VatController::class)->group(function () {
        Route::get('/vat', 'index');
        Route::post('/vat', 'update');
    });

    Route::get('/dashboard/revenue-chart', [DashboardController::class, 'revenueChart']);
    Route::get('/dashboard/customers-donut', [DashboardController::class, 'customersDonut']);

    Route::get('/dashboard/kpis', [DashboardController::class, 'kpis']);

    Route::get('/dashboard/recent-orders', [DashboardController::class, 'recentOrders']);
    Route::get('/dashboard/transactions-feed', [DashboardController::class, 'transactionsFeed']);
    Route::get('/dashboard/orders-trend', [DashboardController::class, 'ordersTrend']);
    Route::get('/dashboard/top-products', [DashboardController::class, 'topProducts']);

    Route::get('/dashboard/stock-report', [DashboardController::class, 'stockReport']);
    Route::get('/dashboard/operations-summary', [DashboardController::class, 'operationsSummary']);
    Route::get('/dashboard/intent-insights', [DashboardController::class, 'intentInsights']);

    Route::controller(TitlesController::class)->group(function () {
        Route::get('/titles', 'index');
        Route::get('/titles/all', 'index_all'); // literal path before {title} wildcards
        Route::post('/titles', 'store');
        Route::put('/titles/{title}', 'update');
        Route::post('/titles/{title}/toggle', 'toggle');
        Route::delete('/titles/{title}', 'destroy');
    });

    Route::controller(DesignationsController::class)->group(function () {
        Route::get('/designations', 'index');
        Route::get('/designations/all', 'index_all'); // literal path before {designation} wildcards
        Route::post('/designations', 'store');
        Route::put('/designations/{designation}', 'update');
        Route::post('/designations/{designation}/toggle', 'toggle');
        Route::delete('/designations/{designation}', 'destroy');
    });

    Route::controller(ContactDepartmentsController::class)->group(function () {
        Route::get('/contact/departments', 'index');
        Route::get('/contact/departments/all', 'index_all');
        Route::post('/contact/departments', 'store');
        Route::put('/contact/departments/{department}', 'update');
        Route::delete('/contact/departments/{department}', 'destroy');
    });

    Route::controller(StateController::class)->group(function () {
        Route::get('/states', 'index');
        Route::post('/states', 'store');
        Route::get('/states/countries', 'countries_index');
    });

    Route::controller(RegionController::class)->group(function () {
        Route::get('/regions', 'index');
        Route::post('/regions', 'store');
        Route::put('/regions/{region}', 'update');
        Route::get('/regions/countries', 'countries_index');
    });

    Route::controller(CityController::class)->group(function () {
        Route::get('/geo/cities', 'index');
        Route::post('/geo/cities', 'store');
        Route::put('/geo/cities/{city}', 'update');
        Route::get('/cities/states', 'states_index');
        Route::get('/cities/countries', 'countries_index');
        Route::get('/states/by-country/{countryId}', 'byCountry');
    });

    Route::prefix('geo')->group(function () {
        Route::get('/countries', [CountryController::class, 'index']);
        Route::get('/countries/all', [CountryController::class, 'index_all']);  // list countries
        Route::get('/regions/countries', [CountryController::class, 'index_regions']);          // create country
        Route::get('/regions', [RegionController::class, 'index']);                    // ?country_id=
        Route::get('/districts', [DistrictController::class, 'index']);                  // list (optional filters)
        Route::post('/districts', [DistrictController::class, 'store']);                 // create
        Route::get('/districts/{district}', [DistrictController::class, 'show']);        // single
        Route::match(['put', 'patch'], '/districts/{district}', [DistrictController::class, 'update']); // update
        Route::delete('/districts/{district}', [DistrictController::class, 'destroy']);  // delete

        Route::get('/regions/by-country/{countryId}', [RegionController::class, 'byCountry']);
        Route::get('/districts/by-region/{regionId}', [DistrictController::class, 'byRegion']);
        Route::get('/cities/by-district/{districtId}', [CityController::class, 'byDistrict']);
    });

    Route::prefix('admin')->group(function () {
        Route::patch('/vendor-offers/{id}', [\App\Http\Controllers\VendorOfferController::class, 'update']);
        Route::get('/products-temp/vendors', [AdminTempProductController::class, 'vendors']);
        Route::get('/products-temp/vendors/{vendorId}', [AdminTempProductController::class, 'vendorProducts']);
        Route::get('/products-temp/{tempId}/matches', [\App\Http\Controllers\VendorProductMatchesController::class, 'index']);
        Route::get('/products-temp/{tempId}', [AdminTempProductController::class, 'show']);
        Route::get('/product-update-requests', [AdminTempProductController::class, 'approvedUpdateRequests']);
        Route::post('/product-update-requests/bulk/approve', [AdminTempProductController::class, 'bulkApproveProductUpdates']); // <-- move up (before {requestId} wildcard)
        Route::get('/product-update-requests/{requestId}', [AdminTempProductController::class, 'showApprovedUpdateRequest']);
        Route::post('/product-update-requests/{requestId}/approve', [AdminTempProductController::class, 'approveProductUpdate']);
        Route::post('/product-update-requests/{requestId}/reject', [AdminTempProductController::class, 'rejectProductUpdate']);

        Route::post('/products-temp/bulk/approve', [AdminTempProductController::class, 'bulkApprove']); // <-- move up (before {tempId} wildcard)
        Route::post('/products-temp/bulk/reject', [AdminTempProductController::class, 'bulkReject']); // <-- move up (before {tempId} wildcard)

        Route::post('/products-temp/{tempId}/review', [AdminTempProductController::class, 'review']);
        Route::post('/products-temp/{tempId}/reject', [AdminTempProductController::class, 'reject']);
        Route::post('/products-temp/{tempId}/approve', [AdminTempProductController::class, 'approve']);

        // Per-product commission on an existing vendor master product (future orders only)
        Route::post('/vendor-products/{productId}/commission', [AdminTempProductController::class, 'setVendorProductCommission']);
    });

    Route::post(RoutePath::for('logout', '/logout'), [UserController::class, 'logout']);
});

Route::get('/admin/vendor-documents/{id}/file', [VendorController::class, 'documentFile'])
    ->middleware('signed')
    ->name('admin.vendor-documents.file');

Route::get('/orders-placed/{id}/pickup-id-file', [OrdersPlacedController::class, 'pickupIdFile'])
    ->middleware('signed')
    ->name('admin.orders-placed.pickup-id-file');

Route::post('/login', [UserController::class, 'login']);
