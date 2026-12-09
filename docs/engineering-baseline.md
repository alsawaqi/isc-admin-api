# Admin API engineering baseline

On December 9, 2026, the local checkout and VPS both ran `2f93716`. The product edit path runs through the Sanctum route in `src/routes/api.php`, `ProductMasterController::update`, and the SQL Server table `Products_Master_T`. The controller locks the product in a transaction. Vendor offer updates also check the selected offer and expected stock.

The VPS recorded HTTP 500 responses when the edit page submitted an empty Arabic name. Laravel converts empty strings to null, while the database requires a string and the Excel importer stores an empty string for this field. The schema stores weight in kilograms to three decimal places.

Before editing, the controller passed PHP syntax checking and all 23 pricing unit tests passed. The production deployment workflow runs the full unit suite using SQLite. This baseline covers product editing. Separately, the server logged failed attempts to delete specification values referenced by products.
