<?php

namespace App\Exceptions;

use App\Models\ProductSpecificationValue;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class SpecificationValueInUse extends ConflictHttpException
{
    public function __construct(private readonly ProductSpecificationValue $value)
    {
        parent::__construct("A product uses “{$value->value}”. Remove or replace it on the product first, then try again.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'specification_value' => $this->value->only(['id', 'value']),
        ], 409);
    }
}
