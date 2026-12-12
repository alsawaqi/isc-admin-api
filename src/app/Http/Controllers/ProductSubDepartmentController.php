<?php

namespace App\Http\Controllers;

use App\Models\ProductDepartments;
use App\Models\ProductSubDepartment;
use App\Services\CatalogEntryCreator;
use App\Services\ProductHierarchyManualAllocationService;
use App\Support\HierarchyName;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProductSubDepartmentController extends Controller
{
    //

    public function index()
    {
        return response()->json(
            ProductSubDepartment::with('productDepartment')
                ->orderBy('Products_Departments_Id')
                ->displayOrdered()
                ->get()
        );
    }

    public function getWithSubDepartments()
    {
        $departments = ProductDepartments::with(['subDepartments' => function ($query) {
            $query->select(
                'id',
                'Products_Departments_Id',
                'Sub_Department_Name',
                'Sub_Department_Name_Ar',
                'Image_path',
                'Display_Order',
            )->displayOrdered();
        }])->select(
            'id',
            'Product_Department_Code',
            'Product_Department_Name',

            'created_at',
            'updated_at',
            'Display_Order',
        )->displayOrdered()->get();

        return response()->json($departments);
    }

    public function store(Request $request, ProductHierarchyManualAllocationService $allocator)
    {
        $request->validate([
            'product_department_id' => 'required|integer|exists:Products_Departments_T,id',
            'name' => 'required|string|max:255',
            'namear' => 'nullable|string|max:255',
            'file' => 'nullable|file',
        ]);

        $parentId = (int) $request->product_department_id;
        $name = HierarchyName::display($request->name);
        if ($name === '') {
            throw \Illuminate\Validation\ValidationException::withMessages(['name' => 'Enter a subcategory name.']);
        }

        $file = $request->file('file');
        CatalogEntryCreator::create(
            ProductSubDepartment::query()
                ->where('Products_Departments_Id', $parentId)
                ->where('Name_Fingerprint', HierarchyName::fingerprint($name)),
            'name',
            'This subcategory already exists under the selected category.',
            $file,
            'subdepartment',
            fn ($path) => $allocator->createSubDepartment($parentId, [
                'Sub_Department_Name' => $name,
                'Sub_Department_Name_Ar' => $request->namear,
                'Image_path' => $path,
                'Image_Size' => $file?->getSize(),
                'Image_Extension' => $file?->getClientOriginalExtension(),
                'Image_Type' => $file?->getMimeType(),
                'Created_By' => $request->user()->id,
            ]),
        );

        return response()->json(['message' => 'Product Subcategory created successfully'], 201);
    }

    public function update(ProductSubDepartment $productsubdepartment, Request $request)
    {
        try {
            $productsubdepartment->Sub_Department_Name = $request->name;
            $productsubdepartment->Sub_Department_Name_Ar = $request->namear;

            if ($request->hasFile('image')) {
                if ($productsubdepartment->Image_path) {
                    Storage::disk('uploads')->delete($productsubdepartment->Image_path);
                }

                $file = $request->file('image');
                $path = Storage::disk('uploads')->put('subdepartment', $file, 'public');

                $productsubdepartment->Image_path = $path;
                $productsubdepartment->Image_Size = $file->getSize();
                $productsubdepartment->Image_Extension = $file->getClientOriginalExtension();
                $productsubdepartment->Image_Type = $file->getMimeType();
            }

            $productsubdepartment->save();

            return response()->json([
                'message' => 'Product Subcategory updated successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error updating Product Subcategory: '.$e->getMessage(),
            ], 500);
        }
    }

    public function destroy(
        ProductSubDepartment $productsubdepartment,
        \App\Services\ProductHierarchyDisplayOrderService $ordering,
    ) {

        try {

            DB::transaction(function () use ($productsubdepartment, $ordering) {
                $ordering->acquireHierarchyLock();
                $ordering->lockRevisionState();
                // Delete related sub-sub-departments

                if (! empty($productsubdepartment->image_path) && Storage::disk('uploads')->exists($productsubdepartment->image_path)) {
                    Storage::disk('uploads')->delete($productsubdepartment->image_path);
                }

                $productsubdepartment->delete();
                $ordering->incrementRevision();
            }, 3);

            return response()->json(['message' => 'Product Subcategory deleted successfully']);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error deleting Product Subcategory: '.$e->getMessage(),
            ], 500);
        }
    }
}
